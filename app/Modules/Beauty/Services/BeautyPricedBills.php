<?php

declare(strict_types=1);

namespace App\Modules\Beauty\Services;

use App\Core\Contracts\BillPricedElsewhere;
use App\Core\Support\CompanyContext;
use Illuminate\Support\Facades\DB;

/**
 * ⭐ বিউটির রাখা বিল — দাম বিউটির ইঞ্জিনের ([[BeautyCheckout]]: সদস্যের ছাড়, স্বাগত কুপন, স্তরের দাম, প্যাকেজ); কাউন্টার আবার কষে না।
 *
 * ⓘ চেনা যায় বিউটির চার বাঁধনের যেকোনোটায় (বুকিং, বুকিংয়ের লাইন, টোকেন, "কে করলেন") — [[\App\Modules\Beauty\Reports\BeautyReports]]-এর একই পথ।
 */
final class BeautyPricedBills implements BillPricedElsewhere
{
    public function owner(int $salesInvoiceId): ?string
    {
        $company = CompanyContext::id();
        foreach (['bw_appointments', 'bw_appointment_lines', 'bw_queue_tickets', 'bw_bill_lines'] as $table) {
            if (DB::table($table)->where('company_id', $company)->where('sales_invoice_id', $salesInvoiceId)->exists()) {
                return 'beauty';
            }
        }

        return null;
    }
}
