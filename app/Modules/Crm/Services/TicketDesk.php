<?php

declare(strict_types=1);

namespace App\Modules\Crm\Services;

use App\Modules\Crm\Models\SlaPolicy;
use App\Modules\Crm\Models\Ticket;
use App\Modules\Crm\Models\TicketMessage;
use App\Modules\Customer\Models\Customer;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use LogicException;

/**
 * সেবা ও অভিযোগের ডেস্ক (CRM ধাপ C3; NEXUS CrmTickets-এর নিয়ম, PHP-তে নতুন করে লেখা)।
 *
 * ⭐ ঘড়ি: প্রতিটা অগ্রাধিকারের প্রথম উত্তর আর সমাধানের ঘণ্টা আছে। কোম্পানির নিজের সারি থাকলে সেটা, নইলে
 * শুরুর ঘণ্টা ([[STARTING_HOURS]])। টিকিট লেখার সময়েই দুই সময়সীমা বসে। অগ্রাধিকার বদলালে ঘড়ি আবার গোনা হয়
 * টিকিট লেখার মুহূর্ত থেকে, বদলের মুহূর্ত থেকে নয়।
 * ⭐ প্রথম উত্তর (ভেতরের নোট নয়) প্রথম-উত্তরের ঘড়ি থামায় আর খোলা টিকিটকে "চলছে" করে।
 * ⭐ সময় পেরোনো, খোলা, এখনো না-তোলা টিকিট [[escalate()]] এক ধাপ উপরের অগ্রাধিকারে তোলে (জরুরি থাকে জরুরি,
 * শুধু "তোলা হয়েছে" চিহ্ন পায়)।
 * ⭐ CSAT (১–৫) শুধু সমাধান বা বন্ধ টিকিটে। বন্ধ টিকিটে নতুন উত্তর লেখা যায় না।
 *
 * ⛔ শাখা: গ্রাহক থাকলে টিকিটের শাখা = গ্রাহকের শাখা। অন্য শাখার গ্রাহক দিয়ে টিকিট খোলা যায় না।
 */
final class TicketDesk
{
    public const PRIORITIES = ['low', 'normal', 'high', 'urgent'];

    public const STATUSES = ['open', 'in_progress', 'resolved', 'closed'];

    public const CHANNELS = ['phone', 'walk_in', 'shop', 'email', 'whatsapp', 'facebook', 'instagram', 'chat', 'portal'];

    /** অগ্রাধিকার => [প্রথম উত্তর, সমাধান] ঘণ্টা — কোম্পানি নিজেরটা না লেখা পর্যন্ত */
    public const STARTING_HOURS = ['urgent' => [1, 8], 'high' => [4, 24], 'normal' => [8, 72], 'low' => [24, 168]];

    public function __construct(
        private readonly TicketRouting $routing,
        private readonly ServiceContracts $contracts,
    ) {}

    /**
     * @param  array{branch_id?:int, customer_id?:int, contact_name?:string, contact_mobile?:string, invoice_id?:int,
     *               subject:string, description?:string, category?:string, channel?:string, priority?:string,
     *               assignee_user_id?:int, outside_contract_reason?:string}  $data
     */
    public function open(int $companyId, array $data, ?int $byUserId = null, ?CarbonImmutable $now = null): Ticket
    {
        $now ??= CarbonImmutable::now();
        $priority = ($data['priority'] ?? '') !== '' ? $data['priority'] : 'normal';
        $channel = ($data['channel'] ?? '') !== '' ? $data['channel'] : 'phone';
        $this->mustBe(in_array($priority, self::PRIORITIES, true), "Unknown priority: {$priority}");
        $this->mustBe(in_array($channel, self::CHANNELS, true), "Unknown channel: {$channel}");
        $subject = trim((string) ($data['subject'] ?? ''));
        $this->mustBe($subject !== '', 'A ticket needs a subject.');

        $branchId = isset($data['branch_id']) ? (int) $data['branch_id'] : null;
        $customerId = isset($data['customer_id']) ? (int) $data['customer_id'] : null;
        if ($customerId !== null) {
            $customer = Customer::query()->whereKey($customerId)->first(['id', 'company_id', 'branch_id']);
            $this->mustBe($customer !== null && (int) $customer->company_id === $companyId, 'No such customer.');
            $customerBranch = $customer->branch_id !== null ? (int) $customer->branch_id : null;
            $this->mustBe($branchId === null || $customerBranch === null || $customerBranch === $branchId,
                'The customer belongs to another branch — each branch has its own customer.');
            $branchId ??= $customerBranch;
        } else {
            $this->mustBe(trim((string) ($data['contact_mobile'] ?? '')) !== '', 'A ticket needs a customer or a mobile number.');
        }
        $this->mustBe($branchId !== null, 'A ticket needs a branch.');

        [$first, $resolve] = $this->hours($companyId)[$priority];

        $ticket = DB::transaction(function () use ($companyId, $branchId, $customerId, $data, $subject, $priority, $channel, $first, $resolve, $now, $byUserId) {
            return Ticket::query()->create([
                'company_id' => $companyId,
                'branch_id' => $branchId,
                'ticket_no' => $this->nextNumber($companyId),
                'customer_id' => $customerId,
                'contact_name' => $this->blankToNull($data['contact_name'] ?? null),
                'contact_mobile' => $this->blankToNull($data['contact_mobile'] ?? null),
                'invoice_id' => $data['invoice_id'] ?? null,
                'subject' => $subject,
                'description' => $this->blankToNull($data['description'] ?? null),
                'category' => $this->blankToNull($data['category'] ?? null),
                'channel' => $channel,
                'priority' => $priority,
                'status' => 'open',
                'first_response_due' => $now->addHours($first),
                'resolve_due' => $now->addHours($resolve),
                'created_by' => $byUserId,
            ]);
        });

        /* ⭐ চুক্তিওয়ালা গ্রাহক: সিদ্ধান্ত একবার, আর চুক্তি এই অগ্রাধিকারের ঘণ্টা বললে সেই ঘণ্টায় ([[ServiceContracts]]) */
        $this->contracts->decide($ticket, $data['outside_contract_reason'] ?? null, $byUserId, $now);
        $contractHours = $this->contracts->hoursFor($ticket, $priority);
        if ($contractHours !== null) {
            $ticket->forceFill([
                'first_response_due' => $now->addHours($contractHours[0]),
                'resolve_due' => $now->addHours($contractHours[1]),
            ])->save();
        }

        if (isset($data['assignee_user_id'])) {
            $this->routing->byHand($ticket, (int) $data['assignee_user_id'], $byUserId, $now);
        } else {
            $this->routing->route($companyId, $now);
        }

        /* ⓘ নিয়মে চলা কাজ ([[Workflows]]) — বণ্টনের পরে, যাতে নিয়মের "এঁকে দাও" শেষ কথা হয় */
        app(Workflows::class)->fire('ticket.created', $ticket->fresh(), $now);
        /* ⭐ পঞ্চম ফাঁক ৩৬ — নতুন টিকিটও "লেখা": বারবার আর শব্দের নিয়ম ([[AngerWatch]]) */
        app(AngerWatch::class)->heard($ticket->fresh(), trim($ticket->subject.' '.(string) $ticket->description), $now);

        return $ticket->fresh();
    }

    /**
     * অবস্থা, অগ্রাধিকার, ধরন, CSAT বদল। দায়িত্ব বদল [[TicketRouting::byHand()]]-এ।
     *
     * @param  array{status?:string, priority?:string, category?:string, csat_score?:int}  $data
     */
    public function change(Ticket $ticket, array $data, ?CarbonImmutable $now = null): Ticket
    {
        $now ??= CarbonImmutable::now();
        $status = $data['status'] ?? null;
        $priority = $data['priority'] ?? null;
        if ($status !== null) {
            $this->mustBe(in_array($status, self::STATUSES, true), "Unknown status: {$status}");
        }
        if ($priority !== null) {
            $this->mustBe(in_array($priority, self::PRIORITIES, true), "Unknown priority: {$priority}");
        }
        if ($ticket->status === 'closed' && $status !== null && $status !== 'closed') {
            throw new LogicException("Ticket {$ticket->ticket_no} is closed — open a new one.");
        }
        if (isset($data['csat_score'])) {
            $score = (int) $data['csat_score'];
            $this->mustBe($score >= 1 && $score <= 5, 'Satisfaction is 1 to 5.');
            if (! in_array($status ?? $ticket->status, ['resolved', 'closed'], true)) {
                throw new LogicException('Satisfaction is asked only after the ticket is resolved.');
            }
            $ticket->csat_score = $score;
        }
        $reopened = $status !== null && $ticket->status === 'resolved' && in_array($status, ['open', 'in_progress'], true);
        if ($status !== null) {
            if ($status === 'resolved' && $ticket->resolved_at === null) {
                $ticket->resolved_at = $now;
            }
            if ($status === 'closed') {
                $ticket->resolved_at ??= $now;
                $ticket->closed_at = $now;
            }
            if (in_array($status, ['open', 'in_progress'], true)) {
                $ticket->resolved_at = null;
            }
            $ticket->status = $status;
        }
        if ($priority !== null && $priority !== $ticket->priority) {
            [$first, $resolve] = $this->contracts->hoursFor($ticket, $priority) ?? $this->hours((int) $ticket->company_id)[$priority];
            $written = CarbonImmutable::parse($ticket->created_at);
            $ticket->priority = $priority;
            $ticket->first_response_due = $written->addHours($first);
            $ticket->resolve_due = $written->addHours($resolve);
        }
        if (array_key_exists('category', $data)) {
            $ticket->category = $this->blankToNull($data['category']);
        }
        $ticket->save();
        if ($reopened) {
            app(AngerWatch::class)->reopened($ticket->fresh(), $now); // ⭐ পঞ্চম ফাঁক ৩৬
        }

        return $ticket->fresh();
    }

    /** গ্রাহককে উত্তর, বা ভেতরের নোট। প্রথম উত্তর ঘড়ি থামায়। */
    public function reply(Ticket $ticket, string $body, bool $internal, ?int $byUserId = null, ?CarbonImmutable $now = null): TicketMessage
    {
        $now ??= CarbonImmutable::now();
        if ($ticket->status === 'closed') {
            throw new LogicException("Ticket {$ticket->ticket_no} is closed.");
        }
        $body = trim($body);
        $this->mustBe($body !== '', 'An empty reply says nothing.');

        return DB::transaction(function () use ($ticket, $body, $internal, $byUserId, $now) {
            $message = TicketMessage::query()->create([
                'company_id' => $ticket->company_id,
                'ticket_id' => $ticket->id,
                'body' => $body,
                'is_internal' => $internal,
                'author_user_id' => $byUserId,
            ]);
            if (! $internal && $ticket->first_responded_at === null) {
                $ticket->first_responded_at = $now;
                if ($ticket->status === 'open') {
                    $ticket->status = 'in_progress';
                }
                $ticket->save();
            }

            return $message;
        });
    }

    /**
     * ⭐ C7 — গ্রাহক নিজে লেখেন (পোর্টাল)। কর্মীর উত্তর নয়: "প্রথম উত্তর"-এর ঘড়ি থামে না।
     * ⓘ সমাধান-হওয়া অভিযোগে গ্রাহক লিখলে আবার চলতি (সমাধান মোছে); বন্ধ অভিযোগে লেখা যায় না।
     */
    public function customerSays(Ticket $ticket, string $body): TicketMessage
    {
        if ($ticket->status === 'closed') {
            throw new LogicException("Ticket {$ticket->ticket_no} is closed.");
        }
        $body = trim($body);
        $this->mustBe($body !== '', 'An empty message says nothing.');

        $wasResolved = $ticket->status === 'resolved';
        $message = DB::transaction(function () use ($ticket, $body) {
            $message = TicketMessage::query()->create([
                'company_id' => $ticket->company_id, 'ticket_id' => $ticket->id, 'body' => $body,
                'is_internal' => false, 'from_customer' => true, 'author_user_id' => null,
            ]);
            if ($ticket->status === 'resolved') {
                $ticket->status = 'in_progress';
                $ticket->resolved_at = null;
                $ticket->save();
            }

            return $message;
        });
        /* ⭐ পঞ্চম ফাঁক ৩৬ — গ্রাহকের লেখা: আবার খোলা, বারবার, শব্দ ([[AngerWatch]]) */
        $watch = app(AngerWatch::class);
        if ($wasResolved) {
            $watch->reopened($ticket->fresh());
        }
        $watch->heard($ticket->fresh(), $body);

        return $message;
    }

    /** @return array<string, array{0:int, 1:int}> অগ্রাধিকার => [প্রথম উত্তর, সমাধান] */
    public function hours(int $companyId): array
    {
        $hours = self::STARTING_HOURS;
        foreach (SlaPolicy::query()->where('company_id', $companyId)->get() as $row) {
            $hours[$row->priority] = [(int) $row->first_response_hours, (int) $row->resolve_hours];
        }

        return $hours;
    }

    /** @param  array<string, array{0:int, 1:int}>  $rows */
    public function saveHours(int $companyId, array $rows): array
    {
        foreach ($rows as $priority => [$first, $resolve]) {
            $this->mustBe(in_array($priority, self::PRIORITIES, true), "Unknown priority: {$priority}");
            $this->mustBe($first > 0 && $resolve > 0, 'Hours must be more than zero.');
            $this->mustBe($first <= $resolve, "The first answer cannot be due after the resolution ({$priority}).");
        }
        DB::transaction(function () use ($companyId, $rows) {
            foreach ($rows as $priority => [$first, $resolve]) {
                SlaPolicy::query()->updateOrCreate(
                    ['company_id' => $companyId, 'priority' => $priority],
                    ['first_response_hours' => $first, 'resolve_hours' => $resolve],
                );
            }
        });

        return $this->hours($companyId);
    }

    /** সময় পেরোনো আর খোলা: প্রথম উত্তর বা সমাধানের সময় চলে গেছে (গ্রাহকের স্বাস্থ্য-স্কোরও এই নিয়ম পড়বে)। */
    public static function breached(Ticket $ticket, CarbonImmutable $now): bool
    {
        if (! $ticket->isOpen()) {
            return false;
        }

        return ($ticket->first_responded_at === null && $ticket->first_response_due !== null && $now->greaterThan($ticket->first_response_due))
            || ($ticket->resolved_at === null && $ticket->resolve_due !== null && $now->greaterThan($ticket->resolve_due));
    }

    /** সময় পেরোনো, খোলা, না-তোলা টিকিট এক ধাপ উপরে। @return int কয়টা তোলা হল */
    public function escalate(int $companyId, ?CarbonImmutable $now = null): int
    {
        $now ??= CarbonImmutable::now();
        $raised = 0;
        $late = Ticket::acrossDealers()->where('company_id', $companyId)
            ->whereIn('status', ['open', 'in_progress'])->whereNull('escalated_at')
            ->where(fn ($q) => $q->where(fn ($a) => $a->whereNull('first_responded_at')->where('first_response_due', '<', $now))
                ->orWhere('resolve_due', '<', $now))
            ->limit(500)->get();
        foreach ($late as $ticket) {
            $at = max(0, (int) array_search($ticket->priority, self::PRIORITIES, true));
            $ticket->priority = self::PRIORITIES[min($at + 1, count(self::PRIORITIES) - 1)];
            $ticket->escalated_at = $now;
            $ticket->save();
            $raised++;
        }

        return $raised;
    }

    /** TKT-000001 — কোম্পানি ধরে, সারি তালা দিয়ে (একসাথে দুটো টিকিট একই নম্বর পায় না)। */
    private function nextNumber(int $companyId): string
    {
        // ⛔ নম্বর কোম্পানি জুড়ে — শাখার দেয়ালও বাদ: এক শাখা বাছা অবস্থায় অন্য শাখার শেষ নম্বর না দেখে আবার TKT-000001 দিত, আর unique
        //   চাবিতে ৫০০ (ডেমোর ফর্ম-হাঁটা, ২৩ ডিসেম্বর ২০২৬; [[TheFormWalkFoundServerErrorsTest]])
        $last = Ticket::acrossDealers()->withoutGlobalScope('user-branch')->where('company_id', $companyId)->lockForUpdate()
            ->orderByDesc('id')->value('ticket_no');
        $n = $last !== null && preg_match('/(\d+)$/', (string) $last, $m) ? (int) $m[1] + 1 : 1;

        return 'TKT-'.str_pad((string) $n, 6, '0', STR_PAD_LEFT);
    }

    private function blankToNull(mixed $value): ?string
    {
        $value = $value === null ? null : trim((string) $value);

        return $value === '' ? null : $value;
    }

    private function mustBe(bool $ok, string $message): void
    {
        if (! $ok) {
            throw new InvalidArgumentException($message);
        }
    }
}
