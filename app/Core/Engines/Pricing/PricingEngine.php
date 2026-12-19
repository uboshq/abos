<?php

declare(strict_types=1);

namespace App\Core\Engines\Pricing;

use App\Core\Engines\Pricing\Contracts\PriceSource;

/**
 * ⭐ দাম ইঞ্জিন — কোন সেবার কোন দাম, এক জায়গায় (মালিক, ১৯ ডিসেম্বর ২০২৬: "সেন্ট্রালি সব কিছু")।
 *
 * ⓘ সবচেয়ে নির্দিষ্টটা জেতে: শাখা > ব্র্যান্ড > সবখানে; তারপর কর্মীর স্তর (জুনিয়র/সিনিয়র/মাস্টার) মিললে আরও এক ধাপ;
 *   সমান হলে যার valid_from পরে। তারপর রূপের বাড়তি দাম।
 * ⓘ বুকিং পাতা, রিসেপশন, বিল আর API — সবাই এখান থেকে দাম নেয়; কেউ নিজে টেবিল খুঁজে দাম বের করে না।
 * ⏳ ফাঁকা সময়ের ছাড় (অফ-পিক) আর সার্ভিস চার্জ B3-এ এখানেই আসবে — আলাদা জায়গায় নয়।
 */
final class PricingEngine
{
    public function __construct(private readonly PriceSource $source) {}

    public function servicePrice(int $itemId, ?int $variantId = null, ?int $brandId = null, ?int $branchId = null, ?string $tier = null, ?string $on = null): string
    {
        $on ??= now()->toDateString();
        $best = null;
        $bestScore = -1;
        $bestFrom = '';

        foreach ($this->source->overrides($itemId) as $o) {
            if (($o['branch_id'] !== null && $o['branch_id'] !== $branchId)
                || ($o['brand_id'] !== null && $o['brand_id'] !== $brandId)
                || ($o['tier'] !== null && $o['tier'] !== $tier)
                || ($o['valid_from'] !== null && $o['valid_from'] > $on)) {
                continue;
            }

            $score = ($o['branch_id'] !== null ? 4 : 0) + ($o['brand_id'] !== null ? 2 : 0) + ($o['tier'] !== null ? 1 : 0);
            $from = (string) ($o['valid_from'] ?? '');

            if ($score > $bestScore || ($score === $bestScore && $from > $bestFrom)) {
                [$best, $bestScore, $bestFrom] = [$o['price'], $score, $from];
            }
        }

        $price = $best ?? $this->source->basePrice($itemId);

        if ($variantId !== null) {
            $price = bcadd($price, $this->source->variantExtra($itemId, $variantId), 4);
        }

        return $price;
    }
}
