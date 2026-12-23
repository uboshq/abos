<?php

declare(strict_types=1);

namespace App\Modules\Commerce\Services;

use App\Core\Contracts\CustomerConsent;
use App\Core\Services\SmsOutboxService;
use App\Modules\Commerce\Models\OnlineOrder;
use App\Modules\Commerce\Models\ReviewAsk;
use App\Modules\Commerce\Models\Storefront;
use App\Modules\Commerce\Support\OnlineOrderStatus;
use App\Modules\Commerce\Support\StorefrontStatus;
use App\Modules\Customer\Models\Customer;
use Illuminate\Database\QueryException;

/**
 * ⭐ গ্যাপ ১৭ — হাতে পাওয়ার AFTER_DAYS দিন পরে ক্রেতাকে একবার SMS: "কেমন লাগল? রিভিউ দিন" (নিজের অ্যাকাউন্টের লিংক)।
 *
 * ⛔ এক অর্ডারে একবারই — সারি আগে বসে (unique), তারপর SMS; দুবার চললেও একবার।
 * ⛔ ক্রেতার SMS সম্মতি "না" হলে, গ্রাহক বন্ধ বা ফোন নেই, বা রিভিউ দেওয়ার মতো কিছু বাকি নেই ([[Reviews::reviewable()]]) — পাঠানো নয়।
 * ⓘ খুব পুরনো অর্ডার (MAX_DAYS-এর বেশি) ধরা হয় না — নতুন চালু হলে পুরনো সব ক্রেতাকে একসাথে SMS যায় না; কেবল চালু দোকান।
 */
final class ReviewAsks
{
    public const AFTER_DAYS = 3;

    public const MAX_DAYS = 14;

    /** ⓘ এক চলায় সর্বোচ্চ কয়টা অর্ডার */
    public const BATCH = 200;

    public function __construct(
        private readonly Reviews $reviews,
        private readonly CustomerConsent $consent,
        private readonly SmsOutboxService $sms,
    ) {}

    public function runDue(): int
    {
        $sent = 0;
        $orders = OnlineOrder::query()
            ->where('status', OnlineOrderStatus::HANDED_OVER->value)
            ->whereBetween('handed_over_at', [now()->subDays(self::MAX_DAYS), now()->subDays(self::AFTER_DAYS)])
            ->whereNotIn('id', ReviewAsk::query()->select('online_order_id'))
            ->whereHas('storefront', fn ($q) => $q->where('status', StorefrontStatus::LIVE->value))
            ->orderBy('id')->limit(self::BATCH)->get();

        foreach ($orders as $order) {
            $customer = Customer::query()->find($order->customer_id);
            $shop = Storefront::acrossBranches()->find($order->storefront_id);
            $can = $customer !== null && $shop !== null && (bool) $customer->is_active && filled($customer->phone)
                && $this->consent->allows((int) $customer->id, 'sms') !== false
                && $this->reviews->reviewable($shop, $customer) !== [];

            try {
                ReviewAsk::query()->create(['online_order_id' => $order->id, 'customer_id' => (int) $order->customer_id,
                    'outcome' => $can ? ReviewAsk::SENT : ReviewAsk::SKIPPED]);
            } catch (QueryException) {
                // ⓘ অন্য চলা আগেই বসিয়েছে — একবারই
                continue;
            }

            if ($can) {
                $this->sms->queue((string) $customer->phone, __('commerce::review.ask_sms', [
                    'shop' => $shop->name(), 'link' => route('commerce.account.show', $shop->public_id),
                ]), 'commerce_review_ask', (int) $order->id);
                $sent++;
            }
        }

        return $sent;
    }
}
