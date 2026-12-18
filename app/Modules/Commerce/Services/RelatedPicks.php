<?php

declare(strict_types=1);

namespace App\Modules\Commerce\Services;

use App\Modules\Commerce\Models\StorefrontProduct;
use App\Modules\Inventory\Models\Product;
use Illuminate\Validation\ValidationException;

/**
 * ⭐ গ্যাপ ৩৯ — কর্মীর বাছা "এগুলোও দেখুন" (Magento related/up-sell/cross-sell, Shopify "complementary products", BigCommerce related)।
 * ⓘ পণ্যের কোড লিখে বাছা; কেবল এই দোকানে তালিকাভুক্ত অন্য পণ্য, বড়জোর [[MAX]]টা, লেখার ক্রমে।
 * ⓘ দেখানোর সময় কেবল যা এখন তাকে আছে ([[StorefrontController::product()]]) — পরে বাদ পড়া পণ্য নিজে থেকেই লুকায়।
 * ⛔ কেবল দেখানো — দাম, ছাড়, মজুদ কিছুই নয়।
 */
final class RelatedPicks
{
    public const MAX = 8;

    /** @return array<int, int> রাখা পণ্যের id */
    public function save(StorefrontProduct $listing, string $codes): array
    {
        $wanted = array_values(array_unique(array_filter(array_map(fn (string $c) => mb_strtoupper(trim($c)), preg_split('/[\s,;]+/u', $codes) ?: []))));

        if (count($wanted) > self::MAX) {
            throw ValidationException::withMessages(['related' => __('commerce::related.refuse.too_many', ['max' => self::MAX])]);
        }

        $listed = StorefrontProduct::query()->where('storefront_id', $listing->storefront_id)->pluck('product_id')->map(fn ($id) => (int) $id)->all();
        $found = Product::query()->whereIn('id', $listed)->whereIn('code', $wanted)->pluck('id', 'code')->mapWithKeys(fn ($id, $code) => [mb_strtoupper((string) $code) => (int) $id])->all();

        $missing = array_values(array_filter($wanted, fn (string $c) => ! isset($found[$c])));
        if ($missing !== []) {
            throw ValidationException::withMessages(['related' => __('commerce::related.refuse.unknown', ['codes' => implode(', ', $missing)])]);
        }

        $ids = array_values(array_filter(array_map(fn (string $c) => $found[$c], $wanted), fn (int $id) => $id !== (int) $listing->product_id));
        $listing->fill(['related' => $ids === [] ? null : $ids])->save();

        return $ids;
    }

    /** @return array<int, string> কোড, রাখার ক্রমে (তালিকার ফর্মে দেখাতে) */
    public function codes(StorefrontProduct $listing): array
    {
        $ids = array_map('intval', (array) ($listing->related ?? []));
        if ($ids === []) {
            return [];
        }
        $codes = Product::query()->whereIn('id', $ids)->pluck('code', 'id')->all();

        return array_values(array_filter(array_map(fn (int $id) => $codes[$id] ?? null, $ids)));
    }
}
