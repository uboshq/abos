<?php

declare(strict_types=1);

namespace App\Modules\Commerce\Services;

use App\Modules\Commerce\Models\OnlineOrder;
use App\Modules\Commerce\Models\OnlinePayment;
use App\Modules\Commerce\Models\OrderGiftCard;
use App\Modules\Commerce\Models\Storefront;
use App\Modules\Commerce\Support\OnlineOrderStatus;
use App\Modules\Commerce\Support\PaymentStatus;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * ⭐ গ্যাপ ৩৩ — ক্রেতা নিজে অর্ডার বাতিল করেন (অ্যাকাউন্ট বা টাকা দেওয়ার লিংক থেকে)।
 * ⓘ দোকানপিছু সুইচ — [[Storefront::$buyer_cancel_minutes]] খালি = বন্ধ (ডিফল্ট); অর্ডারের পরে এত মিনিট পর্যন্ত।
 * ⛔ কেবল "নেওয়া হয়েছে" অর্ডার, আটকানো নয়, আর কোনো টাকা আসেনি বা আসার পথে নেই:
 *    টাকা এসেছে/ফেরত হয়েছে বা গেটওয়েতে কোনো "শুরু" চেষ্টা (যত পুরনোই হোক — টাকা পরে আসতে পারে), গিফট কার্ড বসানো,
 *    অর্ডারের টাকার অবস্থা "বাকি" নয় — এগুলোতে কর্মী বাতিল করেন (ফেরতের নিজের পথে)।
 * ⛔ বাতিল ইঞ্জিনের নিজের পথে ([[OnlineOrders::cancel()]]) — অর্ডারের সারিতে তালা দিয়ে, তালার ভেতরে সব আবার দেখা
 *    (IPN আগে টাকার চেষ্টায়, তারপর অর্ডারে তালা দেয়; তাই তালা ধরা অবস্থায় টাকা আসা বা চেষ্টা দুটোই দেখা যায়)।
 */
final class BuyerCancels
{
    public const MAX_MINUTES = 1440;

    public function __construct(private readonly OnlineOrders $orders) {}

    /** ⓘ পাতায় বোতাম দেখানোর জন্য — আসল সিদ্ধান্ত [[cancel()]]-এর তালার ভেতরে */
    public function allowed(OnlineOrder $order, ?Storefront $shop = null): bool
    {
        return $this->why($order, $shop ?? $order->storefront) === null;
    }

    /**
     * ⓘ রিভিউ (abos-64) — বোতাম কেন নেই, ক্রেতাকে বলার জন্য: সুইচ চালু আর অর্ডার নতুন হলে কারণের চাবি (held|late|money), নইলে null।
     */
    public function reason(OnlineOrder $order): ?string
    {
        $why = $this->why($order, $order->storefront);

        return in_array($why, ['held', 'late', 'money'], true) ? $why : null;
    }

    /**
     * ⓘ রিভিউ (abos-64) — অ্যাকাউন্টের তালিকায় একবারে: টাকা আর গিফট কার্ডের খোঁজ whereIn-এ দুটো কোয়েরি (প্রতি অর্ডারে নয়)।
     *
     * @param  iterable<OnlineOrder>  $orders
     * @return array<int, int> যেগুলো ক্রেতা নিজে বাতিল করতে পারেন
     */
    public function allowedIds(iterable $orders, Storefront $shop): array
    {
        $orders = collect($orders);

        if ((int) ($shop->buyer_cancel_minutes ?? 0) <= 0 || $orders->isEmpty()) {
            return [];
        }

        $ids = $orders->pluck('id')->map(fn ($id) => (int) $id)->all();
        $money = array_flip(array_map('intval', [
            ...OnlinePayment::query()->whereIn('online_order_id', $ids)
                ->whereIn('status', [PaymentStatus::PAID->value, PaymentStatus::REFUNDED->value, PaymentStatus::STARTED->value])->pluck('online_order_id')->all(),
            ...OrderGiftCard::query()->whereIn('online_order_id', $ids)->whereNull('restore_move_id')->pluck('online_order_id')->all(),
        ]));

        return $orders->filter(fn (OnlineOrder $o) => $this->why($o, $shop, $money) === null)->pluck('id')->map(fn ($id) => (int) $id)->values()->all();
    }

    public function cancel(OnlineOrder $order, ?string $note = null): OnlineOrder
    {
        return DB::transaction(function () use ($order, $note): OnlineOrder {
            $fresh = OnlineOrder::query()->lockForUpdate()->findOrFail($order->id);
            $why = $this->why($fresh, $fresh->storefront);

            if ($why !== null) {
                throw ValidationException::withMessages(['cancel' => __('commerce::buyer_cancel.refuse.'.$why)]);
            }

            $note = trim((string) $note);
            $reason = __('commerce::buyer_cancel.reason').($note === '' ? '' : ' — '.mb_substr($note, 0, 200));

            return $this->orders->cancel($fresh, $reason);
        });
    }

    /** @param  array<int, int>|null  $moneyIds আগে থেকে টানা (তালিকায়); null = এখানে খোঁজা */
    private function why(OnlineOrder $order, ?Storefront $shop, ?array $moneyIds = null): ?string
    {
        $minutes = (int) ($shop?->buyer_cancel_minutes ?? 0);

        if ($shop === null || $minutes <= 0 || (int) $shop->id !== (int) $order->storefront_id) {
            return 'off';
        }

        if ($order->status !== OnlineOrderStatus::PLACED) {
            return 'not_placed';
        }

        if ($order->held_at !== null) {
            return 'held';
        }

        if ($order->created_at === null || $order->created_at->lt(now()->subMinutes(min($minutes, self::MAX_MINUTES)))) {
            return 'late';
        }

        if ($moneyIds !== null) {
            return $order->payment_state !== 'unpaid' || isset($moneyIds[(int) $order->id]) ? 'money' : null;
        }

        $money = $order->payment_state !== 'unpaid'
            || OnlinePayment::query()->where('online_order_id', $order->id)
                ->whereIn('status', [PaymentStatus::PAID->value, PaymentStatus::REFUNDED->value, PaymentStatus::STARTED->value])->exists()
            || OrderGiftCard::query()->where('online_order_id', $order->id)->whereNull('restore_move_id')->exists();

        return $money ? 'money' : null;
    }
}
