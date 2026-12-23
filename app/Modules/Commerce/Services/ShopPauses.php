<?php

declare(strict_types=1);

namespace App\Modules\Commerce\Services;

use App\Modules\Commerce\Models\ShopPause;
use App\Modules\Commerce\Models\Storefront;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * ⭐ গ্যাপ ২০ — দোকান সাময়িক বন্ধ (Shopify-র "pause and build"/BigCommerce-এর "down for maintenance"-এর মতো, তবে দোকান দেখা যায়)।
 *
 * ⓘ চালু থাকলে দোকানের ওপরে বার্তা আর কবে খুলবে; অনলাইন চেকআউট ফেরে ([[StorefrontController::checkout()]])।
 *    কর্মীর বসানো অর্ডার, মার্কেটপ্লেসের অর্ডার আর সাবস্ক্রিপশন এতে থামে না — ওগুলো দোকানের দরজা দিয়ে আসে না।
 * ⛔ এক দোকানে একসাথে একটাই চালু বন্ধ — নতুনটা বসালে আগেরটা বন্ধ (দোকানের সারি তালা দিয়ে); শেষের সময় শুরুর পরে।
 */
final class ShopPauses
{
    public function current(Storefront $shop, ?CarbonInterface $at = null): ?ShopPause
    {
        $at ??= now();

        return ShopPause::query()->where('storefront_id', $shop->id)->where('is_active', true)
            ->where('starts_at', '<=', $at)
            ->where(fn ($q) => $q->whereNull('ends_at')->orWhere('ends_at', '>', $at))
            ->latest('id')->first();
    }

    /** @param array{starts_at: CarbonInterface, ends_at: ?CarbonInterface, message_en: string, message_bn: ?string} $data */
    public function set(Storefront $shop, array $data, ?int $userId): ShopPause
    {
        if ($data['ends_at'] !== null && ! $data['ends_at']->greaterThan($data['starts_at'])) {
            throw ValidationException::withMessages(['ends_at' => __('commerce::shop_pause.refuse.ends_before')]);
        }

        return DB::transaction(function () use ($shop, $data, $userId): ShopPause {
            Storefront::acrossBranches()->whereKey($shop->id)->lockForUpdate()->first();
            ShopPause::query()->where('storefront_id', $shop->id)->where('is_active', true)->get()->each(fn (ShopPause $p) => $p->update(['is_active' => false]));

            return ShopPause::query()->create([...$data, 'storefront_id' => $shop->id, 'is_active' => true, 'created_by' => $userId]);
        });
    }

    public function stop(ShopPause $pause): void
    {
        DB::transaction(function () use ($pause): void {
            ShopPause::query()->whereKey($pause->id)->lockForUpdate()->first()?->update(['is_active' => false]);
        });
    }
}
