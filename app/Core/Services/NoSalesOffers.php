<?php

declare(strict_types=1);

namespace App\Core\Services;

use App\Core\Contracts\SalesOffers;
use Illuminate\Validation\ValidationException;

/**
 * অফারের ব্যবস্থা বন্ধ — প্রশ্নে খালি উত্তর, বসাতে চাইলে পরিষ্কার "না"।
 *
 * ⓘ Promotion মডিউল বন্ধ বা নেই এমন কোম্পানিতে বিক্রি অবিকল আগের মতো চলে;
 * ⚠️ তবু কেউ ঠিকানা টাইপ করে বসাতে চাইলে নীরবে কিছু না করে বার্তা দেয়।
 */
final class NoSalesOffers implements SalesOffers
{
    public function enabled(): bool
    {
        return false;
    }

    public function suggest(array $line): array
    {
        return ['eligible' => [], 'almost' => []];
    }

    public function apply(int $offerId, array $line, string $sourceType, int $sourceId, int $sourceLineId): string
    {
        throw ValidationException::withMessages(['promotion' => __('core.offers_off')]);
    }

    public function remove(int $offerId, string $sourceType, int $sourceId, int $sourceLineId): void
    {
        throw ValidationException::withMessages(['promotion' => __('core.offers_off')]);
    }

    public function appliedOn(string $sourceType, int $sourceId): array
    {
        return [];
    }

    public function reverseAll(string $sourceType, int $sourceId): void
    {
        // ⓘ কিছুই বসানো নেই — উল্টানোরও কিছু নেই
    }

    public function carryOrderCoupons(array $orderIds, int $invoiceId, string $room): void
    {
        // ⓘ অফার বন্ধ — কোনো কুপন কাটা হয়নি
    }

    public function couponOffer(string $code): ?array
    {
        return null;
    }

    public function redeemCoupon(string $code, array $line, string $sourceType, int $sourceId, int $sourceLineId): string
    {
        throw ValidationException::withMessages(['coupon' => __('core.offers_off')]);
    }

    public function shareableCoupons(?string $code = null, int $limit = 50): array
    {
        return [];
    }

    public function pointsOf(int $customerId): array
    {
        return ['points' => '0', 'worth' => '0'];
    }

    public function pointsWorth(string $points): string
    {
        return '0';
    }

    public function givePointsBack(string $sourceType, int $sourceId, string $fraction, string $returnType, int $returnId): string
    {
        return '0';
    }

    public function redeemPoints(int $customerId, string $points, string $sourceType, int $sourceId): string
    {
        throw ValidationException::withMessages(['points' => __('core.offers_off')]);
    }

    public function earnPoints(array $line, string $sourceType, int $sourceId, int $sourceLineId): string
    {
        return '0';
    }

    public function pointsToEarn(array $line): string
    {
        return '0';
    }

    public function showcase(int $branchId, int $limit = 3): array
    {
        return [];
    }

    public function billPointsToEarn(string $net, string $gross, string $extraDiscount, ?int $customerId = null): array
    {
        return ['points' => '0', 'over_cap' => false];
    }

    public function earnBillPoints(int $customerId, string $net, string $gross, string $extraDiscount, string $sourceType, int $sourceId): string
    {
        return '0';
    }

    public function pointsExcludedCategories(): array
    {
        return [];
    }

    public function takeBackBillPoints(int $customerId, string $fraction, string $billSourceType, int $billId, int $returnId): string
    {
        return '0';
    }

    public function checkPointsSpend(string $points, string $worth, string $bill): void {}

    public function billSuggest(array $lines): array
    {
        return [];
    }

    public function applyBill(int $offerId, array $lines, string $sourceType, int $sourceId, array $sourceLineIds): array
    {
        throw ValidationException::withMessages(['lines' => __('core.offers_off')]);
    }

    public function earnCashback(array $line, string $sourceType, int $sourceId, int $sourceLineId): string
    {
        return '0';
    }

    public function earnStamps(array $lines, int $customerId, string $sourceType, int $sourceId): void {}

    public function referralRewards(string $sourceType, int $sourceId): array
    {
        return [];
    }

    public function liveReferralReward(): string
    {
        return '0';
    }

    public function issueReferralCoupon(int $customerId): ?array
    {
        return null;
    }

    public function pointsOfMany(array $customerIds): array
    {
        return [];
    }

    public function fittedItems(array $promotionIds): array
    {
        return [];
    }

    public function pointsOnPaper(string $sourceType, int $sourceId): array
    {
        return ['earned' => '0', 'spent' => '0'];
    }
}
