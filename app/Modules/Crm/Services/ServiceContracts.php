<?php

declare(strict_types=1);

namespace App\Modules\Crm\Services;

use App\Modules\Crm\Models\ContractSetting;
use App\Modules\Crm\Models\ContractSla;
use App\Modules\Crm\Models\ServiceContract;
use App\Modules\Crm\Models\Ticket;
use App\Modules\Crm\Models\TicketEntitlement;
use App\Modules\Customer\Models\Customer;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use LogicException;

/**
 * সেবা চুক্তি ও নবায়ন (CRM ধাপ C3+; NEXUS CrmContracts-এর নিয়ম, PHP-তে নতুন করে লেখা)।
 *
 * ⭐ টিকিট আর চুক্তি: চুক্তিওয়ালা গ্রাহকের টিকিট চুক্তির ঘণ্টায় চলে (চুক্তি যে অগ্রাধিকারের ঘণ্টা বলে)। টিকিটের সীমা
 * পেরোলে টিকিট "exhausted" — টাকা লাগবে। চুক্তির বাইরে রাখতে চাইলে কারণ লাগে ("overridden")। সিদ্ধান্ত প্রতি
 * টিকিটে একবার, সারিটা বদলায় না।
 * ⭐ দিনের কাজ ([[dayWork()]]): মেয়াদ পেরোনো চুক্তি expired; শেষের দিকের চুক্তিতে একবার "নবায়নের সময়" চিহ্ন, আর
 * চুক্তি বা কোম্পানি বললে নবায়নের খসড়া — একটাই (`renewal_of_id` ইউনিক)। খসড়া নিজে থেকে গ্রাহকের কাছে যায় না।
 * ⓘ চুক্তি চালুর সই (অনুমোদনের ইঞ্জিন) জুড়বে পর্দার সাথে; বিল বিক্রির সেবা-বিলে (আগাম আয়) — CRM টাকা রাখে না।
 * ⛔ শাখা: চুক্তি গ্রাহকের শাখায়, গ্রাহক-ID ধরে।
 */
final class ServiceContracts
{
    /** @param  array{customer_id:int, title:string, starts_on:string, ends_on:string, value?:string, bill_every?:string, owner_user_id?:int, visits_per_year?:int, tickets_limit?:int, parts_covered?:bool, labour_covered?:bool, auto_renew?:bool, notes?:string}  $data */
    public function draft(int $companyId, array $data, ?int $byUserId = null): ServiceContract
    {
        $customer = Customer::query()->whereKey((int) ($data['customer_id'] ?? 0))->first(['id', 'company_id', 'branch_id']);
        $this->mustBe($customer !== null && (int) $customer->company_id === $companyId, 'No such customer.');
        $this->mustBe($customer->branch_id !== null, 'The customer has no branch.');
        $starts = CarbonImmutable::parse($data['starts_on']);
        $ends = CarbonImmutable::parse($data['ends_on']);
        $this->mustBe($ends->greaterThanOrEqualTo($starts), 'A contract cannot end before it starts.');
        $this->mustBe(trim((string) ($data['title'] ?? '')) !== '', 'A contract needs a title.');
        $billEvery = $data['bill_every'] ?? 'year';
        $this->mustBe(in_array($billEvery, ['once', 'month', 'quarter', 'half_year', 'year'], true), "Unknown billing: {$billEvery}");

        return DB::transaction(fn () => ServiceContract::query()->create([
            'company_id' => $companyId,
            'branch_id' => $customer->branch_id,
            'document_no' => $this->nextNumber($companyId),
            'customer_id' => $customer->id,
            'title' => trim((string) $data['title']),
            'starts_on' => $starts->toDateString(),
            'ends_on' => $ends->toDateString(),
            'status' => 'draft',
            'value' => (string) ($data['value'] ?? '0'),
            'bill_every' => $billEvery,
            'owner_user_id' => $data['owner_user_id'] ?? null,
            'visits_per_year' => $data['visits_per_year'] ?? null,
            'tickets_limit' => $data['tickets_limit'] ?? null,
            'parts_covered' => (bool) ($data['parts_covered'] ?? false),
            'labour_covered' => (bool) ($data['labour_covered'] ?? true),
            'auto_renew' => (bool) ($data['auto_renew'] ?? false),
            'notes' => $data['notes'] ?? null,
            'created_by' => $byUserId,
        ]));
    }

    /** @param  array<string, array{0:int, 1:int}>  $hours অগ্রাধিকার => [প্রথম উত্তর, সমাধান] */
    public function setHours(ServiceContract $contract, array $hours): void
    {
        foreach ($hours as $priority => [$first, $resolve]) {
            $this->mustBe(in_array($priority, TicketDesk::PRIORITIES, true), "Unknown priority: {$priority}");
            $this->mustBe($first > 0 && $first <= $resolve, "The first answer cannot be due after the resolution ({$priority}).");
            ContractSla::query()->updateOrCreate(
                ['contract_id' => $contract->id, 'priority' => $priority],
                ['company_id' => $contract->company_id, 'first_hours' => $first, 'resolve_hours' => $resolve],
            );
        }
    }

    public function activate(ServiceContract $contract): ServiceContract
    {
        if ($contract->status !== 'draft') {
            throw new LogicException("Contract {$contract->document_no} is {$contract->status} — only a draft is made active.");
        }
        $contract->status = 'active';
        $contract->save();

        return $contract;
    }

    public function cancel(ServiceContract $contract, string $reason): ServiceContract
    {
        $this->mustBe(trim($reason) !== '', 'Cancelling a contract needs a reason.');
        if (in_array($contract->status, ['cancelled', 'expired'], true)) {
            throw new LogicException("Contract {$contract->document_no} is already {$contract->status}.");
        }
        $contract->forceFill(['status' => 'cancelled', 'cancel_reason' => trim($reason)])->save();

        return $contract;
    }

    /** এই দিনে গ্রাহকের চালু চুক্তি — একাধিক হলে যেটা শেষে ফুরায়। */
    public function coverFor(int $customerId, CarbonImmutable $on): ?ServiceContract
    {
        return ServiceContract::acrossDealers()->where('customer_id', $customerId)->where('status', 'active')
            ->whereDate('starts_on', '<=', $on->toDateString())->whereDate('ends_on', '>=', $on->toDateString())
            ->orderByDesc('ends_on')->orderByDesc('id')->first();
    }

    /**
     * টিকিটটা চুক্তিতে কি না — একবারই লেখা। চুক্তি না থাকলে কিছু লেখা হয় না।
     * ⓘ কারণ দিলে চুক্তির বাইরে (overridden); নইলে সীমার ভেতরে covered, সীমা পেরোলে exhausted।
     */
    public function decide(Ticket $ticket, ?string $outsideReason = null, ?int $byUserId = null, ?CarbonImmutable $now = null): ?TicketEntitlement
    {
        $now ??= CarbonImmutable::now();
        $have = TicketEntitlement::query()->where('ticket_id', $ticket->id)->first();
        if ($have !== null || $ticket->customer_id === null) {
            return $have;
        }
        $contract = $this->coverFor((int) $ticket->customer_id, $now);
        if ($contract === null) {
            return null;
        }

        return DB::transaction(function () use ($ticket, $contract, $outsideReason, $byUserId, $now) {
            ServiceContract::acrossDealers()->whereKey($contract->id)->lockForUpdate()->first();
            if ($outsideReason !== null && trim($outsideReason) !== '') {
                $state = 'overridden';
            } else {
                $used = TicketEntitlement::query()->where('contract_id', $contract->id)->where('state', 'covered')->count();
                $state = $contract->tickets_limit !== null && $used >= (int) $contract->tickets_limit ? 'exhausted' : 'covered';
            }

            return TicketEntitlement::query()->create([
                'company_id' => $ticket->company_id,
                'ticket_id' => $ticket->id,
                'contract_id' => $contract->id,
                'state' => $state,
                'reason' => $state === 'overridden' ? trim((string) $outsideReason) : null,
                'decided_by' => $byUserId,
                'decided_at' => $now,
            ]);
        });
    }

    /** চুক্তিতে চলা টিকিটের এই অগ্রাধিকারের ঘণ্টা, চুক্তি বললে। @return array{0:int, 1:int}|null */
    public function hoursFor(Ticket $ticket, string $priority): ?array
    {
        $entitlement = TicketEntitlement::query()->where('ticket_id', $ticket->id)->first();
        if ($entitlement === null || $entitlement->state === 'overridden' || $entitlement->contract_id === null) {
            return null;
        }
        $row = ContractSla::query()->where('contract_id', $entitlement->contract_id)->where('priority', $priority)->first();

        return $row === null ? null : [(int) $row->first_hours, (int) $row->resolve_hours];
    }

    /** @return array{expired:int, told:int, drafted:int} */
    public function dayWork(int $companyId, ?CarbonImmutable $today = null): array
    {
        $today ??= CarbonImmutable::today();
        $settings = ContractSetting::query()->where('company_id', $companyId)->first();
        $daysBefore = $settings !== null ? (int) $settings->renew_days_before : 30;
        $uplift = $settings !== null ? (string) $settings->renew_uplift_pct : '0';
        $draftAlways = $settings !== null && (bool) $settings->draft_renewal;
        $out = ['expired' => 0, 'told' => 0, 'drafted' => 0];

        /* ⓘ একটা একটা করে, যাতে প্রতিটা বদল অডিটে ওঠে */
        $past = ServiceContract::acrossDealers()->where('company_id', $companyId)->where('status', 'active')
            ->whereDate('ends_on', '<', $today->toDateString())->get();
        foreach ($past as $contract) {
            $contract->status = 'expired';
            $contract->save();
            $out['expired']++;
        }

        $nearEnd = ServiceContract::acrossDealers()->where('company_id', $companyId)->where('status', 'active')
            ->whereNull('renewal_told_at')->whereDate('ends_on', '<=', $today->addDays($daysBefore)->toDateString())->get();
        foreach ($nearEnd as $contract) {
            DB::transaction(function () use ($contract, $uplift, $draftAlways, &$out) {
                $contract->renewal_told_at = now();
                $contract->save();
                $out['told']++;
                if (! ($contract->auto_renew || $draftAlways)
                    || ServiceContract::acrossDealers()->where('renewal_of_id', $contract->id)->exists()) {
                    return;
                }
                $starts = CarbonImmutable::parse($contract->ends_on)->addDay();
                $length = CarbonImmutable::parse($contract->starts_on)->diffInDays(CarbonImmutable::parse($contract->ends_on));
                $renewal = ServiceContract::query()->create([
                    ...$contract->only(['company_id', 'branch_id', 'customer_id', 'title', 'bill_every', 'owner_user_id', 'visits_per_year',
                        'tickets_limit', 'parts_covered', 'labour_covered', 'auto_renew']),
                    'document_no' => $this->nextNumber((int) $contract->company_id),
                    'starts_on' => $starts->toDateString(),
                    'ends_on' => $starts->addDays((int) $length)->toDateString(),
                    'status' => 'draft',
                    'value' => bcmul((string) $contract->value, bcadd('1', bcdiv($uplift, '100', 6), 6), 4),
                    'renewal_of_id' => $contract->id,
                ]);
                foreach (ContractSla::query()->where('contract_id', $contract->id)->get() as $sla) {
                    ContractSla::query()->create(['company_id' => $sla->company_id, 'contract_id' => $renewal->id,
                        'priority' => $sla->priority, 'first_hours' => $sla->first_hours, 'resolve_hours' => $sla->resolve_hours]);
                }
                $out['drafted']++;
            });
        }

        return $out;
    }

    private function nextNumber(int $companyId): string
    {
        $last = ServiceContract::acrossDealers()->where('company_id', $companyId)->lockForUpdate()->orderByDesc('id')->value('document_no');
        $n = $last !== null && preg_match('/(\d+)$/', (string) $last, $m) ? (int) $m[1] + 1 : 1;

        return 'AMC-'.str_pad((string) $n, 6, '0', STR_PAD_LEFT);
    }

    private function mustBe(bool $ok, string $message): void
    {
        if (! $ok) {
            throw new InvalidArgumentException($message);
        }
    }
}
