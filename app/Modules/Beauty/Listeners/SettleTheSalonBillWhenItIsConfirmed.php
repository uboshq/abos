<?php

declare(strict_types=1);

namespace App\Modules\Beauty\Listeners;

use App\Modules\Beauty\Services\BeautyCheckout;
use App\Modules\Sales\Events\InvoiceConfirmed;
use App\Modules\Sales\Models\SalesInvoice;

/**
 * ⭐ বিল নিশ্চিত → প্যাকেজ/ওয়ালেট কাটা আর টিপের আদায়ের ভাউচার ([[BeautyCheckout::settle()]]) — ধরে রাখা বিলে নয়
 *   (Tab3-এর review, ১৯ ডিসেম্বর ২০২৬)। ⛔ sync; কে-করলেন বাঁধার পরে, কমিশনের আগে (কমিশন বসা টিপ পড়ে)।
 */
final class SettleTheSalonBillWhenItIsConfirmed
{
    public function handle(InvoiceConfirmed $event): void
    {
        $id = SalesInvoice::query()->withoutGlobalScopes()->where('public_id', $event->publicId)->value('id');
        if ($id === null) {
            return;
        }
        try {
            app(BeautyCheckout::class)->settle((int) $id);
        } catch (\Throwable $e) {
            report($e);
        }
    }
}
