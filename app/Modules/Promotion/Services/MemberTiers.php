<?php

declare(strict_types=1);

namespace App\Modules\Promotion\Services;

use App\Core\Engines\Approval\ApprovalEngine;
use App\Core\Support\CompanyContext;
use App\Core\Support\DocumentStatus;
use App\Models\Approval;
use App\Models\User;
use App\Modules\Customer\Models\Customer;
use App\Modules\Customer\Services\CustomerService;
use App\Modules\Promotion\Models\CustomerTier;
use App\Modules\Promotion\Models\MemberTier;
use App\Modules\Promotion\Models\TierChange;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * ⭐ সদস্যপদ ও স্তর — মালিকের ১৫ ডিসেম্বরের নমুনা ("গত ১২ মাসের কেনাকাটা দেখে গ্রাহক নিজে থেকে স্তরে ওঠে-নামে; চাইলে
 *   হাতেও বসানো যায়"), ১৭ ডিসেম্বর: "শীঘ্রই" মেনু আসল পর্দা।
 *
 * ⓘ এক নিয়ম, এক জায়গা:
 *   · স্তর = সক্রিয় স্তরগুলোর মধ্যে সবচেয়ে উঁচুটা যার সীমা ≤ গত ১২ মাসের পাকা বিলের মোট (ফেরত বাদ)।
 *   · পয়েন্ট আলাদা খাতা নয় — একই [[LoyaltyLedger]]; স্তর কেবল বিলের পয়েন্টে গুণ দেয় ([[multiplierFor()]] → [[BillPointRule]])।
 *   · ⛔ হাতে বদল সইয়ে ([[requestChange()]]); সইয়ের ছক বন্ধ থাকলে কেবল মালিক নিজে সরাসরি বসাতে পারেন।
 *   · হাতে বসানো স্তর (`manual`) নিজে নড়ে না — আবার নিজে-চলায় ফেরাতে "নিজে হিসাব"-এ ফেরানোর অনুরোধ (to = null)।
 */
final class MemberTiers
{
    public const MODULE = 'promotion';

    public const ACTION = 'tier_change';

    private const SCALE = 4;

    public function __construct(private readonly ApprovalEngine $approvals) {}

    /** @return Collection<int, MemberTier> সীমা ধরে নিচ থেকে ওপরে */
    public function tiers(bool $activeOnly = false): Collection
    {
        MemberTier::ensureFor();

        return MemberTier::query()->when($activeOnly, fn ($q) => $q->where('is_active', true))
            ->orderBy('min_spend')->orderBy('sort')->get();
    }

    /** ⭐ কেনাকাটার মোটে কোন স্তর — সক্রিয়দের মধ্যে সবচেয়ে উঁচু যার সীমা ছোঁয়া */
    public function tierForSpend(string $spend, ?Collection $tiers = null): ?MemberTier
    {
        $tiers ??= $this->tiers(true);

        return $tiers->filter(fn (MemberTier $t): bool => bccomp($spend, (string) $t->min_spend, self::SCALE) >= 0)->last();
    }

    /**
     * ⭐ গত ১২ মাসের কেনাকাটা — পাকা বিলের মোট বিয়োগ পাকা ফেরত, গ্রাহক ধরে।
     *
     * @param  list<int>|null  $customerIds  null = এই কোম্পানির যাদের বিল আছে সবাই
     * @return array<int, string>
     */
    public function spendOf(?array $customerIds = null): array
    {
        $from = now()->subMonths(12)->toDateString();
        $sum = fn (string $table) => DB::table($table)
            ->where('company_id', CompanyContext::id())
            ->whereIn('status', DocumentStatus::POSTED)
            ->whereNull('deleted_at')
            ->whereNotNull('customer_id')
            ->where('trx_date', '>=', $from)
            ->when($customerIds !== null, fn ($q) => $q->whereIn('customer_id', $customerIds))
            ->groupBy('customer_id')
            ->selectRaw('customer_id, COALESCE(SUM(total), 0) AS t')
            ->pluck('t', 'customer_id');

        $spend = [];
        foreach ($sum('sal_invoices') as $id => $total) {
            $spend[(int) $id] = (string) $total;
        }
        foreach ($sum('sal_returns') as $id => $total) {
            $spend[(int) $id] = bcsub($spend[(int) $id] ?? '0', (string) $total, self::SCALE);
        }

        return $spend;
    }

    /**
     * ⭐ নিজে ওঠানামা — `auto` সারিগুলো আবার মেপে বসায়; `manual` ছোঁয় না। ⓘ রোজ রাতে কমান্ড ([[MemberTiersRecalc]])
     *   আর পাতার "এখনই হিসাব করুন"। ফেরত: কতজনের স্তর বদলাল।
     *
     * @param  list<int>|null  $customerIds
     */
    public function recalculate(?array $customerIds = null): int
    {
        $tiers = $this->tiers(true);
        if ($tiers->isEmpty()) {
            return 0;
        }

        $spend = $this->spendOf($customerIds);
        $existing = CustomerTier::query()->when($customerIds !== null, fn ($q) => $q->whereIn('customer_id', $customerIds))
            ->get()->keyBy('customer_id');
        $ids = collect(array_keys($spend))->merge($existing->keys())->unique();
        $moved = 0;

        foreach ($ids as $customerId) {
            $row = $existing->get($customerId);
            $total = $spend[(int) $customerId] ?? '0';

            if ($row !== null && $row->source === CustomerTier::MANUAL) {
                $row->forceFill(['spend_12m' => $total])->save();

                continue;
            }

            $tier = $this->tierForSpend($total, $tiers);
            if ($tier === null) {
                continue;
            }

            if ($row === null) {
                CustomerTier::query()->create(['company_id' => CompanyContext::id(), 'customer_id' => (int) $customerId, 'tier_id' => $tier->id,
                    'source' => CustomerTier::AUTO, 'spend_12m' => $total, 'since' => now()]);
                $moved++;

                continue;
            }

            $changed = (int) $row->tier_id !== (int) $tier->id;
            $row->forceFill(['spend_12m' => $total] + ($changed ? ['tier_id' => $tier->id, 'since' => now()] : []))->save();
            $moved += $changed ? 1 : 0;
        }

        return $moved;
    }

    public function rowOf(int $customerId): ?CustomerTier
    {
        return CustomerTier::query()->with('tier')->where('customer_id', $customerId)->first();
    }

    /** ⓘ কাউন্টারের ওপরের "সদস্য:" ঘর — স্তরের নাম, না থাকলে ফাঁকা */
    public function nameOf(int $customerId): string
    {
        return (string) ($this->rowOf($customerId)?->tier?->name() ?? '');
    }

    /**
     * ⭐ সদস্যপদ কত দিন বাকি — স্তর বসার দিন থেকে ১২ মাস (স্তর ১২ মাসের কেনায় মাপা হয়); স্তর না থাকলে null।
     * ⓘ কাউন্টারের টপ বারের "সদস্য: … · n দিন বাকি" (অ্যাপোলো, ১৮ ডিসেম্বর ২০২৬)। মেয়াদ পেরোলে ০।
     */
    public function daysLeftOf(int $customerId): ?int
    {
        $row = $this->rowOf($customerId);
        if ($row === null || $row->tier === null || $row->since === null) {
            return null;
        }

        return max(0, (int) now()->startOfDay()->diffInDays($row->since->copy()->addYear()->startOfDay(), false));
    }

    /**
     * ⭐ বিলের পয়েন্টের গুণ — স্তর না থাকলে বা বন্ধ স্তরে ১। ⛔ ঋণাত্মক বা শূন্য গুণ ১ ধরা হয়।
     */
    public function multiplierFor(int $customerId): string
    {
        $tier = $this->rowOf($customerId)?->tier;

        if ($tier === null || ! $tier->is_active || bccomp((string) $tier->points_multiplier, '0', 2) <= 0) {
            return '1';
        }

        return (string) $tier->points_multiplier;
    }

    /**
     * ⭐ স্তর হাতে বদলের অনুরোধ — `$to` null মানে আবার নিজে-চলায় ফেরানো।
     * ⛔ সইয়ের ছক বন্ধ: কেবল মালিক (Super Admin), আর তাঁরটা সরাসরি বসে, কাগজে লেখা থাকে।
     */
    public function requestChange(Customer $customer, ?MemberTier $to, string $reason, User $by): TierChange
    {
        $reason = trim($reason);
        if ($reason === '') {
            throw ValidationException::withMessages(['reason' => __('promotion::tiers.reason_needed')]);
        }

        $flowOn = $this->approvals->requires(self::MODULE, self::ACTION, null, class_basename(TierChange::class));

        if (! $flowOn && ! CustomerService::isSuperAdmin($by)) {
            throw ValidationException::withMessages(['tier_id' => __('promotion::tiers.approvals_off')]);
        }

        return DB::transaction(function () use ($customer, $to, $reason, $by, $flowOn): TierChange {
            $waiting = TierChange::query()->where('customer_id', $customer->id)->where('status', TierChange::PENDING)
                ->lockForUpdate()->exists();
            if ($waiting) {
                throw ValidationException::withMessages(['tier_id' => __('promotion::tiers.already_waiting')]);
            }

            $current = $this->rowOf((int) $customer->id);
            $change = TierChange::query()->create([
                'company_id' => CompanyContext::id(),
                'branch_id' => $customer->branch_id,
                'customer_id' => (int) $customer->id,
                'from_tier_id' => $current?->tier_id,
                'to_tier_id' => $to?->id,
                'reason' => mb_substr($reason, 0, 500),
                'status' => TierChange::PENDING,
                'requested_by' => $by->id,
            ]);

            if (! $flowOn) {
                $this->apply($change);

                return $change->fresh();
            }

            $approval = $this->approvals->request(
                document: $change,
                module: self::MODULE,
                action: self::ACTION,
                amount: null,
                reason: __('promotion::tiers.word', ['customer' => $customer->name(), 'from' => $current?->tier?->name() ?? '—',
                    'to' => $to?->name() ?? __('promotion::tiers.auto')]),
                userId: $by->id,
            );

            if ($approval === null) {
                throw ValidationException::withMessages(['tier_id' => __('promotion::tiers.approvals_off')]);
            }

            $change->forceFill(['approval_id' => $approval->id])->save();

            return $change->fresh();
        });
    }

    /** ⭐ শেষ সই পড়লে বসে, "না" হলে কেবল লেখা থাকে ([[ApplyTheSignedTierChange]]) */
    public function applySigned(Approval $approval): void
    {
        DB::transaction(function () use ($approval): void {
            $change = TierChange::query()->withoutGlobalScopes()->where('company_id', $approval->company_id)
                ->whereKey($approval->approvable_id)->lockForUpdate()->first();

            if ($change === null || $change->status !== TierChange::PENDING) {
                return;
            }

            if ($approval->status === Approval::REJECTED) {
                $change->forceFill(['status' => TierChange::REJECTED, 'decided_at' => now()])->save();

                return;
            }

            if ($approval->status === Approval::APPROVED) {
                $this->apply($change);
            }
        });
    }

    private function apply(TierChange $change): void
    {
        $row = CustomerTier::query()->withoutGlobalScopes()->where('company_id', $change->company_id)
            ->where('customer_id', $change->customer_id)->lockForUpdate()->first();

        if ($change->to_tier_id === null) {
            // ⓘ নিজে-চলায় ফেরানো — পরের হিসাবে ১২ মাসের কেনাকাটা ধরে বসে
            $row?->forceFill(['source' => CustomerTier::AUTO])->save();
            $change->forceFill(['status' => TierChange::APPLIED, 'decided_at' => now()])->save();
            CompanyContext::forCompany((int) $change->company_id, fn () => $this->recalculate([(int) $change->customer_id]));

            return;
        }

        if ($row === null) {
            CustomerTier::query()->create(['company_id' => $change->company_id, 'customer_id' => $change->customer_id, 'tier_id' => $change->to_tier_id,
                'source' => CustomerTier::MANUAL, 'spend_12m' => 0, 'since' => now()]);
        } else {
            $row->forceFill(['tier_id' => $change->to_tier_id, 'source' => CustomerTier::MANUAL, 'since' => now()])->save();
        }

        $change->forceFill(['status' => TierChange::APPLIED, 'decided_at' => now()])->save();
    }
}
