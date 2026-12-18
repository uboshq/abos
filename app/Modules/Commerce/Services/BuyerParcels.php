<?php

declare(strict_types=1);

namespace App\Modules\Commerce\Services;

use App\Modules\Commerce\Models\Shipment;
use App\Modules\Commerce\Support\ShipmentStatus;
use Illuminate\Support\Collection;

/**
 * ⭐ গ্যাপ ৩১ — ক্রেতার দিকে পার্সেলের খবর: কোন কুরিয়ার, পার্সেল নম্বর, এখন কোথায়, কখন বদলেছে।
 * ⓘ কেবল নিজের অর্ডারের (টাকা দেওয়ার পাতা TokenDoor-এর পেছনে; অ্যাকাউন্ট RequiresTheShopsBuyer-এর পেছনে)।
 * ⛔ COD-এর অঙ্ক, কুরিয়ারের মাশুল, হিসাবের ভাউচার — কর্মীর জিনিস, এখানে আসে না।
 * ⓘ বাতিল পার্সেল দেখায় না (আবার বুক হলে নতুনটা দেখায়); নিজের রাইডারের পার্সেলে নম্বর নেই — কেবল অবস্থা।
 */
final class BuyerParcels
{
    /**
     * @param  iterable<int>  $orderIds
     * @return array<int, Collection<int, Shipment>>  অর্ডারের id => পার্সেল (নতুন আগে)
     */
    public function forOrders(iterable $orderIds): array
    {
        $ids = collect($orderIds)->map(fn ($id) => (int) $id)->filter()->unique()->values();

        if ($ids->isEmpty()) {
            return [];
        }

        return Shipment::query()
            ->select(['id', 'online_order_id', 'courier', 'consignment_id', 'tracking_code', 'status', 'delivered_at', 'updated_at'])
            ->whereIn('online_order_id', $ids->all())
            ->where('status', '!=', ShipmentStatus::CANCELLED->value)
            ->latest('id')
            ->get()
            ->groupBy('online_order_id')
            ->all();
    }
}
