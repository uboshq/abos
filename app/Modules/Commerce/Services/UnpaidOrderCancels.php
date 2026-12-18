<?php

declare(strict_types=1);

namespace App\Modules\Commerce\Services;

use App\Core\Contracts\CustomerConsent;
use App\Core\Services\SmsOutboxService;
use App\Modules\Commerce\Models\OnlineOrder;
use App\Modules\Commerce\Models\OnlinePayment;
use App\Modules\Commerce\Models\OrderGiftCard;
use App\Modules\Commerce\Models\Storefront;
use App\Modules\Commerce\Support\OnlineOrderStatus;
use App\Modules\Commerce\Support\PaymentStatus;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * ⭐ গ্যাপ ৩০ — আগাম টাকার অর্ডারে দোকানের ঠিক করা ঘণ্টার মধ্যে টাকা না এলে নিজে বাতিল (ধরা মাল ছাড়ে)।
 * ⓘ দোকানপিছু সুইচ — [[Storefront::$unpaid_cancel_hours]] খালি = বন্ধ (ডিফল্ট)।
 * ⛔ বাতিল ইঞ্জিনের নিজের পথে ([[OnlineOrders::cancel()]]) — বিক্রয় আদেশ, ফ্ল্যাশ সেল আর webhook সেখানেই।
 * ⛔ অর্ডারের সারিতে তালা দিয়ে, তার ভেতরে টাকার অবস্থা আবার দেখা — যাতে IPN আর বাতিল একসাথে না পড়ে:
 *    IPN আগে টাকার চেষ্টায়, তারপর অর্ডারে তালা দেয় ([[OnlinePayments]]), আর অর্ডারে তালা পাওয়ার পরেই "পেয়েছি" লেখে।
 *    তাই এখানে অর্ডারের তালা ধরা থাকলে IPN হয় আগেই শেষ (তখন টাকা দেখা যায়) নয়তো অপেক্ষায় (তখন চেষ্টাটা এখনো "শুরু")।
 *    দুই ক্ষেত্রেই বাতিল হয় না — খোলা চেষ্টা থাকলে কখনো নয়।
 * ⛔ বাদ: গেটওয়েতে খোলা চেষ্টা, কিছু টাকা এসেছে (আংশিক), গিফট কার্ড বসানো, আটকানো অর্ডার ([[OrderHolds]])।
 * ⓘ ক্রেতাকে SMS কেবল স্পষ্ট সম্মতিতে (CustomerConsent = true)।
 */
final class UnpaidOrderCancels
{
    /** ⓘ এক দফায় এক দোকানে বড়জোর এতগুলো — বাকিগুলো পরের দফায় */
    public const BATCH = 200;

    public const MAX_HOURS = 168;

    public function __construct(
        private readonly OnlineOrders $orders,
        private readonly SmsOutboxService $sms,
        private readonly CustomerConsent $consent,
    ) {}

    /** @return array{0: int, 1: int} [বাতিল, বাদ] */
    public function runDue(): array
    {
        $cancelled = 0;
        $skipped = 0;

        $shops = Storefront::query()->whereNotNull('unpaid_cancel_hours')->where('unpaid_cancel_hours', '>', 0)->get();

        foreach ($shops as $shop) {
            $hours = min((int) $shop->unpaid_cancel_hours, self::MAX_HOURS);
            $ids = $this->dueQuery($shop->id, $hours)->orderBy('id')->limit(self::BATCH)->pluck('id');

            foreach ($ids as $id) {
                $this->cancelOne((int) $id, $hours) ? $cancelled++ : $skipped++;
            }
        }

        return [$cancelled, $skipped];
    }

    public function cancelOne(int $id, int $hours): bool
    {
        try {
            $order = DB::transaction(function () use ($id, $hours): ?OnlineOrder {
                $fresh = OnlineOrder::query()->lockForUpdate()->find($id);

                // ⛔ তালার ভেতরে সব আবার — তালিকা নেওয়ার পরে টাকা এসে থাকতে পারে
                if ($fresh === null || ! $this->dueQuery((int) $fresh->storefront_id, $hours)->whereKey($fresh->id)->exists()) {
                    return null;
                }

                if (OnlinePayment::query()->where('online_order_id', $fresh->id)
                    ->whereIn('status', [PaymentStatus::STARTED->value, PaymentStatus::PAID->value, PaymentStatus::REFUNDED->value])->exists()) {
                    return null;
                }

                if (OrderGiftCard::query()->where('online_order_id', $fresh->id)->whereNull('restore_move_id')->exists()) {
                    return null;
                }

                return $this->orders->cancel($fresh, __('commerce::unpaid_cancel.reason', ['hours' => $hours]));
            });
        } catch (ValidationException) {
            // ⓘ বিক্রয় আদেশ আর বাতিল হয় না (যেমন চালান হয়ে গেছে) — হাত দেওয়া হয় না, কর্মী দেখবেন
            return false;
        }

        if ($order === null) {
            return false;
        }

        $this->tellBuyer($order);

        return true;
    }

    private function dueQuery(int $shopId, int $hours): \Illuminate\Database\Eloquent\Builder
    {
        return OnlineOrder::query()
            ->where('storefront_id', $shopId)
            ->where('status', OnlineOrderStatus::PLACED->value)
            ->where('pay_mode', OnlineOrder::PREPAID)
            ->where('payment_state', 'unpaid')
            ->whereNull('held_at')
            ->where('created_at', '<=', now()->subHours($hours));
    }

    private function tellBuyer(OnlineOrder $order): void
    {
        $phone = (string) ($order->ship_phone ?: $order->customer?->phone);

        if ($order->customer_id === null || $phone === '' || $this->consent->allows((int) $order->customer_id, 'sms') !== true) {
            return;
        }

        $this->sms->queue($phone, __('commerce::unpaid_cancel.sms', [
            'no' => (string) ($order->salesOrder?->document_no ?? '#'.$order->id),
            'shop' => (string) ($order->storefront?->name_en ?? ''),
        ]), 'commerce_unpaid_cancel', (int) $order->id);
    }
}
