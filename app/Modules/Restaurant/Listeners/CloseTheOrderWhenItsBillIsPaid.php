<?php

declare(strict_types=1);

namespace App\Modules\Restaurant\Listeners;

use App\Modules\Restaurant\Models\RestOrder;
use App\Modules\Restaurant\Services\RestaurantOrders;
use App\Modules\Sales\Events\InvoiceConfirmed;
use App\Modules\Sales\Models\SalesInvoice;

/**
 * ⭐ কাউন্টারে বিল পাকা হলে তার অর্ডার বন্ধ, টেবিল "পরিষ্কার বাকি" ([[RestaurantOrders::markPaid()]]; ১৭ ডিসেম্বর ২০২৬)।
 */
final class CloseTheOrderWhenItsBillIsPaid
{
    public function __construct(private readonly RestaurantOrders $orders) {}

    public function handle(InvoiceConfirmed $event): void
    {
        $invoiceId = SalesInvoice::query()->where('public_id', $event->publicId)->value('id');
        if ($invoiceId === null) {
            return;
        }

        $order = RestOrder::acrossBranches()->where('sales_invoice_id', $invoiceId)->first();
        if ($order !== null) {
            $this->orders->markPaid($order);
        }
    }
}
