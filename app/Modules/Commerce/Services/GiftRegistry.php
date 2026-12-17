<?php

declare(strict_types=1);

namespace App\Modules\Commerce\Services;

use App\Modules\Commerce\Models\OnlineOrder;
use App\Modules\Commerce\Models\RegistryGift;
use App\Modules\Commerce\Models\Storefront;
use App\Modules\Commerce\Models\WishlistItem;
use App\Modules\Commerce\Models\WishlistShare;
use App\Modules\Commerce\Support\OnlineOrderStatus;
use Illuminate\Http\Request;

/**
 * ⭐ গ্যাপ ১৪ — উপহারের তালিকা (Shopify/Amazon-এর gift registry-র মতো), শেয়ার করা পছন্দের তালিকার ওপর।
 *
 * ⓘ লিংক থেকে "উপহার দিন" চাপলে সেশনে তালিকাটা মনে থাকে; সেই সেশনের অর্ডারে তালিকার পণ্যগুলো "দেওয়া হয়েছে"-তে জমে
 *    (অর্ডার বসার একই লেনদেনে, অর্ডার আর পণ্যপ্রতি একবার)। বাতিল অর্ডার গোনা হয় না।
 * ⛔ কে কিনলেন তা তালিকার মালিক বা অন্য কেউ দেখেন না — কেবল সংখ্যা; তালিকার মালিক নিজের তালিকা থেকে নিজে কিনলে জমে না।
 */
final class GiftRegistry
{
    public const SESSION = 'commerce_registry.';

    /** ⓘ তালিকাটা এই দোকানের হলে সেশনে মনে রাখা; না হলে কিছুই না */
    public function remember(Request $request, Storefront $shop, string $token): bool
    {
        $share = WishlistShare::query()->where('storefront_id', $shop->id)->where('token', $token)->first();

        if ($share === null) {
            return false;
        }

        $request->session()->put(self::SESSION.$shop->id, (int) $share->id);

        return true;
    }

    public function rememberedFor(Request $request, Storefront $shop): ?int
    {
        $id = $request->hasSession() ? $request->session()->get(self::SESSION.$shop->id) : null;

        return is_numeric($id) ? (int) $id : null;
    }

    public function forget(Request $request, Storefront $shop): void
    {
        if ($request->hasSession()) {
            $request->session()->forget(self::SESSION.$shop->id);
        }
    }

    /**
     * ⓘ অর্ডার বসার লেনদেনের ভেতরে ডাকা ([[StorefrontController::placeFor()]])।
     *
     * @param  list<array{product_id: int, qty: string}>  $lines
     */
    public function record(?int $shareId, Storefront $shop, OnlineOrder $order, array $lines): void
    {
        $share = $shareId === null ? null : WishlistShare::query()->where('storefront_id', $shop->id)->find($shareId);

        // ⛔ নিজের তালিকা থেকে নিজে কেনা উপহার নয়
        if ($share === null || (int) $share->customer_id === (int) $order->customer_id) {
            return;
        }

        $wanted = WishlistItem::query()->where('storefront_id', $shop->id)->where('customer_id', $share->customer_id)->pluck('product_id')->map(fn ($id) => (int) $id)->all();

        foreach ($lines as $line) {
            if (in_array((int) $line['product_id'], $wanted, true)) {
                RegistryGift::query()->firstOrCreate(
                    ['online_order_id' => $order->id, 'product_id' => (int) $line['product_id']],
                    ['wishlist_share_id' => $share->id, 'qty' => (string) $line['qty']],
                );
            }
        }
    }

    /** @return array<int, string> পণ্য → কতটা দেওয়া হয়েছে (বাতিল অর্ডার বাদ) */
    public function given(int $shareId): array
    {
        return RegistryGift::query()->where('wishlist_share_id', $shareId)
            ->whereHas('order', fn ($q) => $q->where('status', '!=', OnlineOrderStatus::CANCELLED->value))
            ->selectRaw('product_id, SUM(qty) as q')->groupBy('product_id')->pluck('q', 'product_id')
            ->map(fn ($q) => (string) $q)->all();
    }
}
