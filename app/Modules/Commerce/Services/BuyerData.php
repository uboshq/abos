<?php

declare(strict_types=1);

namespace App\Modules\Commerce\Services;

use App\Modules\Commerce\Models\BuyerAddress;
use App\Modules\Commerce\Models\OnlineOrder;
use App\Modules\Commerce\Models\Question;
use App\Modules\Commerce\Models\Review;
use App\Modules\Commerce\Models\Storefront;
use App\Modules\Commerce\Models\Subscription;
use App\Modules\Commerce\Models\WishlistItem;
use App\Modules\Customer\Models\Customer;

/**
 * ⭐ গ্যাপ ৩৬ — ক্রেতা নিজের তথ্য নামান (Shopify "customer data request", BigCommerce GDPR export)।
 * ⓘ কেবল এই দোকানে এই ক্রেতার নিজের লেখা বা নিজের অর্ডারের তথ্য — যা তিনি নিজে দিয়েছেন বা তাঁকে দেখানো হয়।
 * ⛔ ভেতরের ঘর কখনো নয়: ঝুঁকির নম্বর, কর্মীর নোট/ট্যাগ, আটকানোর কারণ, লিংকের গোপন অংশ, নেওয়ার কোড, কর্মীর নাম, খাতা;
 *    কর্মীর হাতের অর্ডারের নোট আর কর্মীর লেখা বাতিলের কারণও নয় (রিভিউ)।
 * ⓘ সংখ্যায় সারি সীমিত ([[LIMIT]]) — এক অনুরোধে বড় দোকানের পুরো ইতিহাস নয়।
 */
final class BuyerData
{
    public const LIMIT = 500;

    /**
     * ⛔ রিভিউ (abos-64) — কর্মীর লেখা বাতিলের কারণ (যেমন "ফ্রড সন্দেহ") ক্রেতার ফাইলে নয়:
     *    ক্রেতা নিজে বাতিল করলে ([[BuyerCancels]]) তাঁর কথা, নইলে কেবল "দোকান বাতিল করেছে"।
     */
    private function cancelReason(string $stored): string
    {
        foreach (['bn', 'en'] as $locale) {
            if (str_starts_with($stored, (string) __('commerce::buyer_cancel.reason', [], $locale))) {
                return $stored;
            }
        }

        return (string) __('commerce::buyer_cancel.by_shop');
    }

    /** @return array<string, mixed> */
    public function export(Storefront $shop, Customer $customer): array
    {
        $orders = OnlineOrder::query()->with('salesOrder.lines.product')
            ->where('storefront_id', $shop->id)->where('customer_id', $customer->id)->latest('id')->limit(self::LIMIT)->get();

        return [
            'shop' => $shop->name(),
            'made_at' => now()->toIso8601String(),
            'you' => ['name' => $customer->name(), 'phone' => $customer->phone, 'email' => $customer->email],
            'addresses' => BuyerAddress::query()->where('customer_id', $customer->id)->orderBy('id')->limit(self::LIMIT)->get()
                ->map(fn (BuyerAddress $a) => $a->only(['label', 'name', 'phone', 'address', 'area', 'is_default']))->all(),
            'orders' => $orders->map(fn (OnlineOrder $o) => [
                'order' => $o->salesOrder?->document_no ?? '#'.$o->id,
                'placed_at' => $o->created_at?->toIso8601String(),
                'status' => $o->status->value,
                'payment' => $o->payment_state,
                'fulfilment' => $o->fulfilment instanceof \BackedEnum ? $o->fulfilment->value : (string) $o->fulfilment,
                'ship_to' => array_filter(['name' => $o->ship_name, 'phone' => $o->ship_phone, 'address' => $o->ship_address, 'area' => $o->ship_area]),
                'expected_on' => $o->expected_on?->toDateString(),
                'terms_accepted_at' => $o->terms_accepted_at?->toIso8601String(),
                'delivery_charge' => (string) $o->delivery_charge,
                // ⛔ রিভিউ (abos-64) — কর্মীর হাতের অর্ডারে নোট কর্মীর লেখা; কেবল ক্রেতার নিজের চেকআউটের নোট
                'note' => $o->channel === 'web' ? $o->note : null,
                'gift_message' => $o->gift_message,
                'cancel_reason' => $o->status->value === 'cancelled' ? $this->cancelReason((string) $o->cancel_reason) : null,
                'lines' => collect($o->salesOrder?->lines ?? [])->map(fn ($l) => [
                    'product' => $l->product?->name_en,
                    'qty' => (string) $l->ordered_qty,
                    'amount' => (string) $l->amount,
                ])->all(),
            ])->all(),
            'reviews' => Review::query()->with('product')->where('storefront_id', $shop->id)->where('customer_id', $customer->id)->latest('id')->limit(self::LIMIT)->get()
                ->map(fn (Review $r) => ['product' => $r->product?->name_en, 'rating' => $r->rating, 'text' => $r->body, 'status' => $r->status, 'shop_reply' => $r->reply])->all(),
            'questions' => Question::query()->with('product')->where('storefront_id', $shop->id)->where('customer_id', $customer->id)->latest('id')->limit(self::LIMIT)->get()
                ->map(fn (Question $q) => ['product' => $q->product?->name_en, 'question' => $q->body, 'status' => $q->status, 'answer' => $q->answer])->all(),
            'wishlist' => WishlistItem::query()->with('product')->where('storefront_id', $shop->id)->where('customer_id', $customer->id)->latest('id')->limit(self::LIMIT)->get()
                ->map(fn (WishlistItem $w) => ['product' => $w->product?->name_en, 'tell_when_back' => (bool) $w->notify])->all(),
            'subscriptions' => Subscription::query()->where('storefront_id', $shop->id)->where('customer_id', $customer->id)->latest('id')->limit(self::LIMIT)->get()
                ->map(fn (Subscription $s) => ['every_days' => $s->every_days, 'status' => $s->status, 'next_on' => $s->next_on?->toDateString()])->all(),
        ];
    }
}
