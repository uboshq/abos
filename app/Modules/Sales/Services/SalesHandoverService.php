<?php

declare(strict_types=1);

namespace App\Modules\Sales\Services;

use App\Core\Contracts\SalesHandover;
use App\Models\User;
use App\Modules\Sales\Models\Lead;
use App\Modules\Sales\Models\Opportunity;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * ⭐ লিড আর সুযোগের হাতবদল — বিক্রয়ের দিক ([[SalesHandover]], CRM তৃতীয় ফাঁক ১৬)।
 *
 * ⓘ প্রতিটা সারি আলাদা save — অডিটে প্রতিটার আগের আর নতুন মালিক থাকে। তালা দিয়ে পড়া, তারপর লেখা: একই সময়ে আরেকজন
 *   একই লিড অন্য কাউকে দিলে দ্বিতীয়জন তালা পেরিয়ে দেখেন সেটা আর আগের মানুষের হাতে নেই, তাই ছোঁয়া হয় না।
 */
final class SalesHandoverService implements SalesHandover
{
    public function __construct(
        private readonly LeadService $leads,
        private readonly OpportunityService $deals,
    ) {}

    public function openOf(User $actor, int $userId): ?array
    {
        return ['leads' => $this->openLeads($actor, $userId)->count(), 'deals' => $this->openDeals($actor, $userId)->count()];
    }

    public function handOver(User $actor, int $fromUserId, int $toUserId, bool $leads, bool $deals): array
    {
        if ($fromUserId === $toUserId) {
            throw new InvalidArgumentException(__('sales::handover.same_person'));
        }
        if ($leads && ! $this->leads->owners()->contains('id', $toUserId)) {
            throw new InvalidArgumentException(__('sales::handover.cannot_take_leads'));
        }
        if ($deals && ! $this->deals->salespeople()->contains('id', $toUserId)) {
            throw new InvalidArgumentException(__('sales::handover.cannot_take_deals'));
        }

        $to = User::query()->whereKey($toUserId)->firstOrFail();

        return DB::transaction(function () use ($actor, $fromUserId, $toUserId, $to, $leads, $deals): array {
            $moved = ['leads' => [], 'deals' => [], 'skipped' => 0];
            if ($leads) {
                foreach ($this->openLeads($actor, $fromUserId)->lockForUpdate()->get() as $lead) {
                    /* ⛔ নতুন মালিক নিজে দেখতে না পেলে সরে না (Service Mgt-এর রিভিউ) */
                    if (! $this->leads->visibleTo($to)->whereKey($lead->id)->exists()) {
                        $moved['skipped']++;

                        continue;
                    }
                    $lead->forceFill(['owner_user_id' => $toUserId])->save();
                    $moved['leads'][] = (int) $lead->id;
                }
            }
            if ($deals) {
                foreach ($this->openDeals($actor, $fromUserId)->lockForUpdate()->get() as $deal) {
                    if (! $this->deals->visibleTo($to)->whereKey($deal->id)->exists()) {
                        $moved['skipped']++;

                        continue;
                    }
                    $deal->forceFill(['salesperson_user_id' => $toUserId])->save();
                    $moved['deals'][] = (int) $deal->id;
                }
            }

            return $moved;
        });
    }

    public function receivers(): array
    {
        return $this->leads->owners()->concat($this->deals->salespeople())->unique('id')->sortBy('name')
            ->mapWithKeys(fn (User $u) => [(int) $u->id => (string) $u->name])->all();
    }

    /** @return Builder<Lead> */
    private function openLeads(User $actor, int $userId): Builder
    {
        return $this->leads->visibleTo($actor)->where('sal_leads.owner_user_id', $userId)
            ->whereNotIn('sal_leads.status', [Lead::LOST, Lead::CONVERTED]);
    }

    /** @return Builder<Opportunity> */
    private function openDeals(User $actor, int $userId): Builder
    {
        return $this->deals->visibleTo($actor)->where('sal_opportunities.salesperson_user_id', $userId)
            ->whereHas('stage', fn ($q) => $q->where('is_won', false)->where('is_lost', false));
    }
}
