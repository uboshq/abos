<?php

declare(strict_types=1);

namespace App\Modules\Promotion\Services;

use App\Core\Contracts\SalesOffers;
use App\Core\Services\SettingsService;
use App\Core\Support\CompanyContext;
use App\Models\BranchModule;
use App\Modules\Promotion\Models\Promotion;
use App\Modules\Promotion\Models\PromotionApplication;
use App\Modules\Promotion\Models\PromotionCoupon;
use App\Modules\Promotion\Support\BenefitKind;
use App\Modules\Promotion\Support\ScopeKind;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * ⭐ বিক্রয়ের জানালার Promotion-দিক — [[SalesOffers]] চুক্তি (অডিট §১১, ২৯ সেপ্টেম্বর ২০২৬)।
 *
 * ⓘ হিসাব আর বসানো সবটা পুরনো দুই জায়গার: কী খাটে [[PromotionDesk::suggest()]],
 * বসানো [[PromotionDesk::apply()]] (ইঞ্জিনকে আবার জিজ্ঞেস, ছাদে তালা, দুইবার নয়),
 * উল্টানো [[PromotionReversal::forSource()]]। ⛔ এখানে কোনো নতুন নিয়ম নেই — থাকলে
 * চালানের ছাড় আর কাউন্টারের ছাড় একদিন দুই রকম হত।
 *
 * ⓘ কেবল টাকার ছাড় (শতাংশ, নির্দিষ্ট টাকা) এখান দিয়ে বসে। ⚠️ মাল দেওয়ার অফার
 * উপহারের পর্দায় ([[PromotionGiftController]]) — ওখানে গুদাম, লট আর মজুদ নড়ে; পয়েন্ট
 * আর জমা বিলের টাকায় কিছু বদলায় না, তাই এই প্যানেলের কাজ নয়।
 */
final class PromotionSalesOffers implements SalesOffers
{
    /** @var list<BenefitKind> বিলের সারির টাকা কমায় যে সুবিধাগুলো */
    public const BILLABLE = [BenefitKind::PERCENT, BenefitKind::AMOUNT];

    public function __construct(
        private readonly PromotionDesk $desk,
        private readonly PromotionReversal $reversal,
        private readonly BillOfferDesk $billDesk,
    ) {}

    /**
     * ⛔ প্রচার মডিউলের সুইচ মানে — কোম্পানির `promotion.enabled` আর এই শাখার বন্ধ-তালিকা, মেনুর একই দুই প্রশ্ন
     * ([[MenuBuilder::moduleEnabled()]])। ⓘ আগে সবসময় `true` ছিল: যে কোম্পানি প্রচার বন্ধ রেখেছে, তার চালানেও
     * অফারের অংশ দেখাত (৪ অক্টোবর ২০২৬, abos-bb)।
     */
    public function enabled(): bool
    {
        if (! (bool) app(SettingsService::class)->get('promotion.enabled', true)) {
            return false;
        }

        return ! in_array('promotion', BranchModule::switchedOffIn(CompanyContext::branchId()), true);
    }

    public function suggest(array $line): array
    {
        $found = $this->desk->suggest($line);

        return [
            'eligible' => $found['eligible']->map(fn (array $row) => [
                'id' => (int) $row['promotion']->id,
                'code' => (string) $row['promotion']->code,
                'name' => $row['promotion']->name(),
                'kind' => $row['benefit']->kind->value,
                'kind_label' => $row['benefit']->kind->label(),
                'worth' => (string) $row['worth'],
                'billable' => in_array($row['benefit']->kind, self::BILLABLE, true),
            ])->values()->all(),

            'almost' => $found['almost']->map(fn (array $row) => [
                'id' => (int) $row['promotion']->id,
                'code' => (string) $row['promotion']->code,
                'name' => $row['promotion']->name(),
                'short_by' => (string) $row['short_by'],
            ])->values()->all(),
        ];
    }

    public function apply(int $offerId, array $line, string $sourceType, int $sourceId, int $sourceLineId): string
    {
        $offer = Promotion::query()->find($offerId);

        if ($offer === null) {
            throw ValidationException::withMessages(['promotion' => __('promotion::validation.not_found')]);
        }

        /*
         * ⛔ টাকার ছাড় না হলে এখান দিয়ে নয় — ইঞ্জিনকে আবার জিজ্ঞেস করে ধরন দেখা হয়,
         * পর্দার কথায় নয়। ⓘ মাল দেওয়ার অফার এখানে বসালে বিলে কোনো ছাড় বসত না,
         * অথচ অফারের খাতায় "প্রয়োগ হয়েছে" লেখা থাকত — মাল না দিয়েই।
         */
        $fit = collect($this->desk->suggest($line)['eligible'])
            ->first(fn (array $row) => (int) $row['promotion']->id === $offerId);

        if ($fit !== null && ! in_array($fit['benefit']->kind, self::BILLABLE, true)) {
            throw ValidationException::withMessages([
                'promotion' => __('promotion::validation.not_a_bill_discount', ['code' => $offer->code]),
            ]);
        }

        // ⓘ না খাটলে ডেস্ক নিজেই থামায় (not_eligible) — দ্বিতীয় বার্তা লেখা হয়নি
        $applied = $this->desk->apply($offer, $line, $sourceType, $sourceId, $sourceLineId);

        return (string) $applied->worth;
    }

    /** ⭐ বান্ডল/কম্বো — গোটা বিল দেখে ([[BillOfferDesk]]) */
    public function billSuggest(array $lines): array
    {
        return $this->billDesk->suggest($lines);
    }

    public function applyBill(int $offerId, array $lines, string $sourceType, int $sourceId, array $sourceLineIds): array
    {
        $offer = Promotion::query()->find($offerId);
        if ($offer === null) {
            throw ValidationException::withMessages(['promotion' => __('promotion::validation.not_found')]);
        }

        return $this->billDesk->apply($offer, $lines, $sourceType, $sourceId, $sourceLineIds);
    }

    public function remove(int $offerId, string $sourceType, int $sourceId, int $sourceLineId): void
    {
        DB::transaction(function () use ($offerId, $sourceType, $sourceId, $sourceLineId) {
            $row = PromotionApplication::query()
                ->where('promotion_id', $offerId)
                ->where('source_type', $sourceType)
                ->where('source_id', $sourceId)
                ->where('source_line_id', $sourceLineId)
                ->whereNull('reversed_at')
                ->lockForUpdate()
                ->first();

            if ($row === null) {
                throw ValidationException::withMessages(['promotion' => __('promotion::validation.not_applied_here')]);
            }

            /*
             * ⓘ কেবল টাকার ছাড়ই এখান দিয়ে বসে ([[apply()]]), তাই উল্টাতে উপহার,
             * কুপন বা পয়েন্টের কিছু নেই — সারিটা উল্টানো লেখা হয়, মোছা নয়
             * (নিরীক্ষায় থাকে কে কখন বসিয়েছিলেন আর তুলেছিলেন)।
             */
            $row->reversed_at = now();
            $row->reversed_by = auth()->id();
            $row->save();
        });
    }

    public function appliedOn(string $sourceType, int $sourceId): array
    {
        return PromotionApplication::query()
            ->with('promotion')
            ->where('source_type', $sourceType)
            ->where('source_id', $sourceId)
            ->whereNull('reversed_at')
            ->orderBy('id')
            ->get()
            ->map(fn (PromotionApplication $row) => [
                'offer_id' => (int) $row->promotion_id,
                'line_id' => $row->source_line_id !== null ? (int) $row->source_line_id : null,
                'code' => (string) ($row->promotion?->code ?? ''),
                'name' => (string) ($row->promotion?->name() ?? ''),
                'worth' => (string) $row->worth,
            ])->values()->all();
    }

    public function reverseAll(string $sourceType, int $sourceId): void
    {
        $this->reversal->forSource($sourceType, $sourceId);
        // ⭐ উল্টানো বিলের স্ট্যাম্পও বাতিল ([[CustomerGates::voidStamps()]])
        app(CustomerGates::class)->voidStamps($sourceType, $sourceId);
    }

    public function earnStamps(array $lines, int $customerId, string $sourceType, int $sourceId): void
    {
        app(CustomerGates::class)->earnStamps($lines, $customerId, $sourceType, $sourceId);
    }

    public function referralRewards(string $sourceType, int $sourceId): array
    {
        return app(CustomerGates::class)->referralRewards($sourceType, $sourceId);
    }

    /** ⓘ আজ চালু রেফারেল-অফারগুলোর মধ্যে সবচেয়ে বড় পুরস্কার (কাউন্টারের [[referralRewards()]]-এর একই ঘর, `value_from`) */
    public function liveReferralReward(): string
    {
        if (! $this->enabled()) {
            return '0';
        }

        $live = Promotion::query()->where('company_id', CompanyContext::id())->liveOn(now())->select('id');
        $most = \App\Modules\Promotion\Models\PromotionCondition::query()->whereIn('promotion_id', $live)
            ->where('kind', \App\Modules\Promotion\Support\ConditionKind::REFERRAL->value)->where('value_from', '>', 0)->max('value_from');

        return bcadd((string) ($most ?? '0'), '0', 4);
    }

    /**
     * ⓘ আজ চালু কুপন-ধরনের অফার, রেফারেলের দরজাসহ — অতিথির নামে বাঁধা, একবারের কুপন ([[CouponDesk::issue()]]); না থাকলে null।
     *   খাটানোর সময় অফারের দরজা আবার দেখে: রেফার হয়ে আসা ক্রেতার প্রথম বিল ([[Promotion::gatesFit()]])।
     */
    public function issueReferralCoupon(int $customerId): ?array
    {
        if (! $this->enabled()) {
            return null;
        }

        $offer = Promotion::query()->where('company_id', CompanyContext::id())->liveOn(now())
            ->where('type', \App\Modules\Promotion\Support\PromotionType::COUPON->value)
            ->whereIn('id', \App\Modules\Promotion\Models\PromotionCondition::query()
                ->where('kind', \App\Modules\Promotion\Support\ConditionKind::REFERRAL->value)->select('promotion_id'))
            ->orderBy('id')->first();
        if ($offer === null) {
            return null;
        }

        $coupon = app(CouponDesk::class)->issue($offer, 1, null, ['max_uses' => 1, 'max_uses_per_customer' => 1, 'customer_id' => $customerId])->first();

        return $coupon === null ? null : ['code' => (string) $coupon->code, 'promotion_id' => (int) $offer->id];
    }

    public function carryOrderCoupons(array $orderIds, int $invoiceId, string $room): void
    {
        app(CouponDesk::class)->carryToBill($orderIds, $invoiceId, $room);
    }

    public function couponOffer(string $code): ?array
    {
        /* ⓘ কোম্পানির পরিধি মডেলের নিজের স্কোপ বসায় — অন্যের কোড এখানে অদৃশ্য ([[CouponDesk::redeem()]] একই) */
        $coupon = PromotionCoupon::query()->with('promotion')->where('code', PromotionCoupon::normalise($code))->first();

        if ($coupon === null || ! $coupon->is_active || $coupon->promotion === null) {
            return null;
        }

        return ['id' => (int) $coupon->promotion->id, 'name' => $coupon->promotion->name()];
    }

    public function redeemCoupon(string $code, array $line, string $sourceType, int $sourceId, int $sourceLineId): string
    {
        $applied = app(CouponDesk::class)->redeem($code, $line, $sourceType, $sourceId, null, $sourceLineId);

        /*
         * ⛔ টাকার ছাড় না হলে কাউন্টারের সারিতে নয় — মাল বা পয়েন্টের কুপন বিলের দাম কমায় না, অথচ "খাটানো" লেখা থাকত।
         * ⓘ থামলে পুরো লেনদেন ফেরে, ব্যবহারটাও ([[CouponDesk::redeem()]] একই লেনদেনের ভেতরে)।
         */
        if (! in_array($applied->benefit_kind, self::BILLABLE, true)) {
            throw ValidationException::withMessages([
                'coupon' => __('promotion::validation.not_a_bill_discount', ['code' => PromotionCoupon::normalise($code)]),
            ]);
        }

        return (string) $applied->worth;
    }

    public function shareableCoupons(?string $code = null, int $limit = 50): array
    {
        if (! $this->enabled()) {
            return [];
        }

        $now = now();
        $today = $now->toDateString();

        /* ⓘ অফারের "সই হয়ে আজ চালু" প্রশ্নটা অফারের নিজের স্কোপে ([[Promotion::scopeLiveOn()]]) — দুই জায়গায় দুই নিয়ম নয় */
        $query = PromotionCoupon::query()->with('promotion')
            ->where('is_active', true)->whereNull('customer_id')->whereColumn('used_count', '<', 'max_uses')
            ->where(fn ($q) => $q->whereNull('valid_from')->orWhere('valid_from', '<=', $today))
            ->where(fn ($q) => $q->whereNull('valid_to')->orWhere('valid_to', '>=', $today))
            ->whereHas('promotion', fn ($q) => $q->liveOn($now));

        if ($code !== null) {
            $query->where('code', PromotionCoupon::normalise($code));
        }

        return $query->orderBy('code')->limit(max(1, min($limit, 200)))->get()
            ->filter(fn (PromotionCoupon $c) => $c->promotion !== null && $c->promotion->isLiveOn($now))
            ->map(fn (PromotionCoupon $c) => ['code' => (string) $c->code, 'name' => $c->promotion->name()])
            ->values()->all();
    }

    public function pointsOf(int $customerId): array
    {
        $ledger = app(LoyaltyLedger::class);
        $points = $ledger->balance($customerId);

        // ⓘ ঋণাত্মক ব্যালান্স (খরচের বিল বাতিলে) খরচযোগ্য নয় — পর্দায় শূন্য
        if (bccomp($points, '0', 4) < 0) {
            $points = '0';
        }

        // ⓘ সদস্যপদের স্তর — কাউন্টারের "সদস্য:" ঘর ([[MemberTiers]])
        return ['points' => $points, 'worth' => $ledger->worthOf($points), 'tier' => app(MemberTiers::class)->nameOf($customerId), 'tier_days' => app(MemberTiers::class)->daysLeftOf($customerId)];
    }

    public function pointsWorth(string $points): string
    {
        return app(LoyaltyLedger::class)->worthOf($points);
    }

    public function givePointsBack(string $sourceType, int $sourceId, string $fraction, string $returnType, int $returnId): string
    {
        // ⓘ প্রচার বন্ধ থাকলেও খরচ হওয়া পয়েন্ট ক্রেতার — ফেরত খাতার নিজের কাজ, সুইচ দেখে না
        return app(LoyaltyLedger::class)->giveBack($sourceType, $sourceId, $fraction, $returnType, $returnId);
    }

    public function redeemPoints(int $customerId, string $points, string $sourceType, int $sourceId): string
    {
        $ledger = app(LoyaltyLedger::class);
        $ledger->redeem($customerId, $points, $sourceType, $sourceId);

        return $ledger->worthOf($points);
    }

    public function earnPoints(array $line, string $sourceType, int $sourceId, int $sourceLineId): string
    {
        $earned = '0';

        foreach ($this->desk->suggest($line)['eligible'] as $row) {
            if ($row['benefit']->kind !== BenefitKind::POINTS) {
                continue;
            }

            // ⓘ ডেস্ক নিজেই একই লেনদেনে খাতায় জমা করে ([[PromotionDesk::apply()]] → [[LoyaltyLedger::earn()]])
            $applied = $this->desk->apply($row['promotion'], $line, $sourceType, $sourceId, $sourceLineId);
            $earned = bcadd($earned, (string) $applied->benefit_amount, 4);
        }

        return $earned;
    }

    /** ⭐ ক্যাশব্যাক — [[earnPoints()]]-এর মতোই, সুবিধা `credit`; ডেস্ক খাতায় বসায়, টাকা তোলে বিক্রয় */
    public function earnCashback(array $line, string $sourceType, int $sourceId, int $sourceLineId): string
    {
        $earned = '0';

        foreach ($this->desk->suggest($line)['eligible'] as $row) {
            if ($row['benefit']->kind !== BenefitKind::CREDIT) {
                continue;
            }

            $applied = $this->desk->apply($row['promotion'], $line, $sourceType, $sourceId, $sourceLineId);
            $earned = bcadd($earned, (string) $applied->worth, 4);
        }

        return $earned;
    }

    public function billPointsToEarn(string $net, string $gross, string $extraDiscount, ?int $customerId = null): array
    {
        $rule = app(BillPointRule::class);

        return [
            'points' => $rule->pointsFor($net, $gross, $extraDiscount, $customerId),
            'over_cap' => $rule->on() && $rule->overDiscountCap($gross, $extraDiscount),
        ];
    }

    public function earnBillPoints(int $customerId, string $net, string $gross, string $extraDiscount, string $sourceType, int $sourceId): string
    {
        $points = app(BillPointRule::class)->pointsFor($net, $gross, $extraDiscount, $customerId);

        if (bccomp($points, '0', 4) <= 0) {
            return '0';
        }

        app(LoyaltyLedger::class)->earnForBill($customerId, $points, $sourceType, $sourceId);
        app(PointsProgram::class)->firstBillBonuses($customerId, $sourceType, $sourceId);

        return $points;
    }

    public function pointsExcludedCategories(): array
    {
        return app(PointsProgram::class)->excludedCategories();
    }

    public function takeBackBillPoints(int $customerId, string $fraction, string $billSourceType, int $billId, int $returnId): string
    {
        return app(PointsProgram::class)->takeBackForReturn($customerId, $fraction, $billSourceType, $billId, $returnId);
    }

    public function checkPointsSpend(string $points, string $worth, string $bill): void
    {
        app(BillPointRule::class)->checkSpend($points, $worth, $bill);
    }

    public function pointsToEarn(array $line): string
    {
        $points = '0';

        foreach ($this->desk->suggest($line)['eligible'] as $row) {
            if ($row['benefit']->kind === BenefitKind::POINTS) {
                $points = bcadd($points, (string) $row['benefit']->amount, 4);
            }
        }

        return $points;
    }

    /**
     * ⭐ ক্রেতার ডিসপ্লের অফার — আজ চলমান, এই শাখার সবার জন্য খোলা ([[SalesOffers::showcase()]])।
     * ⛔ ক্রেতা, ক্রেতার ধরন, এলাকা, গুদাম বা বিক্রির পথ বাঁধা অফার বাদ; শাখা বাঁধা থাকলে কেবল এই শাখার।
     */
    public function showcase(int $branchId, int $limit = 3): array
    {
        if (! $this->enabled()) {
            return [];
        }

        // ⓘ গুদাম বা বিক্রির পথ বাঁধা অফারও বাদ — কাউন্টারের প্রতিটা বিলে খাটে কি না নিশ্চিত নয়, আর ডিসপ্লেতে ভুল আশা দেওয়া যায় না
        $private = [ScopeKind::CUSTOMER->value, ScopeKind::PARTY_TYPE->value, ScopeKind::LOCATION->value,
            ScopeKind::CHANNEL->value, ScopeKind::WAREHOUSE->value];
        $bn = app()->getLocale() === 'bn';

        return Promotion::query()
            ->liveOn(now())
            ->whereDoesntHave('scopes', fn ($q) => $q->whereIn('kind', $private))
            ->where(fn ($q) => $q->whereDoesntHave('scopes', fn ($s) => $s->where('kind', ScopeKind::BRANCH->value))
                ->orWhereHas('scopes', fn ($s) => $s->where('kind', ScopeKind::BRANCH->value)->where('target_id', $branchId)))
            ->orderByDesc('priority')->orderBy('ends_on')->orderBy('id')
            ->limit(max(1, min($limit, 6)))
            ->get()
            ->map(fn (Promotion $offer): array => [
                'name' => (string) (($bn ? $offer->name_bn : null) ?: $offer->name_en),
                'summary' => $offer->summary !== null && $offer->summary !== '' ? (string) $offer->summary : null,
                'ends_on' => $offer->ends_on?->toDateString() ?? '',
            ])->values()->all();
    }

    public function pointsOfMany(array $customerIds): array
    {
        if ($customerIds === []) {
            return [];
        }

        return \App\Modules\Promotion\Models\LoyaltyEntry::query()->whereIn('customer_id', $customerIds)
            ->groupBy('customer_id')->selectRaw('customer_id, COALESCE(SUM(points), 0) as pts')->pluck('pts', 'customer_id')
            ->map(fn ($pts) => (string) $pts)->all();
    }

    public function pointsOnPaper(string $sourceType, int $sourceId): array
    {
        // ⓘ পাওয়া ধনাত্মক, খরচ ঋণাত্মক লেখা ([[LoyaltyLedger::redeem()]]); উল্টানো সারি আর তার উল্টোটা দুটোই বাদ
        $rows = \App\Modules\Promotion\Models\LoyaltyEntry::query()
            ->where('source_type', $sourceType)->where('source_id', $sourceId)
            ->whereIn('kind', [\App\Modules\Promotion\Support\LoyaltyKind::EARN->value, \App\Modules\Promotion\Support\LoyaltyKind::REDEEM->value])
            ->whereDoesntHave('reversal')
            ->groupBy('kind')->selectRaw('kind, COALESCE(SUM(points), 0) as pts')->pluck('pts', 'kind');

        return [
            'earned' => bcadd((string) ($rows[\App\Modules\Promotion\Support\LoyaltyKind::EARN->value] ?? '0'), '0', 2),
            'spent' => bcmul((string) ($rows[\App\Modules\Promotion\Support\LoyaltyKind::REDEEM->value] ?? '0'), '-1', 2),
        ];
    }

    public function fittedItems(array $promotionIds): array
    {
        if ($promotionIds === []) {
            return [];
        }

        return \App\Modules\Promotion\Models\ComboItem::query()->whereIn('promotion_id', $promotionIds)->where('fitted', true)
            ->get(['promotion_id', 'product_id'])->groupBy('promotion_id')
            ->map(fn ($items) => $items->pluck('product_id')->map(fn ($id) => (int) $id)->values()->all())->all();
    }
}
