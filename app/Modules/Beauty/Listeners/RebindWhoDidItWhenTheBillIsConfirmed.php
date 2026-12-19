<?php

declare(strict_types=1);

namespace App\Modules\Beauty\Listeners;

use App\Modules\Beauty\Models\BillLine;
use App\Modules\Sales\Events\InvoiceConfirmed;
use App\Modules\Sales\Models\SalesInvoice;

/**
 * ⭐ বিল নিশ্চিত → "কে করলেন"-এর সারি বিলের এখনকার লাইনে আবার বাঁধা ([[BillLine::rebind()]]) — কাউন্টার রাখা বিল খুলে শেষ করলে লাইন
 *   নতুন করে লেখা হয়। ⛔ sync (ShouldQueue নয়), আর module.php-তে InvoiceConfirmed-এর তালিকায় সবার আগে — কমিশন তার পরে পড়ে।
 */
final class RebindWhoDidItWhenTheBillIsConfirmed
{
    public function handle(InvoiceConfirmed $event): void
    {
        $id = SalesInvoice::query()->where('public_id', $event->publicId)->value('id');
        if ($id !== null) {
            BillLine::rebind((int) $id);
        }
    }
}
