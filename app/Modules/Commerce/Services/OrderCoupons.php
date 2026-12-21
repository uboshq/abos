<?php

declare(strict_types=1);

namespace App\Modules\Commerce\Services;

use App\Core\Contracts\SalesOffers;
use App\Modules\Customer\Models\Customer;
use App\Modules\Sales\Models\SalesOrder;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * ⭐ গ্যাপ ৭০ — চেকআউটে কুপন: অফারের নিজের ইঞ্জিনে ([[SalesOffers::redeemCoupon()]] → CouponDesk), বিক্রয় আদেশের বিপরীতে।
 * ⛔ এক ইঞ্জিন: ছাড়ের হিসাব, অফার সই হয়ে চালু কি না, মোট/ক্রেতা-প্রতি সীমা, তালা — সবই অফারের ঘরে; এখানে কেবল কোন সারিতে।
 * ⛔ fail-closed: প্রচার বন্ধ, অফার চালু নয়, কোড নেই, টাকার ছাড় নয় — অর্ডারই বসে না (একই লেনদেন), কুপন চুপচাপ বাদ নয়।
 * ⓘ খাতায় ছাড় যায় বিল পোস্ট হলে, বিক্রয়ের নিজের পথে (আদেশের কুপন → বিলের ক্রেডিট নোট, [[CouponDesk::carryToBill()]])।
 * ⓘ ক্রেতা-প্রতি একবার = কুপনের max_uses_per_customer; অনলাইনে ক্রেতা = ফোন (শাখাপিছু আলাদা গ্রাহক)।
 */
final class OrderCoupons
{
    public const MAX_CODE = 40;

    public function __construct(private readonly SalesOffers $offers) {}

    /** @return string ছাড়ের টাকা (৪ দশমিক) */
    public function redeem(SalesOrder $order, string $code, int $customerId): string
    {
        $code = trim($code);

        if (! $this->offers->enabled()) {
            throw ValidationException::withMessages(['coupon' => __('commerce::coupon.off')]);
        }
        if ($this->offers->couponOffer($code) === null) {
            throw ValidationException::withMessages(['coupon' => __('commerce::coupon.unknown')]);
        }

        $customer = Customer::query()->find($customerId);
        $lines = $order->lines()->with('product')->get()->sort(fn ($a, $b) => bccomp((string) $b->amount, (string) $a->amount, 4))->values();
        $first = null;

        // ⓘ সবচেয়ে বড় সারি আগে; যে সারিতে অফারের শর্ত মেলে সেখানেই — একটায় খাটলে শেষ
        foreach ($lines as $line) {
            try {
                return DB::transaction(fn () => $this->offers->redeemCoupon($code, [
                    'customer_id' => $customerId,
                    'party_type_id' => $customer?->party_type_id !== null ? (int) $customer->party_type_id : null,
                    'location_id' => $customer?->location_id !== null ? (int) $customer->location_id : null,
                    'branch_id' => $order->branch_id !== null ? (int) $order->branch_id : null,
                    'warehouse_id' => $order->warehouse_id !== null ? (int) $order->warehouse_id : null,
                    'product_id' => (int) $line->product_id,
                    'category_id' => $line->product?->category_id !== null ? (int) $line->product->category_id : null,
                    'brand_id' => $line->product?->brand_id !== null ? (int) $line->product->brand_id : null,
                    'qty' => (string) $line->ordered_qty,
                    'value' => bcmul((string) $line->ordered_qty, (string) $line->rate, 4),
                    'birth_date' => $customer?->birth_date?->toDateString(),
                ], 'sales_order', (int) $order->id, (int) $line->id));
            } catch (ValidationException $e) {
                $first ??= $e;
            }
        }

        throw ValidationException::withMessages(['coupon' => (string) (collect($first?->errors() ?? [])->flatten()->first() ?? __('commerce::coupon.unknown'))]);
    }
}
