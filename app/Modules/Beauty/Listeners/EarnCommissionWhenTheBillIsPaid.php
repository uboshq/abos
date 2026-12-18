<?php

declare(strict_types=1);

namespace App\Modules\Beauty\Listeners;

use App\Modules\Beauty\Commission\BeautyCommissionFeed;
use App\Modules\Sales\Events\InvoiceConfirmed;
use App\Modules\Sales\Models\SalesInvoice;

/** ⭐ বিল পাকা হলে কর্মীর কমিশন ([[BeautyCommissionFeed::invoice()]]); একই লাইন দুবার নয় (ইঞ্জিনের দেয়াল) */
final class EarnCommissionWhenTheBillIsPaid
{
    public function __construct(private readonly BeautyCommissionFeed $feed) {}

    public function handle(InvoiceConfirmed $event): void
    {
        $invoice = SalesInvoice::query()->where('public_id', $event->publicId)->first();
        if ($invoice !== null) {
            // ⓘ বিল/ফেরত আগেই খাতায় — কমিশনের ভুলে কাউন্টার থামে না, খবর লগে
            try {
                $this->feed->invoice($invoice);
            } catch (\Throwable $e) {
                report($e);
            }
        }
    }
}
