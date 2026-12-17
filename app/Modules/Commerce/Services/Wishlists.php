<?php

declare(strict_types=1);

namespace App\Modules\Commerce\Services;

use App\Core\Contracts\CustomerConsent;
use App\Core\Services\SmsOutboxService;
use App\Core\Support\CompanyContext;
use App\Modules\Commerce\Models\Storefront;
use App\Modules\Commerce\Models\StorefrontProduct;
use App\Modules\Commerce\Models\WishlistItem;
use App\Modules\Commerce\Support\ShelfState;
use App\Modules\Customer\Models\Customer;
use App\Modules\Inventory\Models\Product;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * ⭐ D5ঝ (26 Dec 2026) — পছন্দের তালিকা।
 *
 * - কেবল লগইন করা ক্রেতা ([[BuyerLogins]]), কেবল এই দোকানে প্রকাশিত পণ্য; একই পণ্য একবার (ইউনিক)।
 * - মজুদ ফেরার খবর: সকালের কাজ ([[runBackInStock()]]) তাক দেখে ([[ShopShelf]] — এক ইঞ্জিন)। আগের দেখায় ছিল না, এখন আছে → একবার SMS
 *   (কোম্পানির SMS সারি), CRM-এর সম্মতি "না" হলে নয়। ⓘ একটা ক্রেতাকে এক দিনে একটাই SMS, যত পণ্যই ফিরুক।
 */
final class Wishlists
{
    public const MAX_ITEMS = 100;

    public function __construct(
        private readonly ShopShelf $shelf,
        private readonly SmsOutboxService $sms,
        private readonly CustomerConsent $consent,
    ) {}

    /** ⓘ থাকলে সরায়, না থাকলে রাখে; ফেরত: এখন তালিকায় আছে কি না */
    public function toggle(Storefront $shop, Customer $buyer, int $productId): bool
    {
        $published = StorefrontProduct::query()->where('storefront_id', $shop->id)->where('product_id', $productId)->where('published', true)->exists();

        return DB::transaction(function () use ($shop, $buyer, $productId, $published): bool {
            $row = WishlistItem::query()->where('storefront_id', $shop->id)->where('customer_id', $buyer->id)->where('product_id', $productId)
                ->lockForUpdate()->first();

            if ($row !== null) {
                $row->delete();

                return false;
            }

            if (! $published) {
                throw ValidationException::withMessages(['wish' => __('commerce::wishlist.refuse.not_here')]);
            }

            if (WishlistItem::query()->where('storefront_id', $shop->id)->where('customer_id', $buyer->id)->count() >= self::MAX_ITEMS) {
                throw ValidationException::withMessages(['wish' => __('commerce::wishlist.refuse.full', ['n' => self::MAX_ITEMS])]);
            }

            WishlistItem::query()->create(['company_id' => CompanyContext::id(), 'storefront_id' => $shop->id, 'customer_id' => $buyer->id,
                'product_id' => $productId]);

            return true;
        });
    }

    /** @return list<int> */
    public function idsFor(Storefront $shop, ?Customer $buyer): array
    {
        if ($buyer === null) {
            return [];
        }

        return WishlistItem::query()->where('storefront_id', $shop->id)->where('customer_id', $buyer->id)->pluck('product_id')->map(fn ($id) => (int) $id)->all();
    }

    /** ⓘ এই কোম্পানির সব দোকান; ফেরত: পাঠানো SMS */
    public function runBackInStock(): int
    {
        $sent = 0;

        foreach (Storefront::query()->get() as $shop) {
            $rows = WishlistItem::query()->where('storefront_id', $shop->id)->where('notify', true)->get();

            if ($rows->isEmpty()) {
                continue;
            }

            $products = Product::query()->whereIn('id', $rows->pluck('product_id')->unique())->get();
            $shelf = $this->shelf->linesFor($shop, $products->all());
            $back = [];

            foreach ($rows as $row) {
                $line = $shelf[$row->product_id] ?? null;
                $buyable = $line !== null && $line->price !== null && in_array($line->state, [ShelfState::ON_SALE, ShelfState::LOW], true);

                if (! $buyable) {
                    if (! $row->was_out) {
                        $row->forceFill(['was_out' => true])->save();
                    }

                    continue;
                }

                if ($row->was_out) {
                    // ⓘ আগে বসানো — দুবার চললেও একবারই
                    $won = WishlistItem::query()->whereKey($row->id)->where('was_out', true)->update(['was_out' => false, 'notified_at' => now()]);

                    if ($won === 1) {
                        $back[$row->customer_id][] = (string) ($products->firstWhere('id', $row->product_id)?->name_en ?? '');
                    }
                }
            }

            foreach ($back as $customerId => $names) {
                $customer = Customer::query()->find($customerId);

                if ($customer === null || ! (bool) $customer->is_active || blank($customer->phone) || $this->consent->allows((int) $customerId, 'sms') === false) {
                    continue;
                }

                $this->sms->queue((string) $customer->phone, __('commerce::wishlist.sms', [
                    'shop' => $shop->name(), 'items' => mb_substr(implode(', ', array_filter($names)), 0, 80),
                    'link' => route('commerce.storefront.show', $shop->public_id),
                ]), 'commerce_wishlist', (int) $customerId);
                $sent++;
            }
        }

        return $sent;
    }
}
