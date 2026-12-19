<?php

declare(strict_types=1);

namespace App\Modules\Beauty\Services;

use App\Core\Contracts\BillPricedElsewhere;
use App\Core\Services\PricedLines;
use App\Core\Support\CompanyContext;
use Illuminate\Support\Facades\DB;

/**
 * ⭐ বিউটির রাখা বিল — দাম বিউটির ইঞ্জিনের ([[BeautyCheckout]]: সদস্যের ছাড়, স্বাগত কুপন, স্তরের দাম, প্যাকেজ); কাউন্টার আবার কষে না।
 *
 * ⓘ চেনা যায় বিউটির চার বাঁধনের যেকোনোটায় (বুকিং, বুকিংয়ের লাইন, টোকেন, "কে করলেন") — [[\App\Modules\Beauty\Reports\BeautyReports]]-এর একই পথ।
 */
final class BeautyPricedBills implements BillPricedElsewhere
{
    private const MODULE = 'beauty';

    public function owner(int $salesInvoiceId): ?string
    {
        $company = CompanyContext::id();
        foreach (['bw_appointments', 'bw_appointment_lines', 'bw_queue_tickets', 'bw_bill_lines'] as $table) {
            if (DB::table($table)->where('company_id', $company)->where('sales_invoice_id', $salesInvoiceId)->exists()) {
                return self::MODULE;
            }
        }

        return null;
    }

    /** ⭐ বিউটির ইঞ্জিনে দাম-ঠিক-হওয়া সারি — [[vouching()]]-এর ভেতরে, জানানো সারির সাথে পণ্য আর দর হুবহু মিললে; প্রতিটা একবারই ([[PricedLines]]) */
    public function pricedLine(int $productId, string $rate): ?string
    {
        return PricedLines::take(self::MODULE, $productId, $rate);
    }

    /**
     * বিল রাখার ডাকটা চালানো, তার মধ্যে কেবল এই সারিগুলোর দাম বিউটির বলে জানানো ([[PricedLines::during()]])।
     *
     * @template T
     *
     * @param  list<array{product_id: int, rate: string, reason: string}>  $lines
     * @param  \Closure(): T  $park
     * @return T
     */
    public static function vouching(array $lines, \Closure $park): mixed
    {
        return PricedLines::during(self::MODULE, $lines, $park);
    }
}
