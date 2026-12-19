<?php

declare(strict_types=1);

namespace App\Modules\Commerce\Services;

use App\Modules\Commerce\Models\OnlineOrder;
use App\Providers\CompanyHooks;

/**
 * অনলাইন অর্ডারের খবর বাইরের সফটওয়্যারে — D2-২ (18 Dec 2026)।
 *
 * ⛔ এক ইঞ্জিন: নিজের webhook টেবিল বা পাঠানোর কাজ নেই — কোম্পানির "সংযোগ" পাতার [[CompanyWebhook]] আর
 *    [[CompanyHooks::fire()]] (সই, SSRF পাহারা, পাঁচবার চেষ্টা, দশ ব্যর্থতায় বন্ধ — সব ওখানে)।
 * ⓘ চিঠি যায় লেনদেন শেষ হলে (`afterCommit`) — অর্ডার ফিরে গেলে খবরও যায় না।
 */
final class Webhooks
{
    public function tell(OnlineOrder $order, string $event): void
    {
        CompanyHooks::fire((int) $order->company_id, 'online_'.$event, $this->payload($order));

        // ⭐ D6 Flow — একই খবরে কোম্পানির নিজের নিয়ম
        app(Flows::class)->fire($order, $event);
        // ⭐ গ্যাপ ৬৯ — ক্রেতাকে অর্ডারের SMS (দোকানে চালু থাকলে)
        app(OrderTexts::class)->on($order, $event);
    }

    /**
     * Gap 62: one shape for an online order, used by the webhook letter and by the read API
     * ([[\App\Modules\Commerce\Http\Controllers\Api\CommerceReadApiController]]), so both always say the same thing.
     *
     * @return array<string, mixed>
     */
    public function payload(OnlineOrder $order): array
    {
        $order->loadMissing('salesOrder', 'storefront', 'customer');

        return [
            'id' => $order->public_id,
            'shop' => $order->storefront?->code,
            'status' => $order->status->value,
            'fulfilment' => $order->fulfilment->value,
            'channel' => $order->channel,
            'payment_state' => $order->payment_state,
            'pay_mode' => $order->pay_mode,
            'sales_order' => $order->salesOrder?->document_no,
            'total' => $order->salesOrder === null ? null : (string) $order->salesOrder->total,
            'customer' => $order->customer?->code,
            'ship' => [
                'name' => $order->ship_name,
                'phone' => $order->ship_phone,
                'address' => $order->ship_address,
                'area' => $order->ship_area,
            ],
            'risk_score' => (int) $order->risk_score,
            'created_at' => $order->created_at?->toIso8601String(),
        ];
    }
}
