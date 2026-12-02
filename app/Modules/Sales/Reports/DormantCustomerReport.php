<?php

declare(strict_types=1);

namespace App\Modules\Sales\Reports;

use App\Core\Engines\Report\ReportColumn;
use App\Core\Engines\Report\ReportDefinition;
use App\Core\Engines\Report\ReportEngine;
use App\Core\Support\DocumentStatus;
use App\Modules\Sales\Metrics\SalesMetrics;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/**
 * অনেকদিন কেনেননি এমন গ্রাহক — বাকি রিপোর্টের তালিকা (মালিক, ২ ডিসেম্বর ২০২৬: "আন্তর্জাতিক মানের আর কি রিপোর্ট বাকি")।
 *
 * ⭐ পরিবেশকের রোজকার প্রশ্ন: কোন গ্রাহক কেনা থামিয়েছেন, আর আগে কত কিনতেন — হারানোর আগে ফোন করার তালিকা (CRM-এর
 * "dormant / lapsed customers")।
 *
 * প্রতিটা সক্রিয় গ্রাহক যাঁর অন্তত একটা খাতায় বসা বিল আছে, আর শেষ বিলের পর বাছা দিন (৩০ / ৬০ / ৯০ / ১৮০; না বাছলে ৩০)
 * পেরিয়েছে — "পর্যন্ত" তারিখ ধরে:
 *   শেষ বিল        সেই তারিখের আগে শেষ বিলের দিন আর নম্বর
 *   কত দিন        "পর্যন্ত" − শেষ বিলের দিন
 *   আগের ১৮০ দিন   শেষ বিলসহ তার আগের ১৮০ দিনের বিলের নিট ([[SalesMetrics::billNetSql()]]) — কত বড় গ্রাহক হারাচ্ছি
 *   মাসে গড়        আগের ১৮০ দিন ÷ ৬
 * ⓘ বড় থেকে ছোট (মাসে গড়), শাখার দেয়াল আর বিক্রয়কর্মীর নিজের গ্রাহকের দেয়াল ([[ReportEngine::dealerWall()]])।
 * ⛔ কেবল পড়া — খাতায় কিছু লেখে না।
 */
final class DormantCustomerReport
{
    public const KEY = 'sales.dormant_customers';

    /** বাছাই => দিন */
    public const DAYS = ['d30' => 30, 'd60' => 60, 'd90' => 90, 'd180' => 180];

    /** ⭐ টাকায় চাপলে গ্রাহকের পাতা ([[\Tests\Feature\Architecture\EveryReportFigureOpensItsSourceTest]]) */
    private const DRILL = ['source' => ['type' => 'source_type_literal', 'id' => 'customer_id']];

    public static function definition(): ReportDefinition
    {
        return new ReportDefinition(
            key: self::KEY,
            permission: 'sales.report',
            title: 'sales::menu.dormant_customers',
            filters: ['date_range', 'branch', 'idle_days'],
            asOfDate: true,
            choices: ['idle_days' => [
                'd30' => 'sales::dormant.d30', 'd60' => 'sales::dormant.d60', 'd90' => 'sales::dormant.d90', 'd180' => 'sales::dormant.d180',
            ]],
            rankBy: 'monthly_average',
            query: fn (array $f) => self::query($f),
            columns: [
                [
                    'key' => 'customer_name',
                    'label' => 'sales::field.customer',
                    'type' => ReportColumn::DOCUMENT,
                    'source_type' => 'source_type_literal',
                    'source_id' => 'customer_id',
                ],
                ['key' => 'phone', 'label' => 'sales::dormant.phone', 'type' => ReportColumn::TEXT],
                ['key' => 'point', 'label' => 'sales::dormant.place', 'type' => ReportColumn::TEXT, 'place' => ['customer', 'customer_id', 'branch']],
                ['key' => 'last_bill_date', 'label' => 'sales::dormant.last_bill_date', 'type' => ReportColumn::DATE, 'width' => '7rem'],
                ['key' => 'last_bill_no', 'label' => 'sales::dormant.last_bill_no', 'type' => ReportColumn::TEXT, 'width' => '9rem'],
                ['key' => 'days_idle', 'label' => 'sales::dormant.days_idle', 'type' => ReportColumn::QUANTITY, 'total' => false],
                ['key' => 'bought_before', 'label' => 'sales::dormant.bought_before', 'type' => ReportColumn::MONEY, 'drill' => self::DRILL],
                ['key' => 'monthly_average', 'label' => 'sales::dormant.monthly_average', 'type' => ReportColumn::MONEY, 'drill' => self::DRILL],
            ],
        );
    }

    /** কত দিন — বাছাই থেকে, না বাছলে ৩০ */
    public static function daysOf(array $f): int
    {
        return self::DAYS[$f['idle_days'] ?? ''] ?? self::DAYS['d30'];
    }

    /** @param  array<string, mixed>  $f */
    private static function query(array $f): Builder
    {
        $days = self::daysOf($f);
        $bills = fn () => DB::table('sal_invoices as i')
            ->where('i.company_id', $f['company_id'])
            ->tap(ReportEngine::branchWall($f, 'i.branch_id'))
            ->tap(ReportEngine::dealerWall($f, 'i.customer_id'))
            ->where('i.trx_date', '<=', $f['to'])
            ->whereNull('i.deleted_at')
            ->whereIn('i.status', DocumentStatus::POSTED);

        // ⓘ প্রতিটা গ্রাহকের শেষ বিলের দিন — বাছা দিনের বেশি আগে হলে তবেই
        $last = $bills()
            ->groupBy('i.customer_id')
            ->havingRaw('MAX(i.trx_date) <= DATE_SUB(?, INTERVAL '.$days.' DAY)', [$f['to']])
            ->selectRaw('i.customer_id, MAX(i.trx_date) as last_date');

        // ⓘ শেষ বিলসহ তার আগের ১৮০ দিনের বিল
        $before = $bills()
            ->joinSub($last, 'l', 'l.customer_id', '=', 'i.customer_id')
            ->whereRaw('i.trx_date > DATE_SUB(l.last_date, INTERVAL 180 DAY)')
            ->groupBy('i.customer_id')
            ->selectRaw('i.customer_id, SUM('.SalesMetrics::billNetSql('i').') as bought')
            ->selectRaw("MAX(CASE WHEN i.trx_date = l.last_date THEN i.document_no END) as last_bill_no");

        $name = app()->getLocale() === 'bn' ? "COALESCE(NULLIF(cu.name_bn, ''), cu.name_en)" : 'cu.name_en';
        $point = app()->getLocale() === 'bn' ? "COALESCE(NULLIF(lo.name_bn, ''), lo.name_en)" : 'lo.name_en';

        return DB::query()
            ->fromSub($last, 'l')
            ->join('customers as cu', 'cu.id', '=', 'l.customer_id')
            ->leftJoin('mdm_locations as lo', 'lo.id', '=', 'cu.location_id')
            ->leftJoinSub($before, 'b', 'b.customer_id', '=', 'l.customer_id')
            ->where('cu.is_active', true)
            ->whereNull('cu.deleted_at')
            ->select('l.customer_id')
            ->selectRaw("'customer' as source_type_literal")
            ->selectRaw("{$name} as customer_name")
            ->selectRaw('cu.phone as phone')
            ->selectRaw("{$point} as point")
            ->selectRaw('l.last_date as last_bill_date')
            ->selectRaw('b.last_bill_no')
            ->selectRaw('DATEDIFF(?, l.last_date) as days_idle', [$f['to']])
            ->selectRaw('COALESCE(b.bought, 0) as bought_before')
            ->selectRaw('ROUND(COALESCE(b.bought, 0) / 6, 4) as monthly_average')
            ->orderByDesc('monthly_average')
            ->orderBy('l.last_date');
    }
}
