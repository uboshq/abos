<?php

declare(strict_types=1);

namespace App\Modules\Beauty\Listeners;

use App\Modules\Beauty\Customers\GuestReferrals;
use App\Modules\Sales\Events\InvoiceConfirmed;
use App\Modules\Sales\Models\SalesInvoice;

/**
 * ⭐ বিল নিশ্চিত → রেফার হয়ে আসা অতিথির প্রথম বিল হলে যিনি নিয়ে এলেন তাঁকে স্টোর-ক্রেডিট ([[GuestReferrals::reward()]];
 *   পরিকল্পনার সারি ৪৫)। ⓘ চালু রেফারেল-অফার (Promotion) না থাকলে কিছুই নয়। ⛔ ব্যর্থ হলে বিল আটকায় না — report।
 */
final class GiveTheReferrerTheirCreditOnTheFirstBill
{
    public function handle(InvoiceConfirmed $event): void
    {
        $id = SalesInvoice::query()->withoutGlobalScopes()->where('public_id', $event->publicId)->value('id');
        if ($id === null) {
            return;
        }
        try {
            app(GuestReferrals::class)->reward((int) $id);
        } catch (\Throwable $e) {
            report($e);
        }
    }
}
