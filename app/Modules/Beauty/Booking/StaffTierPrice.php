<?php

declare(strict_types=1);

namespace App\Modules\Beauty\Booking;

use App\Core\Engines\Pricing\PricingEngine;
use App\Modules\Beauty\Models\BranchProfile;
use App\Modules\Beauty\Models\Professional;

/**
 * ⭐ কর্মীর স্তরের দাম (পরিকল্পনা §13 সারি 50): একই সেবা জুনিয়রের হাতে এক দাম, সিনিয়র/মাস্টারের হাতে আরেক।
 * দাম সবসময় [[PricingEngine::servicePrice()]] থেকে — শাখা > ব্র্যান্ড > স্তর, সবচেয়ে নির্দিষ্ট সারি জেতে;
 * স্তরের সারি না থাকলে আগের মতোই সাধারণ দাম। বুকিং ([[BeautyBookingStore::linePrice()]]) আর বিল ([[BeautyCheckout]]) দুটোই এখান থেকে।
 */
final class StaffTierPrice
{
    public function __construct(private readonly PricingEngine $pricing) {}

    public function of(int $serviceId, ?int $variantId, ?int $branchId, ?int $professionalId): string
    {
        $tier = $professionalId === null ? null : Professional::query()->whereKey($professionalId)->value('tier');

        return $this->pricing->servicePrice($serviceId, $variantId, $this->brand($branchId), $branchId, $tier === null ? null : (string) $tier);
    }

    /**
     * শুধু তখনই দাম, যখন কর্মীর স্তর দামটা বদলায় — নইলে null (ডাকা জায়গা নিজের আগের দাম রাখে)।
     * হাঁটা-অতিথির বিল এটাই ডাকে: স্তরের সারি না থাকলে বিল আগের মতো পণ্যের দামে।
     */
    public function onlyIfTierChangesIt(int $serviceId, ?int $branchId, ?int $professionalId): ?string
    {
        if ($professionalId === null) {
            return null;
        }
        $tiered = $this->of($serviceId, null, $branchId, $professionalId);
        $plain = $this->pricing->servicePrice($serviceId, null, $this->brand($branchId), $branchId);

        return bccomp($tiered, $plain, 4) === 0 ? null : $tiered;
    }

    /**
     * ⭐ দামটা কোথা থেকে — 'list' (শাখা/ব্র্যান্ডের দামের তালিকা), 'tier' (কর্মীর স্তরের দাম), নইলে 'manual'।
     *   বুকিংয়ের লাইনে লেখা থাকে ([[BeautyBookingStore]]); বিলে কেবল list/tier দাম-নিয়মের মাফ পায় ([[\App\Modules\Beauty\Services\BeautyCheckout]])।
     */
    public function sourceOf(int $serviceId, ?int $variantId, ?int $branchId, ?int $professionalId, string $price): string
    {
        if (bccomp($price, $this->pricing->servicePrice($serviceId, $variantId, $this->brand($branchId), $branchId), 4) === 0) {
            return 'list';
        }

        return $professionalId !== null && bccomp($price, $this->of($serviceId, $variantId, $branchId, $professionalId), 4) === 0 ? 'tier' : 'manual';
    }

    private function brand(?int $branchId): ?int
    {
        $brand = $branchId === null ? null : BranchProfile::query()->where('branch_id', $branchId)->value('brand_id');

        return $brand === null ? null : (int) $brand;
    }
}
