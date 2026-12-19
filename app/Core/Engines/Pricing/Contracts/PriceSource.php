<?php

declare(strict_types=1);

namespace App\Core\Engines\Pricing\Contracts;

/**
 * ⭐ দাম ইঞ্জিনের ডাটা-দরজা — মডিউল দেয় (বিউটি: bw_services, bw_service_prices, bw_service_variants)।
 */
interface PriceSource
{
    /** তালিকার মূল দাম। */
    public function basePrice(int $itemId): string;

    /**
     * বিশেষ দামগুলো — প্রতিটায় যে যে মাপ মেলে (null = সবখানে)।
     *
     * @return list<array{brand_id:?int, branch_id:?int, tier:?string, price:string, valid_from:?string}>
     */
    public function overrides(int $itemId): array;

    /** রূপের বাড়তি দাম (যেমন লম্বা চুল)। */
    public function variantExtra(int $itemId, int $variantId): string;
}
