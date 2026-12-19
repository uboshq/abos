<?php

declare(strict_types=1);

namespace App\Modules\Beauty\Booking;

use App\Core\Engines\Pricing\Contracts\PriceSource;
use App\Modules\Beauty\Models\Service;
use App\Modules\Beauty\Models\ServicePrice;
use App\Modules\Beauty\Models\ServiceVariant;

/**
 * ⭐ বিউটির টেবিলে দাম ইঞ্জিনের দরজা ([[PriceSource]])।
 */
final class BeautyPrices implements PriceSource
{
    public function basePrice(int $itemId): string
    {
        return (string) (Service::query()->where('id', $itemId)->value('price') ?? '0');
    }

    public function overrides(int $itemId): array
    {
        return ServicePrice::query()->where('service_id', $itemId)->get(['brand_id', 'branch_id', 'tier', 'price', 'valid_from'])
            ->map(fn ($r): array => [
                'brand_id' => $r->brand_id === null ? null : (int) $r->brand_id,
                'branch_id' => $r->branch_id === null ? null : (int) $r->branch_id,
                'tier' => $r->tier,
                'price' => (string) $r->price,
                'valid_from' => $r->valid_from === null ? null : substr((string) $r->valid_from, 0, 10),
            ])->all();
    }

    public function variantExtra(int $itemId, int $variantId): string
    {
        return (string) (ServiceVariant::query()->where('service_id', $itemId)->where('id', $variantId)->value('extra_price') ?? '0');
    }
}
