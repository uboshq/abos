<?php

declare(strict_types=1);

namespace App\Modules\SalesIntel\Reports;

use App\Core\Engines\Report\ReportColumn;
use App\Core\Engines\Report\ReportDefinition;
use App\Core\Engines\Report\ReportEngine;
use Illuminate\Contracts\Database\Query\Expression;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/**
 * সেলস ইন্টেলিজেন্সের রিপোর্ট — নমুনা v3-এর পর্দা ১২ (মালিক "ok", ১ ডিসেম্বর ২০২৬); ABOS-এর রিপোর্ট ইঞ্জিনে, তাই
 * ছাঁকনি, Excel/PDF, পাতা ভাগ আর মোট সবার একই।
 *
 * ⛔ কেবল অনুমোদিত এন্ট্রি (`status = approved`); আদায় কেবল ব্যাংকে মিললে "জমা" (পরিকল্পনা §১, §৪.৪)।
 * ⛔ প্রাইমারি, সেকেন্ডারি, ডেলিভারি, ফেরত আর আদায় আলাদা কলামে — কখনো একসাথে যোগ নয়।
 * ⓘ মোট টাকার এন্ট্রি পণ্যের রিপোর্টে "পণ্য ছাড়া (শুধু টাকায়)" সারিতে — তাই রিপোর্টের মোট আর এন্ট্রির মোট মেলে।
 * ⓘ ১২টার ১০টা এখানে; ৫ (ইনসেনটিভ) আর ১১ (বাজেট বনাম অর্জন) লক্ষ্য-ইনসেনটিভের টেবিল এলে (fe/si-targets)।
 */
final class SalesIntelReports
{
    public const PERMISSION = 'sales_intel.report';

    public static function registerAll(ReportEngine $engine): void
    {
        foreach ([self::dailyIms(), self::delivery(), self::lifting(), self::distributorSummary(), self::collection(),
            self::srDaily(), self::byLevel('area'), self::byLevel('region'), self::byLevel('division'), self::byMonth()] as $definition) {
            $engine->register($definition);
        }
    }

    /** অনুমোদিত, এই কোম্পানির, তারিখের ভেতরে, মোছা নয় */
    private static function approved(Builder $q, array $f, string $alias = 'e'): Builder
    {
        return $q->where("{$alias}.company_id", $f['company_id'])
            ->where("{$alias}.status", 'approved')
            ->whereNull("{$alias}.deleted_at")
            ->whereBetween("{$alias}.entry_date", [$f['from'], $f['to']]);
    }

    /** পণ্যের নাম, মোট টাকার এন্ট্রিতে "পণ্য ছাড়া" */
    private static function productName(): Expression
    {
        return DB::raw("COALESCE(p.name_bn, p.name_en, '".addslashes((string) __('sales_intel::dashboard.without_product'))."') as product_name");
    }

    /** ১ · দৈনিক বিক্রয় ও IMS — সারিপ্রতি SR × ডিস্ট্রিবিউটর × পণ্য */
    public static function dailyIms(): ReportDefinition
    {
        return new ReportDefinition(
            key: 'sales_intel.daily_ims',
            branchless: ReportDefinition::WHOLE_COMPANY,
            title: 'sales_intel::report.daily_ims',
            permission: [self::PERMISSION, 'sales_intel.view'],
            query: fn (array $f) => self::approved(DB::table('si_entries as e')->where('e.company_id', $f['company_id']), $f)
                ->where('e.kind', 'secondary')
                ->join('si_distributors as d', 'd.id', '=', 'e.distributor_id')
                ->leftJoin('si_team_members as m', 'm.id', '=', 'e.sr_member_id')
                ->leftJoin('si_entry_lines as l', 'l.entry_id', '=', 'e.id')
                ->leftJoin('inv_products as p', 'p.id', '=', 'l.product_id')
                ->orderByDesc('e.entry_date')->orderBy('m.name')->orderBy('l.line_no')
                ->select([...self::drillOf(), 'e.entry_date', DB::raw('m.name as sr_name'), DB::raw('d.name as distributor_name'), self::productName(),
                    DB::raw('(l.qty - l.qty_returned) as qty_sold'), DB::raw('COALESCE(l.amount, e.net_amount) as amount')]),
            columns: [
                ['key' => 'entry_date', 'label' => 'sales_intel::field.date', 'type' => ReportColumn::DATE],
                ['key' => 'sr_name', 'label' => 'sales_intel::field.sr'],
                ['key' => 'distributor_name', 'label' => 'sales_intel::field.distributor'],
                ['key' => 'product_name', 'label' => 'sales_intel::field.product'],
                ['key' => 'qty_sold', 'label' => 'sales_intel::field.sold', 'type' => ReportColumn::QUANTITY],
                ['key' => 'amount', 'label' => 'sales_intel::field.amount', 'type' => ReportColumn::MONEY, 'drill' => self::DRILL],
            ],
        );
    }

    /**
     * ⭐ টাকার ঘর থেকে এন্ট্রি — কাগজের নিজের নিয়মে খোলে ([[\App\Core\Engines\Drill\DrillResolver]], `si_entry`)। ⓘ পথের drill
     * নয়: রিপোর্টের চাবি দুটো (রিপোর্ট বা দেখা), আর এন্ট্রির পাতা নিজের চাবিতে — Architecture-এর পাহারা
     * (EveryReportFigureOpensItsSourceTest, Mac si1, ২ ডিসেম্বর ২০২৬)।
     */
    private const DRILL = ['source' => ['type' => 'drill_type', 'id' => 'drill_id']];

    /** @return list<Expression> */
    private static function drillOf(): array
    {
        return [DB::raw("'si_entry' as drill_type"), DB::raw('e.id as drill_id')];
    }

    /** ২ · ডেলিভারি — পাঠানো, পৌঁছানো, কম, ফেরত, নিট */
    public static function delivery(): ReportDefinition
    {
        return new ReportDefinition(
            key: 'sales_intel.delivery',
            branchless: ReportDefinition::WHOLE_COMPANY,
            title: 'sales_intel::report.delivery',
            permission: [self::PERMISSION, 'sales_intel.view'],
            query: fn (array $f) => self::approved(DB::table('si_entries as e')->where('e.company_id', $f['company_id']), $f)
                ->where('e.kind', 'delivery')
                ->join('si_distributors as d', 'd.id', '=', 'e.distributor_id')
                ->leftJoin('si_outlets as o', 'o.id', '=', 'e.outlet_id')
                ->join('si_entry_lines as l', 'l.entry_id', '=', 'e.id')
                ->join('inv_products as p', 'p.id', '=', 'l.product_id')
                ->orderByDesc('e.entry_date')->orderBy('d.name')
                ->select([...self::drillOf(), 'e.entry_date', DB::raw('d.name as distributor_name'), DB::raw('o.name as outlet_name'), self::productName(),
                    DB::raw('l.qty as qty_sent'), DB::raw('l.qty_reached'), DB::raw('(l.qty - l.qty_reached) as qty_short'), 'l.qty_returned', 'l.amount']),
            columns: [
                ['key' => 'entry_date', 'label' => 'sales_intel::field.date', 'type' => ReportColumn::DATE],
                ['key' => 'distributor_name', 'label' => 'sales_intel::field.distributor'],
                ['key' => 'outlet_name', 'label' => 'sales_intel::field.outlet'],
                ['key' => 'product_name', 'label' => 'sales_intel::field.product'],
                ['key' => 'qty_sent', 'label' => 'sales_intel::field.sent', 'type' => ReportColumn::QUANTITY],
                ['key' => 'qty_reached', 'label' => 'sales_intel::field.reached', 'type' => ReportColumn::QUANTITY],
                ['key' => 'qty_short', 'label' => 'sales_intel::field.short', 'type' => ReportColumn::QUANTITY],
                ['key' => 'qty_returned', 'label' => 'sales_intel::field.returned', 'type' => ReportColumn::QUANTITY],
                ['key' => 'amount', 'label' => 'sales_intel::field.net_delivery', 'type' => ReportColumn::MONEY, 'drill' => self::DRILL],
            ],
        );
    }

    /** ৩ · ডিস্ট্রিবিউটর লিফটিং — প্রাইমারি, ইনভয়েস আর পণ্য ধরে */
    public static function lifting(): ReportDefinition
    {
        return new ReportDefinition(
            key: 'sales_intel.lifting',
            branchless: ReportDefinition::WHOLE_COMPANY,
            title: 'sales_intel::report.lifting',
            permission: [self::PERMISSION, 'sales_intel.view'],
            query: fn (array $f) => self::approved(DB::table('si_entries as e')->where('e.company_id', $f['company_id']), $f)
                ->where('e.kind', 'primary')
                ->join('si_distributors as d', 'd.id', '=', 'e.distributor_id')
                ->leftJoin('si_entry_lines as l', 'l.entry_id', '=', 'e.id')
                ->leftJoin('inv_products as p', 'p.id', '=', 'l.product_id')
                ->orderByDesc('e.entry_date')->orderBy('d.name')->orderBy('l.line_no')
                ->select([...self::drillOf(), 'e.entry_date', DB::raw('d.name as distributor_name'), 'e.reference', self::productName(),
                    DB::raw('l.qty as qty_lifted'), DB::raw('l.qty_free'),
                    // ⓘ সারির টাকা ছাড়ের আগের; মোট টাকার এন্ট্রিতে নিট
                    DB::raw('COALESCE(l.amount, e.net_amount) as amount')]),
            columns: [
                ['key' => 'entry_date', 'label' => 'sales_intel::field.date', 'type' => ReportColumn::DATE],
                ['key' => 'distributor_name', 'label' => 'sales_intel::field.distributor'],
                ['key' => 'reference', 'label' => 'sales_intel::field.invoice_no'],
                ['key' => 'product_name', 'label' => 'sales_intel::field.product'],
                ['key' => 'qty_lifted', 'label' => 'sales_intel::field.lifted', 'type' => ReportColumn::QUANTITY],
                ['key' => 'qty_free', 'label' => 'sales_intel::field.free', 'type' => ReportColumn::QUANTITY],
                ['key' => 'amount', 'label' => 'sales_intel::field.amount', 'type' => ReportColumn::MONEY, 'drill' => self::DRILL],
            ],
        );
    }

    /** একটা ধরনের অনুমোদিত নিটের যোগ — আদায় কেবল ব্যাংকে মিললে */
    private static function sumOf(string $kind, string $as): Expression
    {
        $matched = $kind === 'collection' ? " AND e.match_status = 'matched'" : '';

        return DB::raw("COALESCE(SUM(CASE WHEN e.kind = '{$kind}'{$matched} THEN e.net_amount END), 0) as {$as}");
    }

    /** @return list<Expression> পাঁচ হিসাব, আলাদা কলামে */
    private static function fiveSums(): array
    {
        return [self::sumOf('primary', 'primary_total'), self::sumOf('secondary', 'secondary_total'), self::sumOf('delivery', 'delivery_total'),
            self::sumOf('return', 'return_total'), self::sumOf('collection', 'collection_total')];
    }

    /** @return list<array<string, mixed>> */
    private static function fiveColumns(): array
    {
        return [
            ['key' => 'primary_total', 'label' => 'sales_intel::dashboard.kpi.primary', 'type' => ReportColumn::MONEY],
            ['key' => 'secondary_total', 'label' => 'sales_intel::dashboard.kpi.secondary', 'type' => ReportColumn::MONEY],
            ['key' => 'delivery_total', 'label' => 'sales_intel::dashboard.kpi.delivery', 'type' => ReportColumn::MONEY],
            ['key' => 'return_total', 'label' => 'sales_intel::dashboard.kpi.return', 'type' => ReportColumn::MONEY],
            ['key' => 'collection_total', 'label' => 'sales_intel::report.collection_matched', 'type' => ReportColumn::MONEY],
        ];
    }

    /** ৪ · ডিস্ট্রিবিউটর সারাংশ — পাঁচ হিসাব আর শুরুর বকেয়া */
    public static function distributorSummary(): ReportDefinition
    {
        return new ReportDefinition(
            key: 'sales_intel.distributor_summary',
            branchless: ReportDefinition::WHOLE_COMPANY,
            title: 'sales_intel::report.distributor_summary',
            permission: [self::PERMISSION, 'sales_intel.view'],
            query: fn (array $f) => self::approved(DB::table('si_entries as e')->where('e.company_id', $f['company_id']), $f)
                ->join('si_distributors as d', 'd.id', '=', 'e.distributor_id')
                ->groupBy('d.id', 'd.code', 'd.name', 'd.opening_due')
                ->orderBy('d.code')
                ->select([DB::raw('d.code as distributor_code'), DB::raw('d.name as distributor_name'), DB::raw('d.opening_due'), ...self::fiveSums()]),
            columns: [
                ['key' => 'distributor_code', 'label' => 'sales_intel::field.code', 'width' => '8rem'],
                ['key' => 'distributor_name', 'label' => 'sales_intel::field.distributor'],
                ['key' => 'opening_due', 'label' => 'sales_intel::field.opening_due', 'type' => ReportColumn::MONEY],
                ...self::fiveColumns(),
            ],
        );
    }

    /** ৬ · কোম্পানি জমা ও আদায় — মেলানোর অবস্থাসহ */
    public static function collection(): ReportDefinition
    {
        return new ReportDefinition(
            key: 'sales_intel.collection',
            branchless: ReportDefinition::WHOLE_COMPANY,
            title: 'sales_intel::report.collection',
            permission: [self::PERMISSION, 'sales_intel.view'],
            query: fn (array $f) => DB::table('si_entries as e')
                ->where('e.company_id', $f['company_id'])->whereNull('e.deleted_at')
                ->where('e.kind', 'collection')->where('e.status', '!=', 'rejected')
                ->whereBetween('e.entry_date', [$f['from'], $f['to']])
                ->join('si_distributors as d', 'd.id', '=', 'e.distributor_id')
                ->orderByDesc('e.entry_date')
                ->select([...self::drillOf(), 'e.entry_date', DB::raw('d.name as distributor_name'), 'e.method', 'e.reference', 'e.bank_name', 'e.match_status', DB::raw('e.net_amount as amount')]),
            columns: [
                ['key' => 'entry_date', 'label' => 'sales_intel::field.date', 'type' => ReportColumn::DATE],
                ['key' => 'distributor_name', 'label' => 'sales_intel::field.distributor'],
                ['key' => 'method', 'label' => 'sales_intel::field.method'],
                ['key' => 'reference', 'label' => 'sales_intel::field.reference'],
                ['key' => 'bank_name', 'label' => 'sales_intel::field.bank'],
                ['key' => 'match_status', 'label' => 'sales_intel::field.match'],
                ['key' => 'amount', 'label' => 'sales_intel::field.amount', 'type' => ReportColumn::MONEY, 'drill' => self::DRILL],
            ],
        );
    }

    /** ৭ · Area Manager-এর দৈনিক — SR ধরে দিনের পাঁচ হিসাব */
    public static function srDaily(): ReportDefinition
    {
        return new ReportDefinition(
            key: 'sales_intel.sr_daily',
            branchless: ReportDefinition::WHOLE_COMPANY,
            title: 'sales_intel::report.sr_daily',
            permission: [self::PERMISSION, 'sales_intel.view'],
            query: fn (array $f) => self::approved(DB::table('si_entries as e')->where('e.company_id', $f['company_id']), $f)
                ->join('si_team_members as m', 'm.id', '=', 'e.sr_member_id')
                ->groupBy('e.entry_date', 'm.id', 'm.code', 'm.name')
                ->orderByDesc('e.entry_date')->orderBy('m.name')
                ->select(['e.entry_date', DB::raw('m.code as sr_code'), DB::raw('m.name as sr_name'), ...self::fiveSums()]),
            columns: [
                ['key' => 'entry_date', 'label' => 'sales_intel::field.date', 'type' => ReportColumn::DATE],
                ['key' => 'sr_code', 'label' => 'sales_intel::field.code', 'width' => '7rem'],
                ['key' => 'sr_name', 'label' => 'sales_intel::field.sr'],
                ...self::fiveColumns(),
            ],
        );
    }

    /**
     * ৮ (এলাকা · RSM), ৯ (অঞ্চল · DSM/DDSM), ১০ (বিভাগ · জাতীয়) — টেরিটরি থেকে গাছ বেয়ে উপরে।
     * ⓘ ডিস্ট্রিবিউটর বসে টেরিটরিতে; এলাকা = টেরিটরির বাবা, অঞ্চল = তার বাবা, বিভাগ = তার বাবা।
     */
    public static function byLevel(string $level): ReportDefinition
    {
        $depth = ['area' => 1, 'region' => 2, 'division' => 3][$level];

        return new ReportDefinition(
            key: 'sales_intel.by_'.$level,
            branchless: ReportDefinition::WHOLE_COMPANY,
            title: 'sales_intel::report.by_'.$level,
            permission: [self::PERMISSION, 'sales_intel.view'],
            query: function (array $f) use ($depth): Builder {
                $q = self::approved(DB::table('si_entries as e')->where('e.company_id', $f['company_id']), $f)
                    ->join('si_distributors as d', 'd.id', '=', 'e.distributor_id')
                    ->join('si_geo_units as g0', 'g0.id', '=', 'd.territory_id');
                for ($i = 1; $i <= $depth; $i++) {
                    $q->join("si_geo_units as g{$i}", "g{$i}.id", '=', 'g'.($i - 1).'.parent_id');
                }

                return $q->groupBy("g{$depth}.id", "g{$depth}.code", "g{$depth}.name_bn", "g{$depth}.name_en")
                    ->orderBy("g{$depth}.code")
                    ->select([DB::raw("g{$depth}.code as unit_code"), DB::raw("COALESCE(g{$depth}.name_bn, g{$depth}.name_en) as unit_name"), ...self::fiveSums()]);
            },
            columns: [
                ['key' => 'unit_code', 'label' => 'sales_intel::field.code', 'width' => '8rem'],
                ['key' => 'unit_name', 'label' => 'sales_intel::report.level_'.$level],
                ...self::fiveColumns(),
            ],
        );
    }

    /** ১২ · বার্ষিক সারাংশ — মাস ধরে পাঁচ হিসাব */
    public static function byMonth(): ReportDefinition
    {
        return new ReportDefinition(
            key: 'sales_intel.by_month',
            branchless: ReportDefinition::WHOLE_COMPANY,
            title: 'sales_intel::report.by_month',
            permission: [self::PERMISSION, 'sales_intel.view'],
            query: fn (array $f) => self::approved(DB::table('si_entries as e')->where('e.company_id', $f['company_id']), $f)
                ->groupByRaw("DATE_FORMAT(e.entry_date, '%Y-%m')")
                ->orderByRaw("DATE_FORMAT(e.entry_date, '%Y-%m')")
                ->select([DB::raw("DATE_FORMAT(e.entry_date, '%Y-%m') as month"), ...self::fiveSums()]),
            columns: [
                ['key' => 'month', 'label' => 'sales_intel::report.month', 'width' => '8rem'],
                ...self::fiveColumns(),
            ],
        );
    }
}
