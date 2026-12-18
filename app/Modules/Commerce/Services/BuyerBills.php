<?php

declare(strict_types=1);

namespace App\Modules\Commerce\Services;

use App\Core\Support\DocumentStatus;
use App\Modules\Commerce\Models\OnlineOrder;
use App\Modules\Commerce\Models\Storefront;
use App\Modules\Commerce\Support\OnlineOrderStatus;
use App\Modules\Customer\Models\Customer;
use App\Modules\Sales\Models\SalesInvoice;
use Illuminate\Support\Collection;

/**
 * ⭐ গ্যাপ ২৪ — ক্রেতা নিজের বিল নিজে নামান (PDF), নিজের অ্যাকাউন্ট থেকে।
 *
 * ⛔ কোন ক্রেতার বিল, তা ঠিক হয় লগইন করা সেশন থেকে ([[BuyerLogins::current()]]) — ঠিকানার বিলের id-কে বিশ্বাস নয়:
 *    বিলটা এই গ্রাহকের নিজের, বসানো (খসড়া নয়), আর এই দোকানে তাঁর নিজের কোনো অনলাইন অর্ডারের বিক্রয় আদেশের চালান থেকে — তিনটাই মিলতে হবে।
 * ⓘ কাগজ বিক্রয়ের নিজের বিলের ছাপা (একই নকশা, একই সুইচ) — এখানে নতুন বিল তৈরি হয় না।
 */
final class BuyerBills
{
    /**
     * অর্ডার ধরে বিলগুলো — কেবল তৈরি বা হাতে দেওয়া অর্ডারের (এর আগে চালান বা বিল হয় না)।
     *
     * @param  iterable<OnlineOrder>  $orders
     * @return array<int, Collection<int, SalesInvoice>>
     */
    public function forOrders(iterable $orders, Customer $customer): array
    {
        $out = [];

        foreach ($orders as $order) {
            if ($order->sales_order_id === null || ! in_array($order->status, [OnlineOrderStatus::READY, OnlineOrderStatus::HANDED_OVER], true)) {
                continue;
            }

            $bills = $this->ofSalesOrder((int) $order->sales_order_id, (int) $customer->id);

            if ($bills->isNotEmpty()) {
                $out[(int) $order->id] = $bills;
            }
        }

        return $out;
    }

    /** ⛔ নিজের বিল ছাড়া null — তখন পাতা 404 (অন্যের বিল আছে কি না বোঝা যায় না) */
    public function find(Storefront $shop, Customer $customer, string $publicId): ?SalesInvoice
    {
        $invoice = SalesInvoice::query()->where('public_id', $publicId)->where('customer_id', $customer->id)
            ->whereIn('status', DocumentStatus::POSTED)->first();

        if ($invoice === null) {
            return null;
        }

        $mine = OnlineOrder::query()->where('storefront_id', $shop->id)->where('customer_id', $customer->id)
            ->whereNotNull('sales_order_id')->pluck('sales_order_id')->map(fn ($id) => (int) $id)->all();

        $fromMyOrder = $mine !== [] && SalesInvoice::query()->whereKey($invoice->id)
            ->whereHas('lines.challanLine.challan', fn ($q) => $q->whereIn('sales_order_id', $mine))->exists();

        return $fromMyOrder ? $invoice : null;
    }

    /** @return Collection<int, SalesInvoice> */
    private function ofSalesOrder(int $salesOrderId, int $customerId): Collection
    {
        return SalesInvoice::query()->where('customer_id', $customerId)->whereIn('status', DocumentStatus::POSTED)
            ->whereHas('lines.challanLine.challan', fn ($q) => $q->where('sales_order_id', $salesOrderId))
            ->orderBy('id')->get(['id', 'public_id', 'document_no']);
    }
}
