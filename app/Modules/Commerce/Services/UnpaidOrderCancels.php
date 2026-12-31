<?php

declare(strict_types=1);

namespace App\Modules\Commerce\Services;

use App\Core\Contracts\CustomerConsent;
use App\Core\Services\SmsOutboxService;
use App\Core\Support\PaymentRecheckSteps;
use App\Modules\Commerce\Models\OnlineOrder;
use App\Modules\Commerce\Models\OnlinePayment;
use App\Modules\Commerce\Models\OrderGiftCard;
use App\Modules\Commerce\Models\Storefront;
use App\Modules\Commerce\Support\OnlineOrderStatus;
use App\Modules\Commerce\Support\PaymentStatus;
use Illuminate\Database\Eloquent\Builder;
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
 * ⛔ বাদ: গেটওয়েতে খোলা চেষ্টা ([[STALE_MINUTES]]-এর ভেতরে শুরু), কিছু টাকা এসেছে (আংশিক), গিফট কার্ড বসানো,
 *    আটকানো অর্ডার ([[OrderHolds]]), সুইচ চালুর আগের অর্ডার। ⓘ সব বাদ কোয়েরিতেই — বাদ পড়া পুরনো অর্ডারে দফা আটকে থাকে না।
 * ⓘ ছেড়ে যাওয়া চেষ্টা (ক্রেতা গেটওয়ে খুলে চলে গেলেন) [[STALE_MINUTES]] পরে আর "খোলা" নয়; পরে সত্যি টাকা এলে
 *    [[OnlinePayments::complete()]] বাতিল অর্ডারে পুরোটা বাড়তি (ফেরতের দাগ) লেখে — চুপচাপ বসে না।
 * ⓘ ক্রেতাকে SMS কেবল স্পষ্ট সম্মতিতে (CustomerConsent = true), যাঁর সম্মতি তাঁর নিজের ফোনে — পাঠানোর ঠিকানার ফোনে নয়।
 */
final class UnpaidOrderCancels
{
    /** ⓘ এক দফায় এক দোকানে বড়জোর এতগুলো — বাকিগুলো পরের দফায় */
    public const BATCH = 200;

    public const MAX_HOURS = 168;

    /** ⓘ এর বেশি পুরনো "শুরু" চেষ্টা ছেড়ে যাওয়া ধরা হয় */
    public const STALE_MINUTES = 60;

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
            $ids = $this->dueQuery($shop)->orderBy('id')->limit(self::BATCH)->pluck('id');

            foreach ($ids as $id) {
                $this->cancelOne((int) $id, $shop) ? $cancelled++ : $skipped++;
            }
        }

        return [$cancelled, $skipped];
    }

    public function cancelOne(int $id, Storefront $shop): bool
    {
        $hours = min((int) $shop->unpaid_cancel_hours, self::MAX_HOURS);

        try {
            $order = DB::transaction(function () use ($id, $shop, $hours): ?OnlineOrder {
                $fresh = OnlineOrder::query()->lockForUpdate()->find($id);

                // ⛔ তালার ভেতরে সব আবার (টাকা, চেষ্টা, কার্ড, আটকানো) — তালিকা নেওয়ার পরে টাকা এসে থাকতে পারে
                if ($fresh === null || (int) $fresh->storefront_id !== (int) $shop->id || ! $this->dueQuery($shop)->whereKey($fresh->id)->exists()) {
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

    /**
     * ⭐ গ্যাপ ৪৩ — বাতিলের আগে একবার মনে করানো (Shopify/BigCommerce-এর payment reminder): ঘণ্টার অর্ধেক পেরোলে,
     *    এখনো বাতিলের সময় হয়নি এমন অর্ডারে, অর্ডারপ্রতি একবারই (`unpaid_reminded_at`); SMS কেবল সম্মতিতে, ক্রেতার নিজের ফোনে।
     * ⓘ সম্মতি না থাকলেও "মনে করানো হলো" লেখা হয় — পরের দফায় আবার খোঁজা হয় না।
     * ⓘ রিভিউ (abos-64) — সময় পেরোনো অর্ডারও (রাতে সময় পেরোলে সকালে আগে মনে করানো, তারপর অর্ধেক সময় পরে বাতিল — [[dueQuery()]]);
     *    টাকা দেওয়ার লিংক নেই এমন অর্ডার বাদ; দাগ আর পাঠানো আলাদা গোনা।
     *
     * @return array{0: int, 1: int} [দাগ দেওয়া, SMS পাঠানো]
     */
    public function remindDue(): array
    {
        $reminded = 0;
        $sent = 0;

        foreach (Storefront::query()->whereNotNull('unpaid_cancel_hours')->where('unpaid_cancel_hours', '>', 0)->get() as $shop) {
            foreach ($this->remindQuery($shop)->orderBy('id')->limit(self::BATCH)->pluck('id') as $id) {
                $order = DB::transaction(function () use ($id, $shop): ?OnlineOrder {
                    $fresh = OnlineOrder::query()->lockForUpdate()->find($id);

                    // ⛔ তালার ভেতরে আবার — এর মধ্যে টাকা এসে থাকতে পারে
                    if ($fresh === null || ! $this->remindQuery($shop)->whereKey($fresh->id)->exists()) {
                        return null;
                    }

                    $fresh->forceFill(['unpaid_reminded_at' => now()])->save();

                    return $fresh;
                });

                if ($order !== null) {
                    $reminded++;
                    $sent += $this->remindBuyer($order, $shop) ? 1 : 0;
                }
            }
        }

        return [$reminded, $sent];
    }

    private function remindQuery(Storefront $shop): Builder
    {
        $hours = min((int) $shop->unpaid_cancel_hours, self::MAX_HOURS);

        return $this->openUnpaid($shop)
            ->whereNull('unpaid_reminded_at')
            ->whereNotNull('pay_token')
            ->where('created_at', '<=', now()->subMinutes($hours * 30));
    }

    /** @return bool SMS সারিতে গেল কি না */
    private function remindBuyer(OnlineOrder $order, Storefront $shop): bool
    {
        $phone = (string) $order->customer?->phone;

        if ($order->customer_id === null || $phone === '' || $this->consent->allows((int) $order->customer_id, 'sms') !== true) {
            return false;
        }

        // ⓘ বাতিলের দেরিতে সময় পেরোলেও অন্তত অর্ধেক সময় বাকি থাকে ([[dueQuery()]])
        $hours = min((int) $shop->unpaid_cancel_hours, self::MAX_HOURS);
        $deadline = $order->created_at->copy()->addHours($hours)->max(now()->addMinutes($hours * 30));

        $this->sms->queue($phone, __('commerce::unpaid_cancel.reminder_sms', [
            'no' => (string) ($order->salesOrder?->document_no ?? '#'.$order->id),
            'hours' => (string) max(1, (int) ceil(now()->diffInMinutes($deadline, true) / 60)),
            'link' => route('commerce.pay.show', $order->pay_token),
        ]), 'commerce_unpaid_reminder', (int) $order->id);

        return true;
    }

    private function dueQuery(Storefront $shop): Builder
    {
        $hours = min((int) $shop->unpaid_cancel_hours, self::MAX_HOURS);

        // ⭐ রিভিউ (abos-64) — মনে করানো ছাড়া বাতিল নয়: মনে করানোর পরে অন্তত অর্ধেক সময় (রাতের অর্ডার সকালে আগে মনে করানো হয়)
        return $this->openUnpaid($shop)->where('created_at', '<=', now()->subHours($hours))
            ->whereNotNull('unpaid_reminded_at')->where('unpaid_reminded_at', '<=', now()->subMinutes($hours * 30));
    }

    /** ⓘ বাতিল আর মনে করানো দুজনেরই — খোলা, আগাম টাকার, টাকা নেই, আটকানো নয়, চালুর পরের, কোনো টাকা বা কার্ড বা খোলা চেষ্টা নেই */
    private function openUnpaid(Storefront $shop): Builder
    {
        return OnlineOrder::query()
            ->where('storefront_id', $shop->id)
            ->where('status', OnlineOrderStatus::PLACED->value)
            ->where('pay_mode', OnlineOrder::PREPAID)
            ->where('payment_state', 'unpaid')
            ->whereNull('held_at')
            // ⓘ সুইচ চালুর আগের অর্ডার নয় (চালু-মুহূর্ত না থাকলে — পুরনো সারি — কিছুই নয়)
            ->when($shop->unpaid_cancel_since !== null,
                fn (Builder $q) => $q->where('created_at', '>=', $shop->unpaid_cancel_since),
                fn (Builder $q) => $q->whereRaw('1 = 0'))
            // ⛔ টাকা এসেছে, ফেরত হয়েছে, বা গেটওয়েতে খোলা (সদ্য শুরু) চেষ্টা
            ->whereNotIn('id', OnlinePayment::query()->select('online_order_id')->where(fn (Builder $q) => $q
                ->whereIn('status', [PaymentStatus::PAID->value, PaymentStatus::REFUNDED->value])
                ->orWhere(fn (Builder $s) => $s->where('status', PaymentStatus::STARTED->value)->where('created_at', '>', now()->subMinutes(self::STALE_MINUTES)))
                // ⛔ গেটওয়ের উত্তর হারিয়েছে — টাকা হয়তো কেটেছে, আবার জিজ্ঞেস শেষ না হওয়া পর্যন্ত বাতিল নয়
                ->orWhere(fn (Builder $w) => $w->where('status', PaymentStatus::STARTED->value)->where('failed_reason', 'like', PaymentRecheckSteps::WAITING.'%'))))
            // ⛔ গিফট কার্ড বা স্টোর ক্রেডিট বসানো, ফেরত যায়নি
            ->whereNotIn('id', OrderGiftCard::query()->select('online_order_id')->whereNull('restore_move_id'));
    }

    private function tellBuyer(OnlineOrder $order): void
    {
        // ⓘ রিভিউ — সম্মতি যাঁর, তাঁর নিজের ফোনে (পাঠানোর ঠিকানার ফোন উপহারের প্রাপকের হতে পারে)
        $phone = (string) $order->customer?->phone;

        if ($order->customer_id === null || $phone === '' || $this->consent->allows((int) $order->customer_id, 'sms') !== true) {
            return;
        }

        $this->sms->queue($phone, __('commerce::unpaid_cancel.sms', [
            'no' => (string) ($order->salesOrder?->document_no ?? '#'.$order->id),
            'shop' => (string) ($order->storefront?->name_en ?? ''),
        ]), 'commerce_unpaid_cancel', (int) $order->id);
    }
}
