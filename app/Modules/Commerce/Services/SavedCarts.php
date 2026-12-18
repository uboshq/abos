<?php

declare(strict_types=1);

namespace App\Modules\Commerce\Services;

use App\Core\Support\CompanyContext;
use App\Modules\Commerce\Models\SavedCart;
use App\Modules\Commerce\Models\Storefront;
use App\Modules\Commerce\Models\StorefrontProduct;
use App\Modules\Customer\Models\Customer;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * ⭐ E5 (2 Jan 2028) — সংরক্ষিত কার্ট (Shopify B2B "saved carts" / Magento "requisition list")।
 *
 * - [[save()]]: দোকানের পাতার এখনকার পরিমাণ একটা নামে; একই নাম আবার দিলে সেটাই বদলায়। দোকানপিছু ক্রেতার ১০টা।
 * - [[prefill()]]: খোলার সময় কেবল এখনো এই দোকানে প্রকাশিত পণ্য; দাম তখনকার — কার্ট দাম রাখে না।
 * ⛔ কেবল লগইন করা ক্রেতা, নিজের কার্ট, এই দোকানের প্রকাশিত পণ্য। টাকা, মাল বা অর্ডার এখানে নড়ে না।
 */
final class SavedCarts
{
    public const MAX_CARTS = 10;

    public const MAX_LINES = 50;

    /** @return Collection<int, SavedCart> */
    public function forBuyer(Storefront $shop, Customer $buyer): Collection
    {
        return SavedCart::query()->where('storefront_id', $shop->id)->where('customer_id', $buyer->id)->orderBy('name')->get();
    }

    /** ⓘ নিজের, এই দোকানের কার্ট — অন্যেরটা 404 */
    public function mine(Storefront $shop, Customer $buyer, int $id): SavedCart
    {
        return SavedCart::query()->where('storefront_id', $shop->id)->where('customer_id', $buyer->id)->findOrFail($id);
    }

    /** @param  array<int|string, mixed>  $qty  product_id => পরিমাণ (দোকানের পাতার ফর্ম) */
    public function save(Storefront $shop, Customer $buyer, string $name, array $qty): SavedCart
    {
        $name = $this->name($name);
        $published = $this->published($shop);
        $lines = [];

        foreach ($qty as $productId => $n) {
            $n = trim((string) $n);

            if (preg_match('/^\d{1,6}(\.\d{1,4})?$/', $n) !== 1 || bccomp($n, '0', 4) <= 0 || ! isset($published[(int) $productId])) {
                continue;
            }

            $lines[] = ['product_id' => (int) $productId, 'qty' => $this->plain($n)];
        }

        if ($lines === [] || count($lines) > self::MAX_LINES) {
            throw ValidationException::withMessages(['cart_name' => __('commerce::saved.refuse.lines', ['n' => self::MAX_LINES])]);
        }

        return DB::transaction(function () use ($shop, $buyer, $name, $lines): SavedCart {
            $mine = SavedCart::query()->where('storefront_id', $shop->id)->where('customer_id', $buyer->id)->lockForUpdate()->get();
            $same = $mine->first(fn (SavedCart $c) => mb_strtolower($c->name) === mb_strtolower($name));

            if ($same !== null) {
                $same->forceFill(['lines' => $lines])->save();

                return $same;
            }

            if ($mine->count() >= self::MAX_CARTS) {
                throw ValidationException::withMessages(['cart_name' => __('commerce::saved.refuse.full', ['n' => self::MAX_CARTS])]);
            }

            return SavedCart::query()->create(['company_id' => CompanyContext::id(), 'storefront_id' => $shop->id, 'customer_id' => $buyer->id,
                'name' => $name, 'lines' => $lines]);
        });
    }

    public function rename(SavedCart $cart, string $name): void
    {
        $name = $this->name($name);
        $taken = SavedCart::query()->where('storefront_id', $cart->storefront_id)->where('customer_id', $cart->customer_id)
            ->whereKeyNot($cart->id)->get(['name'])->contains(fn (SavedCart $c) => mb_strtolower($c->name) === mb_strtolower($name));

        if ($taken) {
            throw ValidationException::withMessages(['name' => __('commerce::saved.refuse.taken')]);
        }

        $cart->forceFill(['name' => $name])->save();
    }

    /**
     * ⓘ দোকানের পাতার ঘরে বসানোর পরিমাণ; দোকান থেকে সরে যাওয়া পণ্য বাদ (কতটা বাদ গেল তাও)
     *
     * @return array{qty: array<int, string>, dropped: int}
     */
    public function prefill(Storefront $shop, SavedCart $cart): array
    {
        $published = $this->published($shop);
        $qty = [];
        $dropped = 0;

        foreach ($cart->lines as $line) {
            if (isset($published[(int) $line['product_id']])) {
                $qty[(int) $line['product_id']] = (string) $line['qty'];
            } else {
                $dropped++;
            }
        }

        return ['qty' => $qty, 'dropped' => $dropped];
    }

    /** @return array<int, true> */
    private function published(Storefront $shop): array
    {
        return StorefrontProduct::query()->where('storefront_id', $shop->id)->where('published', true)->pluck('product_id')
            ->mapWithKeys(fn ($id) => [(int) $id => true])->all();
    }

    private function name(string $name): string
    {
        $name = trim(preg_replace('/\s+/u', ' ', $name) ?? '');

        if ($name === '' || mb_strlen($name) > 60) {
            throw ValidationException::withMessages(['cart_name' => __('commerce::saved.refuse.name')]);
        }

        return $name;
    }

    /** ⓘ 2.5000 → 2.5, 3.0 → 3 — ঘরে যেমন লেখা হয় */
    private function plain(string $n): string
    {
        return str_contains($n, '.') ? rtrim(rtrim($n, '0'), '.') : ltrim($n, '0');
    }
}
