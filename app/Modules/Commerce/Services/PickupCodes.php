<?php

declare(strict_types=1);

namespace App\Modules\Commerce\Services;

use App\Core\Contracts\CustomerConsent;
use App\Core\Services\SmsOutboxService;
use App\Modules\Commerce\Models\OnlineOrder;
use App\Modules\Commerce\Models\Storefront;
use App\Modules\Commerce\Support\Fulfilment;
use App\Modules\Commerce\Support\OnlineOrderStatus;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * ⭐ গ্যাপ ৩২ — দোকান থেকে নেওয়ার কোড (BOPIS; Shopify POS-এর "pickup code"-এর মতো)।
 * ⓘ দোকানের সুইচ চালু থাকলে, দোকান থেকে নেওয়ার অর্ডার "তৈরি" হলেই ৬ অঙ্কের কোড ([[OnlineOrders::markReady()]])।
 *    ক্রেতা টাকা দেওয়ার পাতায় দেখেন (TokenDoor-এর পেছনে); SMS কেবল ক্রেতার নিজের ফোনে, স্পষ্ট সম্মতিতে।
 * ⛔ হাতে দেওয়ার সময় কোড মিলতেই হবে — যাচাই অর্ডারের সারির তালায়; [[MAX_MISSES]] বার ভুল হলে কোড বদলায় (আন্দাজে মেলানো যায় না)।
 * ⓘ কোড এনক্রিপ্ট করা, $hidden, অডিটে নয় — কর্মীর পর্দায় দেখায় না, ক্রেতার মুখ থেকেই আসে।
 */
final class PickupCodes
{
    public const MAX_MISSES = 5;

    /** ⭐ রিভিউ — দিনে বড়জোর এতবার নতুন কোড (আর এতগুলো SMS) */
    public const MAX_RENEWALS_PER_DAY = 3;

    public function __construct(
        private readonly SmsOutboxService $sms,
        private readonly CustomerConsent $consent,
    ) {}

    /** ⓘ এই অর্ডারের হাতে দেওয়ায় কোড লাগে কি না */
    public function needed(OnlineOrder $order): bool
    {
        return $order->fulfilment === Fulfilment::PICKUP && filled($order->pickup_code);
    }

    /** ⓘ তৈরির মুহূর্তে — দোকানের সুইচ চালু আর দোকান থেকে নেওয়া হলে নতুন কোড; নইলে null */
    public function issueFor(OnlineOrder $order): ?string
    {
        if ($order->fulfilment !== Fulfilment::PICKUP) {
            return null;
        }

        $required = (bool) Storefront::acrossBranches()->whereKey($order->storefront_id)->value('pickup_code_required');

        return $required ? $this->fresh() : null;
    }

    /** ⓘ ক্রেতাকে SMS — কেবল নিজের ফোনে, সম্মতি true হলে */
    public function tell(OnlineOrder $order): void
    {
        $code = (string) $order->pickup_code;
        $phone = (string) $order->customer?->phone;

        if ($code === '' || $order->customer_id === null || $phone === '' || $this->consent->allows((int) $order->customer_id, 'sms') !== true) {
            return;
        }

        $this->sms->queue($phone, __('commerce::pickup_code.sms', [
            'code' => $code,
            'no' => (string) ($order->salesOrder?->document_no ?? '#'.$order->id),
        ]), 'commerce_pickup_code', (int) $order->id);
    }

    /**
     * ⛔ হাতে দেওয়ার সময় — কোড মেলাও, অর্ডারের সারির তালা ধরা অবস্থায় (ডাকেন [[OnlineOrders::handOver()]], একই লেনদেনে ধাপ বদলের আগে)।
     * ⓘ ফল: ok · wrong (গোনা বাড়ল) · renewed ([[MAX_MISSES]]-এ নতুন কোড) · locked (আজ [[MAX_RENEWALS_PER_DAY]] বার নতুন হয়ে গেছে — আজ আর নয়)।
     * ⓘ ভুলের গোনা লেখা থাকে — ডাকার লেনদেন ফল দেখে ফেরে, ছুড়ে ফেলে না; ক্রেতাকে SMS লেনদেনের পরে ([[tell()]])।
     */
    public function verifyLocked(OnlineOrder $fresh, ?string $given): string
    {
        if (! $this->needed($fresh) || $fresh->status !== OnlineOrderStatus::READY) {
            return 'ok';
        }

        $today = now()->toDateString();
        $renewalsToday = $fresh->pickup_code_renewed_on?->toDateString() === $today ? (int) $fresh->pickup_code_renewals : 0;

        // ⛔ আজকের নতুন-কোডের সীমা শেষ আর ভুলও সীমায় — আজ আর মেলানো নয় (আন্দাজ আর SMS দুটোই থামে)
        if ($renewalsToday >= self::MAX_RENEWALS_PER_DAY && (int) $fresh->pickup_code_misses >= self::MAX_MISSES) {
            return 'locked';
        }

        $given = preg_replace('/\D+/', '', (string) $given);

        if ($given !== '' && hash_equals((string) $fresh->pickup_code, $given)) {
            $fresh->forceFill(['pickup_code_misses' => 0])->save();

            return 'ok';
        }

        $misses = (int) $fresh->pickup_code_misses + 1;

        if ($misses < self::MAX_MISSES) {
            $fresh->forceFill(['pickup_code_misses' => $misses])->save();

            return 'wrong';
        }

        if ($renewalsToday >= self::MAX_RENEWALS_PER_DAY) {
            $fresh->forceFill(['pickup_code_misses' => $misses])->save();

            return 'locked';
        }

        $fresh->forceFill(['pickup_code' => $this->fresh(), 'pickup_code_misses' => 0,
            'pickup_code_renewals' => $renewalsToday + 1, 'pickup_code_renewed_on' => $today])->save();

        return 'renewed';
    }

    private function fresh(): string
    {
        return str_pad((string) random_int(0, 999999), 6, '0', STR_PAD_LEFT);
    }
}
