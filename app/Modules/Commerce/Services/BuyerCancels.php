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

    private function why(OnlineOrder $order, ?Storefront $shop): ?string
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

        $money = $order->payment_state !== 'unpaid'
            || OnlinePayment::query()->where('online_order_id', $order->id)
                ->whereIn('status', [PaymentStatus::PAID->value, PaymentStatus::REFUNDED->value, PaymentStatus::STARTED->value])->exists()
            || OrderGiftCard::query()->where('online_order_id', $order->id)->whereNull('restore_move_id')->exists();

        return $money ? 'money' : null;
    }
}
