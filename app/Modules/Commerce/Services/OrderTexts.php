<?php

declare(strict_types=1);

namespace App\Modules\Commerce\Services;

use App\Core\Services\SmsOutboxService;
use App\Models\SmsOutbox;
use App\Modules\Commerce\Models\OnlineOrder;
use App\Modules\Commerce\Models\Shipment;
use App\Modules\Commerce\Support\Fulfilment;
use App\Modules\Sales\Models\SalesOrder;
use Illuminate\Support\Facades\DB;

/**
 * ⭐ গ্যাপ ৬৯ — ক্রেতাকে অর্ডারের SMS: নেওয়া হলো / পাঠানো হলো (কুরিয়ার আর ট্র্যাকিংসহ) / পৌঁছেছে।
 * ⓘ দোকানপিছু সুইচ [[Storefront::$order_sms]], ডিফল্ট বন্ধ। লেনদেনের খবর (বিপণন নয়) — আসল SMS আউটবক্সে, নকল নয়।
 * ⓘ ঘটনা আসে অর্ডার/পার্সেলের নিজের খবর থেকে ([[Webhooks::tell()]]); লেখা হয় লেনদেন শেষ হলে — অর্ডার ফিরলে SMS-ও নয়।
 * ⛔ এক অর্ডারে এক ধরনের SMS একবারই (আউটবক্সে source আর অর্ডারের id দেখে)।
 */
final class OrderTexts
{
    public const SOURCES = ['placed' => 'commerce_order_placed', 'shipped' => 'commerce_order_shipped', 'delivered' => 'commerce_order_delivered'];

    public function __construct(private readonly SmsOutboxService $sms) {}

    public function on(OnlineOrder $order, string $event): void
    {
        $kind = match (true) {
            $event === 'order.placed' => 'placed',
            $event === 'order.handed_over' && $order->fulfilment === Fulfilment::DELIVERY => 'shipped',
            $event === 'shipment.delivered' => 'delivered',
            default => null,
        };

        if ($kind === null || ! (bool) $order->storefront?->order_sms) {
            return;
        }

        DB::afterCommit(fn () => $this->send($order->fresh() ?? $order, $kind));
    }

    private function send(OnlineOrder $order, string $kind): void
    {
        $phone = substr((string) preg_replace('/\D+/', '', (string) ($order->ship_phone ?: $order->customer?->phone)), 0, 20);
        $shop = $order->storefront;

        if ($phone === '' || $shop === null
            || SmsOutbox::query()->where('source', self::SOURCES[$kind])->where('source_id', $order->id)->exists()) {
            return;
        }

        $parcel = $kind === 'placed' ? null : Shipment::query()->where('online_order_id', $order->id)->latest('id')->first();
        $locale = $shop->default_locale === 'bn' ? 'bn' : 'en';

        $body = __('commerce::order_texts.'.$kind, [
            'shop' => $shop->name(),
            'no' => (string) (SalesOrder::acrossBranches()->whereKey($order->sales_order_id)->value('document_no') ?? '#'.$order->id),
            'courier' => $parcel === null ? '' : __('commerce::shipment.courier.'.$parcel->courier, [], $locale),
            'tracking' => (string) ($parcel?->tracking_code ?: $parcel?->consignment_id ?: '-'),
            'link' => filled($order->pay_token) ? route('commerce.pay.show', $order->pay_token) : route('commerce.storefront.show', $shop->public_id),
        ], $locale);

        $this->sms->queue($phone, mb_substr((string) $body, 0, 320), self::SOURCES[$kind], (int) $order->id);
    }
}
