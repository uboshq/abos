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
    /** @var array<int, array{product_id: int, rate: string, reason: string}> */
    private static array $vouched = [];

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

    /**
     * ⭐ বিউটির ইঞ্জিনে দাম-ঠিক-হওয়া সারি — [[vouching()]]-এর ভেতরে, জানানো সারির সাথে পণ্য আর দর হুবহু মিললে; প্রতিটা একবারই।
     *
     * ⓘ ডেমোতে (19 Dec 2026) দাম-নিয়ম "নিচে নয়, 0%" থাকায় প্যাকেজ, ফ্রি সেশন আর সদস্য-ছাড়ের সব বিল কাউন্টারে ফেরত আসত।
     */
    public function pricedLine(int $productId, string $rate): ?string
    {
        foreach (self::$vouched as $i => $v) {
            if ($v['product_id'] === $productId && bccomp($v['rate'], bcadd($rate, '0', 4), 4) === 0) {
                unset(self::$vouched[$i]);

                return $v['reason'];
            }
        }

        return null;
    }

    /**
     * বিল রাখার ডাকটা চালানো, তার মধ্যে কেবল এই সারিগুলোর দাম বিউটির বলে জানানো; শেষে (ভুল হলেও) তালিকা খালি।
     *
     * @template T
     *
     * @param  list<array{product_id: int, rate: string, reason: string}>  $lines
     * @param  \Closure(): T  $park
     * @return T
     */
    public static function vouching(array $lines, \Closure $park): mixed
    {
        self::$vouched = array_map(fn (array $l): array => ['product_id' => (int) $l['product_id'], 'rate' => bcadd((string) $l['rate'], '0', 4), 'reason' => (string) $l['reason']], $lines);
        try {
            return $park();
        } finally {
            self::$vouched = [];
        }
    }
}
