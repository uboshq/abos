<?php

declare(strict_types=1);

namespace App\Modules\Crm\Services;

use App\Core\Services\SmsOutboxService;
use App\Core\Support\CompanyContext;
use App\Models\User;
use App\Modules\Crm\Models\Conversation;
use App\Modules\Crm\Models\Mark;
use App\Modules\Crm\Models\Survey;
use App\Modules\Crm\Models\Ticket;
use App\Modules\Crm\Models\WonDeal;
use App\Modules\Crm\Models\Workflow;
use App\Modules\Crm\Models\WorkflowRun;
use App\Modules\Crm\Models\WorkflowWait;
use App\Modules\Crm\Support\ConsentChannel;
use App\Modules\Customer\Models\Customer;
use App\Modules\Sales\Models\Lead;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use Throwable;

/**
 * CRM বাড়তি অংশ — নিয়মে চলা কাজ (NEXUS-এর CrmAutomation-এর ধারণা থেকে; Salesforce Flow / HubSpot Workflows-এর মতো):
 *
 * - ঘটনা (trigger): lead.created · ticket.created · deal.won · conversation.started · survey.answered।
 * - শর্ত: প্রতিটা ঘটনার জানা ঘরেই (TRIGGERS) — eq, neq, in, gte, lte, contains, empty, not_empty; সব মিলতে হবে।
 * - কাজ: assign_user · create_todo · add_mark · set_priority (শুধু অভিযোগ) · send_sms (সম্মতি দেখে)।
 * - একটা নিয়ম একটা জিনিসে একবারই চলে (crm_workflow_runs unique) — দুবার ডাকলেও দুবার নয়।
 * - কোনো কাজ আটকালে সেই নিয়মের সব কাজ ফিরে যায়, "failed" আর কারণ খাতায় থাকে — আসল কাজ (লিড, অভিযোগ) থামে না।
 * - ⭐ অপেক্ষা (চতুর্থ ফাঁক ২৭): wait_days > 0 হলে শর্ত মিললে সাথে সাথে নয় — অপেক্ষার সারি বসে; সময় হলে ঘড়ি ([[CrmClock]])
 *   জিনিসটা নতুন করে পড়ে শর্ত আবার দেখে: তখনো সত্য হলে কাজ, নইলে "skipped" (no_longer)। নিয়ম বন্ধ বা জিনিস মুছে গেলেও skipped।
 * - কাজের লেখা অন্য ইঞ্জিন দিয়েই: করণীয় Activities, চিহ্ন CustomerMarks, অগ্রাধিকার TicketDesk, বণ্টন TicketRouting,
 *   SMS SmsOutbox — এখানে নতুন করে কিছু লেখা হয় না।
 */
final class Workflows
{
    /** ঘটনা => [বিষয়ের নাম, শর্তে চলা ঘর] */
    public const TRIGGERS = [
        'lead.created' => ['lead', ['source', 'status', 'name', 'phone', 'email', 'expected_value', 'owner_user_id']],
        'ticket.created' => ['ticket', ['priority', 'channel', 'category', 'branch_id', 'customer_id', 'subject']],
        'deal.won' => ['deal', ['total', 'branch_id', 'customer_id']],
        'conversation.started' => ['conversation', ['channel', 'branch_id', 'customer_id']],
        'survey.answered' => ['survey', ['kind', 'score', 'customer_id']],
    ];

    public const OPS = ['eq', 'neq', 'in', 'gte', 'lte', 'contains', 'empty', 'not_empty'];

    public const ACTIONS = ['assign_user', 'create_todo', 'add_mark', 'set_priority', 'send_sms'];

    /** ⭐ অপেক্ষার সীমা (দিন) — ০ = সাথে সাথে */
    public const MOST_WAIT_DAYS = 90;

    /** বিষয়ের নাম => মডেল — অপেক্ষার পরে জিনিসটা নতুন করে পড়তে */
    public const SUBJECTS = [
        'lead' => Lead::class,
        'ticket' => Ticket::class,
        'deal' => WonDeal::class,
        'conversation' => Conversation::class,
        'survey' => Survey::class,
    ];

    /**
     * ⛔ SMS কেন — ঘটনাই ঠিক করে, কর্মী নয় (abos-64): নিজের অভিযোগ/কথা/জরিপের উত্তর = সেবা; নতুন লিড বা জেতা চুক্তিতে লেখা = প্রচার,
     *   তাই "না" বলা মানুষ পায় না। আগে কর্মী "service" বেছে opt-out পার হতে পারতেন।
     */
    public const SMS_PURPOSE = [
        'lead.created' => 'promotion',
        'ticket.created' => 'service',
        'deal.won' => 'promotion',
        'conversation.started' => 'service',
        'survey.answered' => 'service',
    ];

    /**
     * @param  list<array{field:string, op:string, value?:mixed}>  $conditions
     * @param  list<array<string, mixed>>  $actions
     */
    public function save(int $companyId, string $name, string $trigger, array $conditions, array $actions, ?int $by = null, ?Workflow $workflow = null, ?int $waitDays = null): Workflow
    {
        $this->mustBe($waitDays === null || ($waitDays >= 0 && $waitDays <= self::MOST_WAIT_DAYS), 'Wait 0–'.self::MOST_WAIT_DAYS.' days.');
        $this->mustBe(trim($name) !== '', 'A workflow needs a name.');
        $this->mustBe(isset(self::TRIGGERS[$trigger]), "Unknown trigger: {$trigger}");
        $fields = self::TRIGGERS[$trigger][1];
        foreach ($conditions as $c) {
            $this->mustBe(in_array($c['field'] ?? null, $fields, true), 'A condition can only look at: '.implode(', ', $fields).'.');
            $this->mustBe(in_array($c['op'] ?? null, self::OPS, true), 'Unknown condition: '.($c['op'] ?? ''));
        }
        $this->mustBe($actions !== [], 'A workflow needs at least one action.');
        foreach ($actions as $a) {
            $type = (string) ($a['type'] ?? '');
            $this->mustBe(in_array($type, self::ACTIONS, true), "Unknown action: {$type}");
            match ($type) {
                'assign_user' => $this->mustBe(User::query()->whereKey((int) ($a['user_id'] ?? 0))->where('is_active', true)->exists(), 'Assign to an active user.'),
                'create_todo' => $this->mustBe(trim((string) ($a['subject'] ?? '')) !== '' && (int) ($a['days'] ?? 0) >= 0 && (int) ($a['days'] ?? 0) <= 60, 'A to-do needs words and 0–60 days.'),
                'add_mark' => $this->mustBe(Mark::query()->whereKey((int) ($a['mark_id'] ?? 0))->where('company_id', $companyId)->exists(), 'Pick a mark of this company.'),
                'set_priority' => $this->mustBe($trigger === 'ticket.created' && in_array($a['priority'] ?? null, TicketDesk::PRIORITIES, true), 'Priority is set only on a complaint, to a known priority.'),
                'send_sms' => $this->mustBe(trim((string) ($a['text'] ?? '')) !== '' && ($a['purpose'] ?? null) === self::SMS_PURPOSE[$trigger], 'An SMS needs words, and its purpose is set by the event: '.self::SMS_PURPOSE[$trigger].'.'),
            };
        }

        $workflow ??= new Workflow(['company_id' => $companyId, 'created_by' => $by]);
        $workflow->fill(['name' => trim($name), 'trigger' => $trigger, 'conditions' => array_values($conditions), 'actions' => array_values($actions)]
            + ($waitDays !== null ? ['wait_days' => $waitDays] : []));
        $workflow->save();

        return $workflow;
    }

    /** ⭐ একটা ঘটনা ঘটল — মেলা নিয়মগুলো ক্রমে চলে; ফেরত: কয়টা নিয়ম কাজ করল */
    public function fire(string $trigger, Model $subject, ?CarbonImmutable $now = null): int
    {
        if (! isset(self::TRIGGERS[$trigger])) {
            return 0;
        }
        $now ??= CarbonImmutable::now();
        $companyId = (int) $subject->getAttribute('company_id');
        [$type, $fields] = self::TRIGGERS[$trigger];
        $done = 0;

        $workflows = Workflow::query()->withoutGlobalScopes()->where('company_id', $companyId)->where('trigger', $trigger)
            ->where('is_active', true)->orderBy('sort_order')->orderBy('id')->get();

        foreach ($workflows as $workflow) {
            $ran = WorkflowRun::query()->withoutGlobalScopes()->where('workflow_id', $workflow->id)
                ->where('subject_type', $type)->where('subject_id', $subject->getKey())->exists()
                || WorkflowWait::query()->withoutGlobalScopes()->where('workflow_id', $workflow->id)
                    ->where('subject_type', $type)->where('subject_id', $subject->getKey())->exists();
            if ($ran) {
                continue;
            }
            $row = ['company_id' => $companyId, 'workflow_id' => $workflow->id, 'subject_type' => $type, 'subject_id' => $subject->getKey(), 'at' => $now];

            if (! $this->matches((array) $workflow->conditions, $subject, $fields)) {
                WorkflowRun::query()->create($row + ['status' => 'skipped', 'detail' => ['why' => 'conditions']]);

                continue;
            }

            /* ⭐ অপেক্ষার ধাপ — এখন কিছু করা নয়, সময়টা লিখে রাখা */
            if ((int) $workflow->wait_days > 0) {
                /* ⛔ রিভিউ (abos-64) — দুটো ঘটনা একসাথে এলে দ্বিতীয়টা unique-এ ধাক্কা খেত, আর লিড/টিকিটের সংরক্ষণটাই ভুল দেখাত */
                try {
                    WorkflowWait::query()->create(['company_id' => $companyId, 'workflow_id' => $workflow->id, 'subject_type' => $type,
                        'subject_id' => (int) $subject->getKey(), 'due_at' => $now->addDays((int) $workflow->wait_days)]);
                } catch (UniqueConstraintViolationException) {
                    // ⓘ অন্যজন আগেই বসিয়েছে — একবারই
                }

                continue;
            }

            $done += $this->runActions($workflow, $subject, $row, $now) ? 1 : 0;
        }

        return $done;
    }

    /**
     * ⭐ চতুর্থ ফাঁক ২৭ — সময় হওয়া অপেক্ষাগুলো জাগানো (পাঁচ মিনিটের ঘড়ি)। ফেরত: কয়টা নিয়ম কাজ করল।
     * ⛔ প্রতিটা সারি তালা দিয়ে নেওয়া আর সরানো একই লেনদেনে — দুটো ঘড়ি একসাথে চললেও একবারই চলে।
     */
    public function wake(int $companyId, ?CarbonImmutable $now = null): int
    {
        $now ??= CarbonImmutable::now();
        $done = 0;
        $ids = WorkflowWait::query()->withoutGlobalScopes()->where('company_id', $companyId)->where('due_at', '<=', $now)
            ->orderBy('due_at')->orderBy('id')->limit(500)->pluck('id');

        /*
         * ⛔ রিভিউ (abos-64) — আগে সারি মুছে তারপর লেনদেনের বাইরে কাজ: মাঝে প্রসেস মরলে অপেক্ষা চুপচাপ হারাত। ⇒ এখন তালা, শর্ত দেখা,
         *   কাজ, চলার খাতা আর সারি মোছা — সব একই লেনদেনে। মরলে সব ফিরে যায়, সারি থাকে, পরের পালায় আবার।
         *   কাজের ভুল ভেতরের লেনদেনে (savepoint) ফেরে, "failed" খাতায় থাকে, সারি সরে।
         */
        foreach ($ids as $id) {
            $done += DB::transaction(function () use ($id, $companyId, $now): int {
                $wait = WorkflowWait::query()->withoutGlobalScopes()->whereKey($id)->lockForUpdate()->first();
                if ($wait === null) {
                    return 0;
                }
                $ran = $this->wakeOne($wait, $companyId, $now);
                $wait->delete();

                return $ran;
            });
        }

        return $done;
    }

    private function wakeOne(WorkflowWait $wait, int $companyId, CarbonImmutable $now): int
    {
        $row = ['company_id' => $companyId, 'workflow_id' => $wait->workflow_id, 'subject_type' => $wait->subject_type,
            'subject_id' => $wait->subject_id, 'at' => $now];
        $workflow = Workflow::query()->withoutGlobalScopes()->where('company_id', $companyId)->whereKey($wait->workflow_id)->first();
        $class = self::SUBJECTS[$wait->subject_type] ?? null;
        $subject = $class !== null ? $class::query()->withoutGlobalScopes()->where('company_id', $companyId)->whereKey($wait->subject_id)->first() : null;

        $why = match (true) {
            $workflow === null || ! $workflow->is_active => 'workflow_off',
            $subject === null => 'gone',
            ! $this->matches((array) $workflow->conditions, $subject, self::TRIGGERS[$workflow->trigger][1] ?? []) => 'no_longer',
            default => null,
        };
        if ($why !== null) {
            WorkflowRun::query()->create($row + ['status' => 'skipped', 'detail' => ['why' => $why, 'waited' => (int) ($workflow?->wait_days ?? 0)]]);

            return 0;
        }

        return $this->runActions($workflow, $subject, $row, $now) ? 1 : 0;
    }

    /** @param array<string, mixed> $row */
    private function runActions(Workflow $workflow, Model $subject, array $row, CarbonImmutable $now): bool
    {
        try {
            $detail = CompanyContext::forCompany((int) $row['company_id'], fn () => DB::transaction(function () use ($workflow, $subject, $now) {
                $out = [];
                foreach ((array) $workflow->actions as $action) {
                    $out[] = [$action['type'] => $this->act($action, $subject, $now, (string) $workflow->trigger)];
                }

                return $out;
            }));
            WorkflowRun::query()->create($row + ['status' => 'done', 'detail' => $detail]);

            return true;
        } catch (Throwable $e) {
            WorkflowRun::query()->create($row + ['status' => 'failed', 'detail' => ['error' => mb_substr($e->getMessage(), 0, 300)]]);

            return false;
        }
    }

    /** @param list<array{field:string, op:string, value?:mixed}> $conditions */
    private function matches(array $conditions, Model $subject, array $fields): bool
    {
        foreach ($conditions as $c) {
            if (! in_array($c['field'], $fields, true)) {
                return false;
            }
            $have = $subject->getAttribute($c['field']);
            $want = $c['value'] ?? null;
            $ok = match ($c['op']) {
                'eq' => (string) $have === (string) $want,
                'neq' => (string) $have !== (string) $want,
                'in' => in_array((string) $have, array_map('strval', (array) $want), true),
                /* ⓘ টাকার তুলনা bcmath-এ — দুই পাশই সাদা দশমিক সংখ্যা হলে তবেই */
                'gte' => self::plainNumber($have) && self::plainNumber($want) && bccomp((string) $have, (string) $want, 4) >= 0,
                'lte' => self::plainNumber($have) && self::plainNumber($want) && bccomp((string) $have, (string) $want, 4) <= 0,
                'contains' => $want !== null && $want !== '' && mb_stripos((string) $have, (string) $want) !== false,
                'empty' => $have === null || $have === '',
                'not_empty' => $have !== null && $have !== '',
                default => false,
            };
            if (! $ok) {
                return false;
            }
        }

        return true;
    }

    /** @param array<string, mixed> $action */
    private function act(array $action, Model $subject, CarbonImmutable $now, string $trigger = ''): string
    {
        $customerId = $subject->getAttribute('customer_id') !== null ? (int) $subject->getAttribute('customer_id') : null;

        switch ($action['type']) {
            case 'assign_user':
                $userId = (int) $action['user_id'];
                if (! User::query()->whereKey($userId)->where('is_active', true)->exists()) {
                    throw new InvalidArgumentException("User {$userId} can no longer take work.");
                }
                if ($subject instanceof Ticket) {
                    app(TicketRouting::class)->byHand($subject, $userId, null, $now);
                } elseif ($subject instanceof Lead || $subject instanceof Conversation) {
                    $subject->owner_user_id = $userId;
                    $subject->save();
                } else {
                    return 'skipped: nothing to assign';
                }

                return 'user '.$userId;

            case 'create_todo':
                $owner = isset($action['user_id']) ? (int) $action['user_id'] : $this->ownerOf($subject);
                $leadId = $subject instanceof Lead ? (int) $subject->id : null;
                if ($owner === null || ($leadId === null && $customerId === null)) {
                    return 'skipped: no owner or no customer';
                }
                $activity = app(Activities::class)->schedule([
                    'kind' => 'todo', 'subject' => (string) $action['subject'], 'owner_user_id' => $owner,
                    'due_at' => $now->addDays((int) ($action['days'] ?? 0)), 'lead_id' => $leadId, 'customer_id' => $customerId,
                ]);

                return 'activity '.$activity->id;

            case 'add_mark':
                $mark = Mark::query()->findOrFail((int) $action['mark_id']);
                if ($customerId === null) {
                    return 'skipped: no customer';
                }
                $customer = Customer::acrossDealers()->findOrFail($customerId);
                app(CustomerMarks::class)->give($customer, $mark);

                return 'mark '.$action['mark_id'];

            case 'set_priority':
                if (! $subject instanceof Ticket) {
                    return 'skipped: not a complaint';
                }
                app(TicketDesk::class)->change($subject, ['priority' => (string) $action['priority']], $now);

                return 'priority '.$action['priority'];

            case 'send_sms':
                [$phone, $customer] = $this->phoneOf($subject, $customerId);
                if ($phone === null) {
                    return 'skipped: no phone';
                }
                /* ⛔ ঘটনার উদ্দেশ্য — সারিতে যা লেখা আছে তা নয় (পুরনো সারিতে "service" থাকলেও) */
                $purpose = self::SMS_PURPOSE[$trigger] ?? 'promotion';
                if ($customer !== null && ! app(ConsentRegister::class)->mayTell($customer, ConsentChannel::SMS, $purpose)) {
                    return 'skipped: no consent';
                }
                if ($customer === null && $purpose === 'promotion') {
                    return 'skipped: no consent';
                }
                $text = strtr((string) $action['text'], [
                    '{name}' => (string) ($customer?->name_en ?? $subject->getAttribute('contact_name') ?? $subject->getAttribute('name') ?? ''),
                    '{ticket}' => (string) ($subject->getAttribute('ticket_no') ?? ''),
                ]);
                $sms = app(SmsOutboxService::class)->queue($phone, $text, 'crm_workflow', (int) $subject->getKey());

                return 'sms '.$sms->id;
        }

        return 'skipped';
    }

    private function ownerOf(Model $subject): ?int
    {
        $id = match (true) {
            $subject instanceof Lead, $subject instanceof Conversation => $subject->owner_user_id,
            $subject instanceof Ticket => $subject->assignee_user_id,
            $subject instanceof Survey => $subject->owner_user_id,
            $subject instanceof WonDeal => $subject->won_by,
            default => null,
        };

        return $id !== null ? (int) $id : null;
    }

    /** @return array{0: ?string, 1: ?Customer} */
    private function phoneOf(Model $subject, ?int $customerId): array
    {
        $customer = $customerId !== null ? Customer::acrossDealers()->find($customerId) : null;
        $raw = $customer?->phone
            ?? $subject->getAttribute('contact_mobile')
            ?? $subject->getAttribute('mobile')
            ?? $subject->getAttribute('phone')
            ?? ($subject instanceof Conversation && in_array($subject->channel, ['sms', 'whatsapp'], true) ? $subject->address : null);

        return [ConsentRegister::phone($raw), $customer];
    }

    private function mustBe(bool $ok, string $message): void
    {
        if (! $ok) {
            throw new InvalidArgumentException($message);
        }
    }

    private static function plainNumber(mixed $v): bool
    {
        return (is_int($v) || is_string($v)) && preg_match('/^-?\d+(\.\d+)?$/', (string) $v) === 1;
    }
}
