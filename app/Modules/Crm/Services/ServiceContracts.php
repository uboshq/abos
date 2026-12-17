<?php

declare(strict_types=1);

namespace App\Modules\Crm\Services;

use App\Core\Contracts\CustomerServiceContracts;
use App\Core\Support\CompanyContext;
use App\Modules\Crm\Models\ContractSetting;
use App\Modules\Crm\Models\ContractSla;
use App\Modules\Crm\Models\ContractTerm;
use App\Modules\Crm\Models\Ticket;
use App\Modules\Crm\Models\TicketEntitlement;
use App\Modules\Crm\Support\ModulesOn;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * সেবা চুক্তির CRM-এর দিক (CRM ধাপ C3+; NEXUS CrmContracts-এর নিয়ম, PHP-তে নতুন করে লেখা)।
 *
 * ⛔ খাতা একটাই (CO, ১৭ ডিসেম্বর ২০২৬): চুক্তি লেখা, চালু, বাতিল, নম্বর, বিল আর মেয়াদ — সব Service মডিউলে। এখানে পড়া হয়
 * [[CustomerServiceContracts]] দিয়ে, Service-এর মডেল সরাসরি নয়; Service বন্ধ থাকলে চুক্তির অংশ পুরো চুপ।
 *
 * CRM যা যোগ করে (Service-এ যা নেই):
 *  - অগ্রাধিকার ধরে চুক্তির ঘণ্টা ([[setHours()]]) — চুক্তিওয়ালা গ্রাহকের অভিযোগ সেই ঘণ্টায় চলে।
 *  - কটা অভিযোগ চুক্তিতে চলবে ([[setTerms()]]) — সীমা পেরোলে "exhausted", টাকা লাগবে। চুক্তির বাইরে রাখতে কারণ লাগে
 *    ("overridden")। সিদ্ধান্ত প্রতি অভিযোগে একবার, সারিটা বদলায় না।
 *  - নবায়ন ([[dayWork()]]): শেষ তারিখের N দিন আগে চুক্তির CRM-মালিকের নামে একটা কাজ, একবারই। খসড়া চুক্তি Service-এর কাজ।
 * ⛔ শাখা: চুক্তি গ্রাহকের শাখায়, গ্রাহক-ID ধরে।
 */
final class ServiceContracts
{
    public function __construct(
        private readonly CustomerServiceContracts $book,
        private readonly ModulesOn $modules,
    ) {}

    /** @param  array<string, array{0:int, 1:int}>  $hours অগ্রাধিকার => [প্রথম উত্তর, সমাধান] */
    public function setHours(int $contractId, array $hours): void
    {
        $companyId = (int) CompanyContext::id();
        foreach ($hours as $priority => [$first, $resolve]) {
            $this->mustBe(in_array($priority, TicketDesk::PRIORITIES, true), "Unknown priority: {$priority}");
            $this->mustBe($first > 0 && $first <= $resolve, "The first answer cannot be due after the resolution ({$priority}).");
            ContractSla::query()->updateOrCreate(
                ['contract_id' => $contractId, 'priority' => $priority],
                ['company_id' => $companyId, 'first_hours' => $first, 'resolve_hours' => $resolve],
            );
        }
    }

    /** @param  array{tickets_limit?:int|null, owner_user_id?:int|null}  $terms */
    public function setTerms(int $contractId, array $terms): ContractTerm
    {
        if (isset($terms['tickets_limit'])) {
            $this->mustBe((int) $terms['tickets_limit'] >= 0, 'A ticket allowance cannot be negative.');
        }

        return ContractTerm::query()->updateOrCreate(
            ['contract_id' => $contractId],
            ['company_id' => (int) CompanyContext::id(), ...array_intersect_key($terms, array_flip(['tickets_limit', 'owner_user_id']))],
        );
    }

    /** এই দিনে গ্রাহকের চালু চুক্তি — Service বন্ধ থাকলে নেই। @return array{id:int, document_no:string, title:string, ends_on:string}|null */
    public function coverFor(int $customerId, CarbonImmutable $on): ?array
    {
        return $this->modules->on('service') ? $this->book->activeOn($customerId, $on->toDateString()) : null;
    }

    /** একটা চুক্তি, দেয়ালের ভেতরে — Service বন্ধ থাকলে নেই। @return array{id:int, customer_id:int, document_no:string, title:string, status:string, ends_on:string}|null */
    public function one(int $contractId): ?array
    {
        return $this->modules->on('service') ? $this->book->one($contractId) : null;
    }

    /** অগ্রাধিকারের ঘণ্টা মুছে কোম্পানির ঘণ্টায় ফেরা */
    public function clearHours(int $contractId, string $priority): void
    {
        ContractSla::query()->where('contract_id', $contractId)->where('priority', $priority)->delete();
    }

    /** @return list<array{id:int, document_no:string, title:string, status:string, starts_on:string, ends_on:string, url:?string}> */
    public function ofCustomer(int $customerId): array
    {
        return $this->modules->on('service') ? $this->book->ofCustomer($customerId) : [];
    }

    /**
     * অভিযোগটা চুক্তিতে কি না — একবারই লেখা। চুক্তি না থাকলে কিছু লেখা হয় না।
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
            /* ⓘ একই চুক্তির দুই অভিযোগ একসাথে সীমা না পেরোয় — শর্তের সারিতে তালা (না থাকলে বানিয়ে) */
            $made = ContractTerm::query()->firstOrCreate(['contract_id' => $contract['id']], ['company_id' => $ticket->company_id]);
            $terms = ContractTerm::query()->whereKey($made->id)->lockForUpdate()->first() ?? $made;
            if ($outsideReason !== null && trim($outsideReason) !== '') {
                $state = 'overridden';
            } else {
                $used = TicketEntitlement::query()->where('contract_id', $contract['id'])->where('state', 'covered')->count();
                $state = $terms->tickets_limit !== null && $used >= (int) $terms->tickets_limit ? 'exhausted' : 'covered';
            }

            return TicketEntitlement::query()->create([
                'company_id' => $ticket->company_id,
                'ticket_id' => $ticket->id,
                'contract_id' => $contract['id'],
                'state' => $state,
                'reason' => $state === 'overridden' ? trim((string) $outsideReason) : null,
                'decided_by' => $byUserId,
                'decided_at' => $now,
            ]);
        });
    }

    /** চুক্তিতে চলা অভিযোগের এই অগ্রাধিকারের ঘণ্টা, চুক্তি বললে। @return array{0:int, 1:int}|null */
    public function hoursFor(Ticket $ticket, string $priority): ?array
    {
        $entitlement = TicketEntitlement::query()->where('ticket_id', $ticket->id)->first();
        if ($entitlement === null || $entitlement->state === 'overridden' || $entitlement->contract_id === null) {
            return null;
        }
        $row = ContractSla::query()->where('contract_id', $entitlement->contract_id)->where('priority', $priority)->first();

        return $row === null ? null : [(int) $row->first_hours, (int) $row->resolve_hours];
    }

    /**
     * নবায়নের কাজ: শেষ তারিখের N দিন আগের চালু চুক্তিতে CRM-মালিকের নামে একটা কাজ, একবারই।
     * ⓘ মালিক না থাকলে কাজ খোলা হয় না, তবু "জানানো হয়েছে" চিহ্ন বসে — পরদিন আবার চেষ্টা নয়।
     *
     * @return array{told:int, tasks:int}
     */
    public function dayWork(int $companyId, ?CarbonImmutable $today = null): array
    {
        $today ??= CarbonImmutable::today();

        return CompanyContext::forCompany($companyId, function () use ($companyId, $today) {
            $out = ['told' => 0, 'tasks' => 0];
            if (! $this->modules->on('service')) {
                return $out;
            }
            $settings = ContractSetting::query()->where('company_id', $companyId)->first();
            $daysBefore = $settings !== null ? (int) $settings->renew_days_before : 30;

            foreach ($this->book->endingBetween($companyId, $today->toDateString(), $today->addDays($daysBefore)->toDateString()) as $contract) {
                DB::transaction(function () use ($companyId, $contract, &$out) {
                    $made = ContractTerm::query()->firstOrCreate(['contract_id' => $contract['id']], ['company_id' => $companyId]);
                    $terms = ContractTerm::query()->whereKey($made->id)->lockForUpdate()->first();
                    if ($terms === null || $terms->renewal_told_at !== null) {
                        return;
                    }
                    $terms->renewal_told_at = now();
                    if ($terms->owner_user_id !== null) {
                        $task = app(Activities::class)->schedule([
                            'kind' => 'todo',
                            'subject' => "Renew {$contract['document_no']} — {$contract['title']} (ends {$contract['ends_on']})",
                            'due_at' => now(),
                            'owner_user_id' => (int) $terms->owner_user_id,
                            'customer_id' => $contract['customer_id'],
                        ], (int) $terms->owner_user_id);
                        $terms->renewal_activity_id = $task->id;
                        $out['tasks']++;
                    }
                    $terms->save();
                    $out['told']++;
                });
            }

            return $out;
        });
    }

    private function mustBe(bool $ok, string $message): void
    {
        if (! $ok) {
            throw new InvalidArgumentException($message);
        }
    }
}
