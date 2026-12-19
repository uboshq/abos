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

    /**
     * Zero lines paid before: a service taken from a package or wallet (the booking line's pick), a product taken from a
     * package (the bill line's own pick), and a member's free session - booked (the benefit row names the booking line) or
     * walked in (the benefit row names the ticket; matched to that many zero lines of the service's product).
     */
    public function paidBefore(int $salesInvoiceId): array
    {
        $company = CompanyContext::id();
        $rows = DB::table('bw_bill_lines')->where('company_id', $company)->where('sales_invoice_id', $salesInvoiceId)
            ->get(['sales_invoice_line_id', 'appointment_line_id', 'prepaid_pick', 'product_id']);
        if ($rows->isEmpty()) {
            return [];
        }
        $picked = DB::table('bw_appointment_lines')->where('company_id', $company)->where('sales_invoice_id', $salesInvoiceId)
            ->whereNotNull('prepaid_pick')->pluck('id')->map(fn ($id): int => (int) $id)->all();
        $uses = DB::table('bw_membership_benefit_uses')->where('company_id', $company)->where('sales_invoice_id', $salesInvoiceId)
            ->where('kind', \App\Modules\Beauty\Models\MembershipBenefitUse::FREE)->get(['appointment_line_id', 'service_id']);
        $freeLines = $uses->whereNotNull('appointment_line_id')->pluck('appointment_line_id')->map(fn ($id): int => (int) $id)->all();
        $ids = [];
        foreach ($rows as $r) {
            $line = $r->appointment_line_id === null ? null : (int) $r->appointment_line_id;
            if ($r->prepaid_pick !== null || ($line !== null && (in_array($line, $picked, true) || in_array($line, $freeLines, true)))) {
                $ids[] = (int) $r->sales_invoice_line_id;
            }
        }
        // a walk-in member's free session: as many zero lines of that service's product as the benefit rows say
        $walkIn = $uses->whereNull('appointment_line_id')->countBy('service_id');
        foreach ($walkIn as $serviceId => $times) {
            $product = DB::table('bw_services')->where('company_id', $company)->where('id', $serviceId)->value('product_id');
            $zero = DB::table('sal_invoice_lines')->where('sales_invoice_id', $salesInvoiceId)->where('product_id', $product)
                ->where('amount', 0)->whereNotIn('id', $ids)->orderBy('id')->limit((int) $times)->pluck('id');
            foreach ($zero as $id) {
                $ids[] = (int) $id;
            }
        }

        return array_values(array_unique($ids));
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
