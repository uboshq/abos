<?php

declare(strict_types=1);

namespace App\Modules\Commerce\Services;

use App\Modules\Commerce\Models\OnlineOrder;
use App\Modules\Commerce\Models\Shipment;
use App\Modules\Commerce\Models\Storefront;
use App\Modules\Commerce\Support\Fulfilment;
use App\Modules\Commerce\Support\OnlineOrderStatus;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * ⭐ গ্যাপ ৪৬ — ক্রেতা নিজের অর্ডারের ঠিকানা আর ফোন ঠিক করেন, পাঠানোর আগে (অ্যাকাউন্ট বা টাকা দেওয়ার লিংক থেকে)।
 * ⓘ দোকানপিছু সুইচ [[Storefront::$buyer_address_edit]], ডিফল্ট বন্ধ।
 * ⛔ কেবল হোম ডেলিভারির "নেওয়া হয়েছে" অর্ডার, আটকানো নয়, কোনো পার্সেল বুক হয়নি; অর্ডারপিছু বড়জোর [[MAX_CHANGES]] বার।
 * ⛔ এলাকা বদলায় না — এলাকায় জোন, চার্জ, হাব আর পৌঁছানোর দিন বাঁধা; এলাকা ভুল হলে কর্মী বা বাতিল।
 * ⓘ প্রতিটা বদল অডিটে পুরোনো আর নতুন লেখাসহ ([[IsAudited]]) আর কর্মীর সময়রেখায় ([[OrderTimeline]])।
 */
final class BuyerAddressFix
{
    public const MAX_CHANGES = 3;

    /** ⓘ পাতায় ফর্ম দেখানোর জন্য — আসল সিদ্ধান্ত [[change()]]-এর তালার ভেতরে */
    public function allowed(OnlineOrder $order, ?Storefront $shop = null): bool
    {
        return $this->why($order, $shop ?? $order->storefront) === null;
    }

    /**
     * ⓘ অ্যাকাউন্টের তালিকায় একবারে — পার্সেলের খোঁজ একটা whereIn কোয়েরিতে
     *
     * @param  iterable<OnlineOrder>  $orders
     * @return array<int, int>
     */
    public function allowedIds(iterable $orders, Storefront $shop): array
    {
        $orders = collect($orders);

        if (! (bool) $shop->buyer_address_edit || $orders->isEmpty()) {
            return [];
        }

        $booked = array_flip(array_map('intval', Shipment::query()->whereIn('online_order_id', $orders->pluck('id'))->pluck('online_order_id')->all()));

        return $orders->filter(fn (OnlineOrder $o) => $this->why($o, $shop, $booked) === null)->pluck('id')->map(fn ($id) => (int) $id)->values()->all();
    }

    public function change(OnlineOrder $order, string $address, string $phone): OnlineOrder
    {
        return DB::transaction(function () use ($order, $address, $phone): OnlineOrder {
            $fresh = OnlineOrder::query()->lockForUpdate()->findOrFail($order->id);
            $why = $this->why($fresh, $fresh->storefront);

            if ($why !== null) {
                throw ValidationException::withMessages(['ship_address' => __('commerce::address_fix.refuse.'.$why)]);
            }

            $address = trim(strip_tags($address));
            $phone = substr((string) preg_replace('/\D+/', '', $phone), 0, 20);

            if ($address === (string) $fresh->ship_address && $phone === (string) $fresh->ship_phone) {
                return $fresh;
            }

            $fresh->forceFill([
                'ship_address' => mb_substr($address, 0, 500),
                'ship_phone' => $phone,
                'address_changes' => (int) $fresh->address_changes + 1,
                'address_changed_at' => now(),
            ])->save();

            return $fresh;
        });
    }

    /** @param  array<int, int>|null  $booked আগে থেকে টানা (তালিকায়); null = এখানে খোঁজা */
    private function why(OnlineOrder $order, ?Storefront $shop, ?array $booked = null): ?string
    {
        if ($shop === null || ! (bool) $shop->buyer_address_edit || (int) $shop->id !== (int) $order->storefront_id) {
            return 'off';
        }

        if ($order->fulfilment !== Fulfilment::DELIVERY) {
            return 'not_delivery';
        }

        if ($order->status !== OnlineOrderStatus::PLACED || $order->held_at !== null) {
            return 'moving';
        }

        if ((int) $order->address_changes >= self::MAX_CHANGES) {
            return 'too_many';
        }

        $shipped = $booked !== null ? isset($booked[(int) $order->id]) : Shipment::query()->where('online_order_id', $order->id)->exists();

        return $shipped ? 'moving' : null;
    }
}
