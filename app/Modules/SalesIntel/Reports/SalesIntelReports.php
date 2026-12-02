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
 * ⭐ ১২টাই — ৫ (পণ্যের ইনসেনটিভ) আর ১১ (বাজেট বনাম অর্জন) লক্ষ্য-ইনসেনটিভের টেবিল থেকে (fe/si-targets, ২ ডিসেম্বর ২০২৬)।
 */
final class SalesIntelReports
{
    public const PERMISSION = 'sales_intel.report';

    public static function registerAll(ReportEngine $engine): void
    {
        foreach ([self::dailyIms(), self::delivery(), self::lifting(), self::distributorSummary(), self::incentive(), self::collection(),
            self::srDaily(), self::byLevel('area'), self::byLevel('region'), self::byLevel('division'), self::budget(), self::byMonth(), self::entries()] as $definition) {
            $engine->register($definition);
        }
    }

    /** এন্ট্রির পাঁচ ধরন — পাঁচ হিসাবের কলামের একই ক্রমে */
    public const KINDS = ['primary', 'secondary', 'delivery', 'return', 'collection'];

    /**
     * অনুমোদিত, এই কোম্পানির, তারিখের ভেতরে, মোছা নয় — আর ছাঁকনি থাকলে সেই ডিস্ট্রিবিউটর, SR বা এলাকার ঘর।
     *
     * ⓘ এলাকার ঘর গাছের যেকোনো তলা: ডিস্ট্রিবিউটরের টেরিটরি নিজে, বা তার বাবা (এলাকা), দাদা (অঞ্চল), পরদাদা (বিভাগ) —
     *   [[byLevel()]] ঠিক এই সিঁড়ি বেয়েই দল বাঁধে, তাই ঘরের অঙ্ক আর ছাঁকা তালিকার মোট এক।
     */
    private static function approved(Builder $q, array $f, string $alias = 'e'): Builder
    {
        return self::narrowed($q->where("{$alias}.company_id", $f['company_id'])
            ->where("{$alias}.status", 'approved')
            ->whereNull("{$alias}.deleted_at")
            ->whereBetween("{$alias}.entry_date", [$f['from'], $f['to']]), $f, $alias);
    }

    /** ডিস্ট্রিবিউটর · SR · এলাকার গাছের ছাঁকনি — যেটা এসেছে (উৎস আগেই মিলিয়ে নম্বর বসিয়েছে, [[ReportFilters]]) */
    private static function narrowed(Builder $q, array $f, string $alias): Builder
    {
        return $q
            ->when(is_int($f['si_distributor_id'] ?? null), fn (Builder $w) => $w->where("{$alias}.distributor_id", $f['si_distributor_id']))
            ->when(is_int($f['si_sr_id'] ?? null), fn (Builder $w) => $w->where("{$alias}.sr_member_id", $f['si_sr_id']))
            ->when(is_int($f['si_geo_id'] ?? null), fn (Builder $w) => $w->whereIn("{$alias}.distributor_id", DB::table('si_distributors as fd')
                ->where('fd.company_id', $f['company_id'])
                ->join('si_geo_units as f0', 'f0.id', '=', 'fd.territory_id')
                ->leftJoin('si_geo_units as f1', 'f1.id', '=', 'f0.parent_id')
                ->leftJoin('si_geo_units as f2', 'f2.id', '=', 'f1.parent_id')
                ->leftJoin('si_geo_units as f3', 'f3.id', '=', 'f2.parent_id')
                ->where(fn (Builder $g) => $g->where('f0.id', $f['si_geo_id'])->orWhere('f1.id', $f['si_geo_id'])
                    ->orWhere('f2.id', $f['si_geo_id'])->orWhere('f3.id', $f['si_geo_id']))
                ->select('fd.id')));
    }

    /**
     * এন্ট্রির তালিকা — সারাংশ রিপোর্টের প্রতিটা অঙ্কের উৎস (abos-20-এর চাওয়া, ২ ডিসেম্বর ২০২৬)।
     *
     * ⓘ এক সারি = এক অনুমোদিত এন্ট্রি, তার নিট টাকা — পাঁচ হিসাবের যোগ ঠিক এই ঘরটাই যোগ করে ([[sumOf()]]), তাই ঘরের অঙ্ক আর
     *   এই তালিকার মোট এক। ⓘ আদায় কেবল ব্যাংকে মিললে — সারাংশের আদায়-কলামের একই নিয়ম।
     * ⓘ ছাঁকনি: ধরন, ডিস্ট্রিবিউটর, SR, এলাকার গাছের যেকোনো ঘর; অঙ্কে চাপলে এন্ট্রি নিজে (কেবল দেখা)।
     */
    public static function entries(): ReportDefinition
    {
        $kinds = [];
        foreach (self::KINDS as $kind) {
            $kinds[$kind] = 'sales_intel::message.entry_kind.'.$kind;
        }

        return new ReportDefinition(
            key: 'sales_intel.entries',
            branchless: ReportDefinition::WHOLE_COMPANY,
            title: 'sales_intel::report.entries',
            permission: [self::PERMISSION, 'sales_intel.view'],
            filters: ['date_range', 'si_kind', 'si_distributor_id', 'si_sr_id', 'si_geo_id'],
            choices: ['si_kind' => $kinds],
            query: fn (array $f) => self::approved(DB::table('si_entries as e')->where('e.company_id', $f['company_id']), $f)
                ->when(in_array($f['si_kind'] ?? null, self::KINDS, true), fn (Builder $w) => $w->where('e.kind', $f['si_kind']))
                ->where(fn (Builder $w) => $w->where('e.kind', '!=', 'collection')->orWhere('e.match_status', 'matched'))
                ->join('si_distributors as d', 'd.id', '=', 'e.distributor_id')
                ->leftJoin('si_team_members as m', 'm.id', '=', 'e.sr_member_id')
                ->orderByDesc('e.entry_date')->orderBy('e.id')
                ->select(['e.id as entry_id', 'e.entry_date', self::labelOf('e.kind', 'sales_intel::message.entry_kind', self::KINDS, 'kind_name'),
                    DB::raw('d.name as distributor_name'), DB::raw('m.name as sr_name'), 'e.reference', DB::raw('e.net_amount as amount')]),
            columns: [
                ['key' => 'entry_date', 'label' => 'sales_intel::field.date', 'type' => ReportColumn::DATE],
                ['key' => 'kind_name', 'label' => 'sales_intel::field.kind', 'width' => '9rem'],
                ['key' => 'distributor_name', 'label' => 'sales_intel::field.distributor'],
                ['key' => 'sr_name', 'label' => 'sales_intel::field.sr'],
                ['key' => 'reference', 'label' => 'sales_intel::field.reference'],
                ['key' => 'amount', 'label' => 'sales_intel::field.amount', 'type' => ReportColumn::MONEY,
                    'drill' => ['route' => 'sales_intel.entries.show', 'params' => ['entry' => 'entry_id'], 'label' => 'sales_intel::report.open_entry']],
            ],
        );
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
                ->select(['e.id as entry_id', 'e.entry_date', DB::raw('m.name as sr_name'), DB::raw('d.name as distributor_name'), self::productName(),
                    DB::raw('(l.qty - l.qty_returned) as qty_sold'), DB::raw('COALESCE(l.amount, e.net_amount) as amount')]),
            columns: [
                ['key' => 'entry_date', 'label' => 'sales_intel::field.date', 'type' => ReportColumn::DATE],
                ['key' => 'sr_name', 'label' => 'sales_intel::field.sr'],
                ['key' => 'distributor_name', 'label' => 'sales_intel::field.distributor'],
                ['key' => 'product_name', 'label' => 'sales_intel::field.product'],
                ['key' => 'qty_sold', 'label' => 'sales_intel::field.sold', 'type' => ReportColumn::QUANTITY],
                ['key' => 'amount', 'label' => 'sales_intel::field.amount', 'type' => ReportColumn::MONEY,
                    'drill' => ['route' => 'sales_intel.entries.show', 'params' => ['entry' => 'entry_id'], 'label' => 'sales_intel::report.open_entry']],
            ],
        );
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
                ->select(['e.id as entry_id', 'e.entry_date', DB::raw('d.name as distributor_name'), DB::raw('o.name as outlet_name'), self::productName(),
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
                ['key' => 'amount', 'label' => 'sales_intel::field.net_delivery', 'type' => ReportColumn::MONEY,
                    'drill' => ['route' => 'sales_intel.entries.show', 'params' => ['entry' => 'entry_id'], 'label' => 'sales_intel::report.open_entry']],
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
                ->select(['e.id as entry_id', 'e.entry_date', DB::raw('d.name as distributor_name'), 'e.reference', self::productName(),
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
                ['key' => 'amount', 'label' => 'sales_intel::field.amount', 'type' => ReportColumn::MONEY, 'drill' => ['route' => 'sales_intel.entries.show', 'params' => ['entry' => 'entry_id'], 'label' => 'sales_intel::report.open_entry']],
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

    /**
     * পাঁচ হিসাবের কলাম — প্রতিটা অঙ্কে চাপলে সেই ধরনের এন্ট্রির তালিকা ([[entries()]]), এই সারির ছাঁকনিতে আর একই সময়ে।
     *
     * ⓘ `$row` — সারির কোন ঘর কোন ছাঁকনি হয় (যেমন `['si_distributor_id' => 'distributor_id']`); সময় না বললে রিপোর্টের নিজের
     *   শুরু-শেষ (`@from`, `@to`), বললে সারির ঘর (দিন ধরে বা মাস ধরে ভাগ করা রিপোর্টে)।
     *
     * @param  array<string, string>  $row
     * @return list<array<string, mixed>>
     */
    private static function fiveColumns(array $row = []): array
    {
        $labels = ['primary' => 'sales_intel::dashboard.kpi.primary', 'secondary' => 'sales_intel::dashboard.kpi.secondary',
            'delivery' => 'sales_intel::dashboard.kpi.delivery', 'return' => 'sales_intel::dashboard.kpi.return', 'collection' => 'sales_intel::report.collection_matched'];
        $out = [];

        foreach (self::KINDS as $kind) {
            $out[] = ['key' => $kind.'_total', 'label' => $labels[$kind], 'type' => ReportColumn::MONEY,
                'drill' => ['route' => 'sales_intel.report.show', 'label' => 'sales_intel::report.open_entries',
                    'params' => ['slug' => '=entries', 'si_kind' => '='.$kind, 'from' => '@from', 'to' => '@to', ...$row]]];
        }

        return $out;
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
                ->select([DB::raw('d.id as distributor_id'), DB::raw('d.code as distributor_code'), DB::raw('d.name as distributor_name'), DB::raw('d.opening_due'), ...self::fiveSums()]),
            columns: [
                ['key' => 'distributor_code', 'label' => 'sales_intel::field.code', 'width' => '8rem'],
                ['key' => 'distributor_name', 'label' => 'sales_intel::field.distributor'],
                ['key' => 'opening_due', 'label' => 'sales_intel::field.opening_due', 'type' => ReportColumn::MONEY,
                    'drill' => ['route' => 'sales_intel.distributors.show', 'params' => ['distributor' => 'distributor_id'], 'label' => 'sales_intel::report.open_distributor']],
                ...self::fiveColumns(['si_distributor_id' => 'distributor_id']),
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
                ->select(['e.id as entry_id', 'e.entry_date', DB::raw('d.name as distributor_name'), 'e.method', 'e.reference', 'e.bank_name', 'e.match_status', DB::raw('e.net_amount as amount')]),
            columns: [
                ['key' => 'entry_date', 'label' => 'sales_intel::field.date', 'type' => ReportColumn::DATE],
                ['key' => 'distributor_name', 'label' => 'sales_intel::field.distributor'],
                ['key' => 'method', 'label' => 'sales_intel::field.method'],
                ['key' => 'reference', 'label' => 'sales_intel::field.reference'],
                ['key' => 'bank_name', 'label' => 'sales_intel::field.bank'],
                ['key' => 'match_status', 'label' => 'sales_intel::field.match'],
                ['key' => 'amount', 'label' => 'sales_intel::field.amount', 'type' => ReportColumn::MONEY, 'drill' => ['route' => 'sales_intel.entries.show', 'params' => ['entry' => 'entry_id'], 'label' => 'sales_intel::report.open_entry']],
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
                ->select(['e.entry_date', DB::raw('m.id as sr_id'), DB::raw('m.code as sr_code'), DB::raw('m.name as sr_name'), ...self::fiveSums()]),
            columns: [
                ['key' => 'entry_date', 'label' => 'sales_intel::field.date', 'type' => ReportColumn::DATE],
                ['key' => 'sr_code', 'label' => 'sales_intel::field.code', 'width' => '7rem'],
                ['key' => 'sr_name', 'label' => 'sales_intel::field.sr'],
                // ⓘ দিন ধরে ভাগ — তালিকা সেই দিনেরই
                ...self::fiveColumns(['si_sr_id' => 'sr_id', 'from' => 'entry_date', 'to' => 'entry_date']),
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
                    ->select([DB::raw("g{$depth}.id as unit_id"), DB::raw("g{$depth}.code as unit_code"), DB::raw("COALESCE(g{$depth}.name_bn, g{$depth}.name_en) as unit_name"), ...self::fiveSums()]);
            },
            columns: [
                ['key' => 'unit_code', 'label' => 'sales_intel::field.code', 'width' => '8rem'],
                ['key' => 'unit_name', 'label' => 'sales_intel::report.level_'.$level],
                ...self::fiveColumns(['si_geo_id' => 'unit_id']),
            ],
        );
    }

    /**
     * লেখার বদলে নাম — কোডের চাবি থেকে এই ভাষার শব্দ (SQL-এর CASE)
     *
     * @param  list<string>  $keys
     */
    private static function labelOf(string $column, string $lang, array $keys, string $as): Expression
    {
        $when = '';
        foreach ($keys as $key) {
            $when .= " WHEN '".addslashes($key)."' THEN '".addslashes((string) __($lang.'.'.$key))."'";
        }

        return DB::raw("CASE {$column}{$when} ELSE {$column} END as {$as}");
    }

    /**
     * ৫ · পণ্যের ইনসেনটিভ — কোন পণ্যে কত ইনসেনটিভ, কত পরিমাণ আর কত বিক্রির উপর।
     *
     * ⓘ জমা হিসাব থেকে ([[IncentiveRun]]) — হিসাবের দিনের নিয়মের ছবি ধরে পণ্য, তাই পরে নিয়ম বদলালেও রিপোর্ট বদলায় না।
     * ⓘ পণ্য × কোন হিসাবে × কে পাবে ধরে সারি — SR আর AM একই বিক্রির উপর পান, তাই তাঁদের পরিমাণ আলাদা সারিতে, যোগ নয়।
     */
    public static function incentive(): ReportDefinition
    {
        $product = "JSON_UNQUOTE(JSON_EXTRACT(x.rule_snapshot, '$.product_id'))";
        $base = "JSON_UNQUOTE(JSON_EXTRACT(x.rule_snapshot, '$.base'))";

        return new ReportDefinition(
            key: 'sales_intel.incentive',
            branchless: ReportDefinition::WHOLE_COMPANY,
            title: 'sales_intel::report.incentive',
            permission: [self::PERMISSION, 'sales_intel.view'],
            // ⓘ ছবির ঘর দুটো আগে ভিতরের টেবিলে সাধারণ কলাম — MySQL-এর only_full_group_by তখন দল আর বাছাই মেলাতে পারে
            query: fn (array $f) => DB::query()->fromSub(DB::table('si_incentive_payouts as x')
                ->where('x.company_id', $f['company_id'])
                ->where('x.period_from', '<=', $f['to'])->where('x.period_to', '>=', $f['from'])
                ->select(['x.payee_type', 'x.base_qty', 'x.base_amount', 'x.paid',
                    DB::raw("CAST(NULLIF({$product}, 'null') AS UNSIGNED) as product_id"), DB::raw("{$base} as base")]), 'x')
                ->leftJoin('inv_products as p', 'p.id', '=', 'x.product_id')
                ->groupBy('x.product_id', 'p.name_bn', 'p.name_en', 'x.base', 'x.payee_type')
                ->orderByRaw('COALESCE(p.name_bn, p.name_en), x.payee_type')
                ->select([
                    DB::raw("COALESCE(p.name_bn, p.name_en, '".addslashes((string) __('sales_intel::incentive.all_products'))."') as product_name"),
                    self::labelOf('x.base', 'sales_intel::incentive.base', ['lifting', 'secondary'], 'base_name'),
                    self::labelOf('x.payee_type', 'sales_intel::incentive.payee', ['sr', 'am', 'distributor'], 'payee_name'),
                    DB::raw('COUNT(*) as payee_count'),
                    DB::raw('SUM(x.base_qty) as base_qty'),
                    DB::raw('SUM(x.base_amount) as base_amount'),
                    DB::raw('SUM(x.paid) as paid'),
                ]),
            columns: [
                ['key' => 'product_name', 'label' => 'sales_intel::field.product'],
                ['key' => 'base_name', 'label' => 'sales_intel::incentive.col_base', 'width' => '8rem'],
                ['key' => 'payee_name', 'label' => 'sales_intel::incentive.col_payee', 'width' => '8rem'],
                ['key' => 'payee_count', 'label' => 'sales_intel::report.payee_count', 'type' => ReportColumn::QUANTITY],
                ['key' => 'base_qty', 'label' => 'sales_intel::incentive.col_base_qty', 'type' => ReportColumn::QUANTITY, 'total' => false],
                ['key' => 'base_amount', 'label' => 'sales_intel::incentive.col_base_amount', 'type' => ReportColumn::MONEY, 'total' => false, 'drill' => ['route' => 'sales_intel.report.show', 'params' => ['slug' => '=daily-ims', 'from' => '@from', 'to' => '@to'], 'label' => 'sales_intel::report.open_sales']],
                ['key' => 'paid', 'label' => 'sales_intel::incentive.col_paid', 'type' => ReportColumn::MONEY, 'drill' => ['route' => 'sales_intel.incentives.index', 'params' => ['tab' => '=calc', 'month' => '@from'], 'label' => 'sales_intel::report.open_calc']],
            ],
        );
    }

    /**
     * ১১ · বাজেট বনাম অর্জন — এলাকা × পণ্য × মাস।
     *
     * ⓘ বাজেট বছরের সবচেয়ে নতুন অনুমোদিত সংস্করণ থেকে (খসড়া বা জমা নয়)।
     * ⓘ অর্জন = সেই মাসের অনুমোদিত সেকেন্ডারি, এলাকার টেরিটরিগুলোর ডিস্ট্রিবিউটর থেকে; পণ্য বাছা থাকলে সেই পণ্যের সারির টাকা,
     *   না থাকলে এন্ট্রির নিট — লক্ষ্যের মাসের সারির একই নিয়ম ([[TargetController::monthRows()]])।
     */
    public static function budget(): ReportDefinition
    {
        $sold = 'SELECT %s FROM si_entries e %s JOIN si_distributors d ON d.id = e.distributor_id JOIN si_geo_units g ON g.id = d.territory_id'
            ." WHERE e.company_id = b.company_id AND e.status = 'approved' AND e.deleted_at IS NULL AND e.kind = 'secondary'"
            .' AND YEAR(e.entry_date) = t.year AND MONTH(e.entry_date) = b.month AND (g.parent_id = b.geo_unit_id OR g.id = b.geo_unit_id)%s';
        $byProduct = sprintf($sold, 'SUM(l.amount)', 'JOIN si_entry_lines l ON l.entry_id = e.id', ' AND l.product_id = b.product_id');
        $whole = sprintf($sold, 'SUM(e.net_amount)', '', '');
        $achieved = "COALESCE(CASE WHEN b.product_id IS NULL THEN ({$whole}) ELSE ({$byProduct}) END, 0)";

        return new ReportDefinition(
            key: 'sales_intel.budget',
            branchless: ReportDefinition::WHOLE_COMPANY,
            title: 'sales_intel::report.budget',
            permission: [self::PERMISSION, 'sales_intel.view'],
            query: fn (array $f) => DB::table('si_budget_lines as b')
                ->join('si_target_plans as t', 't.id', '=', 'b.plan_id')
                ->join('si_geo_units as a', 'a.id', '=', 'b.geo_unit_id')
                ->leftJoin('inv_products as p', 'p.id', '=', 'b.product_id')
                ->where('b.company_id', $f['company_id'])
                ->where('t.status', 'approved')
                ->whereRaw("t.version = (SELECT MAX(t2.version) FROM si_target_plans t2 WHERE t2.company_id = t.company_id AND t2.year = t.year AND t2.status = 'approved')")
                ->whereRaw('(t.year * 100 + b.month) BETWEEN ? AND ?', [
                    (int) substr((string) $f['from'], 0, 4) * 100 + (int) substr((string) $f['from'], 5, 2),
                    (int) substr((string) $f['to'], 0, 4) * 100 + (int) substr((string) $f['to'], 5, 2),
                ])
                ->orderBy('t.year')->orderBy('b.month')->orderBy('a.code')->orderByRaw('COALESCE(p.name_bn, p.name_en)')
                ->select([
                    DB::raw("CONCAT(t.year, '-', LPAD(b.month, 2, '0')) as month"),
                    DB::raw('t.year as plan_year'),
                    DB::raw('b.month as plan_month'),
                    DB::raw('a.code as unit_code'),
                    DB::raw('COALESCE(a.name_bn, a.name_en) as unit_name'),
                    DB::raw("COALESCE(p.name_bn, p.name_en, '".addslashes((string) __('sales_intel::target.all_products'))."') as product_name"),
                    DB::raw('b.qty as budget_qty'),
                    DB::raw('b.amount as budget_amount'),
                    DB::raw("{$achieved} as achieved"),
                    DB::raw("CASE WHEN b.amount > 0 THEN ROUND({$achieved} * 100 / b.amount, 1) END as achieved_percent"),
                ]),
            columns: [
                ['key' => 'month', 'label' => 'sales_intel::report.month', 'width' => '7rem'],
                ['key' => 'unit_code', 'label' => 'sales_intel::field.code', 'width' => '7rem'],
                ['key' => 'unit_name', 'label' => 'sales_intel::report.level_area'],
                ['key' => 'product_name', 'label' => 'sales_intel::field.product'],
                ['key' => 'budget_qty', 'label' => 'sales_intel::target.col_qty', 'type' => ReportColumn::QUANTITY],
                ['key' => 'budget_amount', 'label' => 'sales_intel::target.col_amount', 'type' => ReportColumn::MONEY, 'drill' => ['route' => 'sales_intel.targets.index', 'params' => ['tab' => '=budget', 'year' => 'plan_year', 'month' => 'plan_month'], 'label' => 'sales_intel::report.open_budget']],
                ['key' => 'achieved', 'label' => 'sales_intel::report.achieved', 'type' => ReportColumn::MONEY, 'drill' => ['route' => 'sales_intel.report.show', 'params' => ['slug' => '=daily-ims', 'from' => '@from', 'to' => '@to'], 'label' => 'sales_intel::report.open_sales']],
                ['key' => 'achieved_percent', 'label' => 'sales_intel::incentive.col_percent', 'type' => ReportColumn::PERCENT],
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
                ->select([DB::raw("DATE_FORMAT(e.entry_date, '%Y-%m') as month"), ...self::fiveSums()])
                // ⓘ মাসের প্রথম আর শেষ দিন, রিপোর্টের নিজের সীমার ভিতরে — অঙ্কে চাপলে ঠিক ঐ দিনগুলোর এন্ট্রি
                ->selectRaw("GREATEST(DATE_FORMAT(MIN(e.entry_date), '%Y-%m-01'), ?) as month_from", [$f['from']])
                ->selectRaw('LEAST(LAST_DAY(MIN(e.entry_date)), ?) as month_to', [$f['to']]),
            columns: [
                ['key' => 'month', 'label' => 'sales_intel::report.month', 'width' => '8rem'],
                ...self::fiveColumns(['from' => 'month_from', 'to' => 'month_to']),
            ],
        );
    }
}
