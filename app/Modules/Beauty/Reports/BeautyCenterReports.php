<?php

declare(strict_types=1);

namespace App\Modules\Beauty\Reports;

use App\Core\Engines\Booking\BookingFlow;
use App\Core\Engines\Report\ReportColumn;
use App\Core\Engines\Report\ReportDefinition;
use App\Core\Engines\Report\ReportEngine;
use Carbon\CarbonImmutable;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/**
 * ⭐ বিউটি — রিপোর্ট সেন্টারে নিবন্ধিত তিনটা রিপোর্ট (মালিকের চূড়ান্ত পরিকল্পনা §13-80, B3: "নির্ধারিত সময়ে রিপোর্ট ইমেইলে";
 *   CO ১৯ ডিসেম্বর ২০২৬): রিপোর্ট সেন্টারে উঠলেই সূচি (ReportSchedule → ReportsDue), Excel/CSV, ফোনের API আর শাখা ধরে ভাগ
 *   একই সংজ্ঞা থেকে আসে — Beauty-র নিজের আলাদা মেইলার নেই।
 *   - বুকিং, শাখা ধরে: বুক, সেবা হয়েছে, আসেননি, বাতিল, অনলাইন;
 *   - আগাম বিক্রি (সদস্যপদ, প্যাকেজ, ওয়ালেট), শাখা আর ধরন ধরে: নিট, ভ্যাট, মোট;
 *   - কমিশন, কর্মী আর মাস ধরে: অর্জিত, অনুমোদিত, দেওয়া।
 *   - হারানো ওয়াক-ইন (§13 সারি 26): শাখা আর কারণ ধরে, যেকোনো তারিখের পরিসরে — কয়জন, শাখার টোকেনের কত ভাগ, গড়ে কত মিনিট অপেক্ষার পর।
 *   - কে কোন ব্যাচ পেলেন (§13 সারি 97): ব্যাকবারের মাল ব্যাচ ধরে — অতিথি, ফোন, কর্মী, তারিখ; ব্যাচ ফেরত ডাকলে কাকে জানাতে হবে।
 *   - ব্র্যান্ড ধরে (§13-82): শাখা কয়টা, বুক, সেবা, আসেননি আর তার হার, অনলাইন, আগাম বিক্রি কয়টা — শাখার প্রোফাইলের ব্র্যান্ডে।
 * ⓘ বুকিংয়ের সময় UTC-তে রাখা — তারিখের সীমা অ্যাপের ঘড়ি থেকে UTC-তে বদলে তুলনা; created_at অ্যাপের ঘড়িতে।
 * ⓘ সব কাঁচা প্রশ্নে company_id আর শাখার দেয়াল ([[ReportEngine::branchWall()]]); টাকার অঙ্কে চাপলে উৎস খোলে।
 */
final class BeautyCenterReports
{
    public const BOOKINGS = 'beauty.bookings';

    public const PREPAID_SOLD = 'beauty.prepaid_sold';

    public const COMMISSION = 'beauty.commission';

    public const BY_BRAND = 'beauty.by_brand';

    public const WALK_INS_LOST = 'beauty.walk_ins_lost';

    public const BATCH_TRACE = 'beauty.batch_trace';

    public static function registerAll(ReportEngine $engine): void
    {
        $engine->register(self::bookings());
        $engine->register(self::prepaidSold());
        $engine->register(self::commission());
        $engine->register(self::byBrand());
        $engine->register(self::walkInsLost());
        $engine->register(self::batchTrace());
    }

    public static function batchTrace(): ReportDefinition
    {
        return new ReportDefinition(
            key: self::BATCH_TRACE,
            permission: ['beauty.view', 'beauty.report.view'],
            title: 'beauty::rc.batch_trace',
            filters: ['date_range', 'branch', 'batch_id', 'product_id'],
            query: fn (array $f) => self::batchTraceQuery($f),
            columns: [
                ['key' => 'used_on', 'label' => 'beauty::rc.used_on', 'type' => ReportColumn::DATE, 'width' => '7rem'],
                ['key' => 'batch_no', 'label' => 'beauty::rc.batch_no', 'width' => '8rem'],
                ['key' => 'expiry_date', 'label' => 'beauty::rc.expiry', 'type' => ReportColumn::DATE, 'width' => '7rem'],
                ['key' => 'product_name', 'label' => 'beauty::rc.product'],
                ['key' => 'qty', 'label' => 'beauty::rc.qty', 'type' => ReportColumn::QUANTITY],
                ['key' => 'guest', 'label' => 'beauty::rc.guest'],
                ['key' => 'phone', 'label' => 'beauty::rc.phone', 'width' => '8rem'],
                ['key' => 'professional', 'label' => 'beauty::rc.professional'],
                ['key' => 'branch_name', 'label' => 'beauty::rc.branch'],
            ],
        );
    }

    public static function walkInsLost(): ReportDefinition
    {
        return new ReportDefinition(
            key: self::WALK_INS_LOST,
            permission: ['beauty.view', 'beauty.report.view'],
            title: 'beauty::rc.walk_ins_lost',
            filters: ['date_range', 'branch'],
            query: fn (array $f) => self::walkInsLostQuery($f),
            columns: [
                ['key' => 'branch_name', 'label' => 'beauty::rc.branch'],
                ['key' => 'reason', 'label' => 'beauty::rc.left_reason'],
                ['key' => 'left_count', 'label' => 'beauty::rc.left_count', 'type' => ReportColumn::QUANTITY],
                ['key' => 'left_share', 'label' => 'beauty::rc.left_share', 'type' => ReportColumn::PERCENT, 'total' => false],
                ['key' => 'avg_wait', 'label' => 'beauty::rc.avg_wait_min', 'type' => ReportColumn::QUANTITY, 'total' => false],
            ],
        );
    }

    public static function byBrand(): ReportDefinition
    {
        return new ReportDefinition(
            key: self::BY_BRAND,
            permission: ['beauty.view', 'beauty.report.view'],
            title: 'beauty::rc.by_brand',
            filters: ['date_range', 'branch'],
            query: fn (array $f) => self::brandQuery($f),
            columns: [
                ['key' => 'brand_name', 'label' => 'beauty::rc.brand'],
                ['key' => 'branches', 'label' => 'beauty::rc.branches', 'type' => ReportColumn::QUANTITY],
                ['key' => 'booked', 'label' => 'beauty::rc.booked', 'type' => ReportColumn::QUANTITY],
                ['key' => 'served', 'label' => 'beauty::rc.served', 'type' => ReportColumn::QUANTITY],
                ['key' => 'no_show', 'label' => 'beauty::rc.no_show', 'type' => ReportColumn::QUANTITY],
                ['key' => 'no_show_rate', 'label' => 'beauty::rc.no_show_rate', 'type' => ReportColumn::PERCENT, 'total' => false],
                ['key' => 'online', 'label' => 'beauty::rc.online', 'type' => ReportColumn::QUANTITY],
                ['key' => 'prepaid_sales', 'label' => 'beauty::rc.prepaid_sales', 'type' => ReportColumn::QUANTITY],
            ],
        );
    }

    public static function bookings(): ReportDefinition
    {
        return new ReportDefinition(
            key: self::BOOKINGS,
            permission: ['beauty.view', 'beauty.report.view'],
            title: 'beauty::rc.bookings',
            filters: ['date_range', 'branch'],
            query: fn (array $f) => self::bookingsQuery($f),
            columns: [
                ['key' => 'branch_name', 'label' => 'beauty::rc.branch'],
                ['key' => 'booked', 'label' => 'beauty::rc.booked', 'type' => ReportColumn::QUANTITY],
                ['key' => 'served', 'label' => 'beauty::rc.served', 'type' => ReportColumn::QUANTITY],
                ['key' => 'no_show', 'label' => 'beauty::rc.no_show', 'type' => ReportColumn::QUANTITY],
                ['key' => 'cancelled', 'label' => 'beauty::rc.cancelled', 'type' => ReportColumn::QUANTITY],
                ['key' => 'online', 'label' => 'beauty::rc.online', 'type' => ReportColumn::QUANTITY],
            ],
        );
    }

    public static function prepaidSold(): ReportDefinition
    {
        $drill = ['route' => 'beauty.report.index', 'params' => ['tab' => '=prepaid', 'branch' => 'branch_id', 'from' => '@from', 'to' => '@to'],
            'total' => ['tab' => '=prepaid', 'branch' => '@branch_id', 'from' => '@from', 'to' => '@to']];

        return new ReportDefinition(
            key: self::PREPAID_SOLD,
            permission: ['beauty.view', 'beauty.report.view'],
            title: 'beauty::rc.prepaid_sold',
            filters: ['date_range', 'branch'],
            query: fn (array $f) => self::prepaidQuery($f),
            columns: [
                ['key' => 'branch_name', 'label' => 'beauty::rc.branch'],
                ['key' => 'kind_name', 'label' => 'beauty::rc.kind'],
                ['key' => 'sales', 'label' => 'beauty::rc.sales', 'type' => ReportColumn::QUANTITY],
                ['key' => 'net', 'label' => 'beauty::rc.net', 'type' => ReportColumn::MONEY, 'drill' => $drill],
                ['key' => 'vat', 'label' => 'beauty::rc.vat', 'type' => ReportColumn::MONEY, 'drill' => $drill],
                ['key' => 'total', 'label' => 'beauty::rc.total', 'type' => ReportColumn::MONEY, 'drill' => $drill],
            ],
        );
    }

    public static function commission(): ReportDefinition
    {
        $drill = ['route' => 'beauty.commission.statement', 'params' => ['professional' => 'professional_id', 'period' => 'period']];

        return new ReportDefinition(
            key: self::COMMISSION,
            permission: ['beauty.view', 'beauty.commission.view'],
            title: 'beauty::rc.commission',
            filters: ['date_range', 'branch'],
            query: fn (array $f) => self::commissionQuery($f),
            columns: [
                ['key' => 'period', 'label' => 'beauty::rc.period', 'width' => '6rem'],
                ['key' => 'professional', 'label' => 'beauty::rc.professional'],
                ['key' => 'earned', 'label' => 'beauty::rc.earned', 'type' => ReportColumn::MONEY, 'drill' => $drill],
                ['key' => 'approved', 'label' => 'beauty::rc.approved', 'type' => ReportColumn::MONEY, 'drill' => $drill],
                ['key' => 'paid', 'label' => 'beauty::rc.paid', 'type' => ReportColumn::MONEY, 'drill' => $drill],
            ],
        );
    }

    /** @param array<string, mixed> $f */
    private static function bookingsQuery(array $f): Builder
    {
        $tz = (string) config('app.timezone');
        $from = CarbonImmutable::parse($f['from'].' 00:00:00', $tz)->utc()->toDateTimeString();
        $to = CarbonImmutable::parse($f['to'].' 23:59:59', $tz)->utc()->toDateTimeString();

        $by = DB::table('bw_appointments as a')
            ->where('a.company_id', $f['company_id'])
            ->tap(ReportEngine::branchWall($f, 'a.branch_id'))
            ->whereBetween('a.starts_at', [$from, $to])
            ->where('a.state', '<>', BookingFlow::RESCHEDULED)
            ->groupBy('a.branch_id')
            ->selectRaw('a.branch_id')
            ->selectRaw('SUM(CASE WHEN a.state <> ? THEN 1 ELSE 0 END) AS booked', [BookingFlow::CANCELLED])
            ->selectRaw('SUM(CASE WHEN a.state IN (?, ?) THEN 1 ELSE 0 END) AS served', BeautyReports::SERVED)
            ->selectRaw('SUM(CASE WHEN a.state = ? THEN 1 ELSE 0 END) AS no_show', [BookingFlow::NO_SHOW])
            ->selectRaw('SUM(CASE WHEN a.state = ? THEN 1 ELSE 0 END) AS cancelled', [BookingFlow::CANCELLED])
            ->selectRaw('SUM(CASE WHEN a.state <> ? AND a.channel IN (?, ?, ?) THEN 1 ELSE 0 END) AS online', [BookingFlow::CANCELLED, ...BeautyReports::ONLINE]);

        $branch = self::branchName();

        return DB::query()->fromSub($by, 's')
            ->leftJoin('branches as b', fn ($j) => $j->on('b.id', '=', 's.branch_id')->where('b.company_id', '=', $f['company_id']))
            ->selectRaw($branch.' AS branch_name')
            ->addSelect(['s.booked', 's.served', 's.no_show', 's.cancelled', 's.online'])
            ->orderByDesc('s.booked')
            ->orderByRaw($branch);
    }

    /**
     * ⓘ কারণ হাতে লেখা — ছাঁটা আর ছোট হাতের অক্ষরে এক দলে; খালি = "কারণ লেখা নেই"। ভাগ = শাখার ওই পরিসরের সব টোকেনের কত ভাগ।
     *
     * @param  array<string, mixed>  $f
     */
    private static function walkInsLostQuery(array $f): Builder
    {
        $tickets = fn (string $alias) => DB::table('bw_queue_tickets as '.$alias)
            ->where($alias.'.company_id', $f['company_id'])
            ->tap(ReportEngine::branchWall($f, $alias.'.branch_id'))
            ->whereBetween($alias.'.day', [$f['from'], $f['to']]);

        $issued = $tickets('t')->groupBy('t.branch_id')->selectRaw('t.branch_id, COUNT(*) AS n');
        $lost = $tickets('q')->where('q.state', 'left')
            ->groupByRaw("q.branch_id, LOWER(TRIM(COALESCE(q.left_reason, '')))")
            ->selectRaw("q.branch_id, LOWER(TRIM(COALESCE(q.left_reason, ''))) AS reason_key, MIN(TRIM(COALESCE(q.left_reason, ''))) AS reason_text")
            ->selectRaw('COUNT(*) AS left_count')
            ->selectRaw('ROUND(AVG(TIMESTAMPDIFF(MINUTE, q.created_at, q.left_at))) AS avg_wait');

        $branch = self::branchName();
        $reason = "COALESCE(NULLIF(s.reason_text, ''), ".DB::getPdo()->quote((string) __('beauty::rc.no_reason')).')';

        return DB::query()->fromSub($lost, 's')
            ->leftJoinSub($issued, 'i', 'i.branch_id', '=', 's.branch_id')
            ->leftJoin('branches as b', fn ($j) => $j->on('b.id', '=', 's.branch_id')->where('b.company_id', '=', $f['company_id']))
            ->selectRaw($branch.' AS branch_name')
            ->selectRaw($reason.' AS reason')
            ->addSelect(['s.branch_id', 's.left_count', 's.avg_wait'])
            ->selectRaw('CASE WHEN i.n > 0 THEN ROUND(s.left_count * 100 / i.n, 1) ELSE 0 END AS left_share')
            ->orderByRaw($branch)
            ->orderByDesc('s.left_count');
    }

    /**
     * ⓘ বুকিং হলে বুকিংয়ের অতিথি আর লাইনের কর্মী; ওয়াক-ইন হলে টোকেনের অতিথি (না থাকলে টোকেনের নাম/ফোন) আর টোকেনের কর্মী।
     *
     * @param  array<string, mixed>  $f
     */
    private static function batchTraceQuery(array $f): Builder
    {
        $company = $f['company_id'];
        $pname = app()->getLocale() === 'bn' ? "COALESCE(NULLIF(p.name_bn, ''), p.name_en)" : 'p.name_en';
        $cname = app()->getLocale() === 'bn' ? "COALESCE(NULLIF(c.name_bn, ''), c.name_en)" : 'c.name_en';

        return DB::table('bw_backbar_use_batches as ub')
            ->join('bw_backbar_uses as u', fn ($j) => $j->on('u.id', '=', 'ub.backbar_use_id')->where('u.company_id', '=', $company))
            ->join('inv_batches as bt', fn ($j) => $j->on('bt.id', '=', 'ub.batch_id')->where('bt.company_id', '=', $company))
            ->join('inv_products as p', fn ($j) => $j->on('p.id', '=', 'u.product_id')->where('p.company_id', '=', $company))
            ->leftJoin('bw_appointments as a', fn ($j) => $j->on('a.id', '=', 'u.appointment_id')->where('a.company_id', '=', $company))
            ->leftJoin('bw_appointment_lines as al', fn ($j) => $j->on('al.id', '=', 'u.appointment_line_id')->where('al.company_id', '=', $company))
            ->leftJoin('bw_queue_tickets as t', fn ($j) => $j->on('t.id', '=', 'u.queue_ticket_id')->where('t.company_id', '=', $company))
            ->leftJoin('customers as c', fn ($j) => $j->on('c.id', '=', DB::raw('COALESCE(a.customer_id, t.customer_id)'))->where('c.company_id', '=', $company))
            ->leftJoin('bw_professionals as pr', fn ($j) => $j->on('pr.id', '=', DB::raw('COALESCE(al.professional_id, t.professional_id)'))->where('pr.company_id', '=', $company))
            ->leftJoin('branches as b', fn ($j) => $j->on('b.id', '=', 'u.branch_id')->where('b.company_id', '=', $company))
            ->where('ub.company_id', $company)
            ->tap(ReportEngine::branchWall($f, 'u.branch_id'))
            ->whereBetween('u.created_at', [$f['from'].' 00:00:00', $f['to'].' 23:59:59'])
            ->when(! empty($f['batch_id']), fn ($q) => $q->where('ub.batch_id', (int) $f['batch_id']))
            ->when(! empty($f['product_id']), fn ($q) => $q->where('u.product_id', (int) $f['product_id']))
            ->selectRaw('DATE(u.created_at) AS used_on, bt.batch_no, bt.expiry_date, ub.qty')
            ->selectRaw("CONCAT(p.code, ' - ', ".$pname.') AS product_name')
            ->selectRaw('COALESCE('.$cname.', t.name, '.DB::getPdo()->quote((string) __('beauty::rc.walk_in_guest')).') AS guest')
            ->selectRaw('COALESCE(c.phone, t.phone) AS phone, pr.display_name AS professional')
            ->selectRaw(self::branchName().' AS branch_name')
            ->orderBy('bt.batch_no')
            ->orderBy('u.created_at')
            ->orderBy('ub.id');
    }

    /** @param array<string, mixed> $f */
    private static function prepaidQuery(array $f): Builder
    {
        $by = DB::table('bw_prepaid_sales as p')
            ->where('p.company_id', $f['company_id'])
            ->tap(ReportEngine::branchWall($f, 'p.branch_id'))
            ->whereBetween('p.created_at', [$f['from'].' 00:00:00', $f['to'].' 23:59:59'])
            ->groupBy('p.branch_id', 'p.kind')
            ->selectRaw('p.branch_id, p.kind, COUNT(*) AS sales, COALESCE(SUM(p.net), 0) AS net, COALESCE(SUM(p.vat), 0) AS vat, COALESCE(SUM(p.total), 0) AS total');

        $branch = self::branchName();
        $kind = 'CASE s.kind';
        foreach (['membership', 'package', 'wallet'] as $k) {
            $kind .= ' WHEN '.DB::getPdo()->quote($k).' THEN '.DB::getPdo()->quote((string) __('beauty::rc.kinds.'.$k));
        }
        $kind .= ' ELSE s.kind END';

        return DB::query()->fromSub($by, 's')
            ->leftJoin('branches as b', fn ($j) => $j->on('b.id', '=', 's.branch_id')->where('b.company_id', '=', $f['company_id']))
            ->selectRaw($branch.' AS branch_name')
            ->selectRaw($kind.' AS kind_name')
            ->addSelect(['s.branch_id', 's.sales', 's.net', 's.vat', 's.total'])
            ->orderByRaw($branch)
            ->orderBy('s.kind');
    }

    /** @param array<string, mixed> $f */
    private static function commissionQuery(array $f): Builder
    {
        $by = DB::table('bw_commission_lines as l')
            ->where('l.company_id', $f['company_id'])
            ->tap(ReportEngine::branchWall($f, 'l.branch_id'))
            ->whereBetween('l.period', [substr((string) $f['from'], 0, 7), substr((string) $f['to'], 0, 7)])
            // ⓘ চেয়ার-ভাড়া পাওনা, কমিশন নয়
            ->where('l.source', '<>', 'rent')
            ->groupBy('l.professional_id', 'l.period')
            ->selectRaw('l.professional_id, l.period')
            ->selectRaw("COALESCE(SUM(CASE WHEN l.state IN ('open', 'approved', 'paid') THEN l.amount ELSE 0 END), 0) AS earned")
            ->selectRaw("COALESCE(SUM(CASE WHEN l.state IN ('approved', 'paid') THEN l.amount ELSE 0 END), 0) AS approved")
            ->selectRaw("COALESCE(SUM(CASE WHEN l.state = 'paid' THEN l.amount ELSE 0 END), 0) AS paid");

        return DB::query()->fromSub($by, 's')
            ->leftJoin('bw_professionals as p', fn ($j) => $j->on('p.id', '=', 's.professional_id')->where('p.company_id', '=', $f['company_id']))
            ->selectRaw('s.period, s.professional_id, p.display_name AS professional, s.earned, s.approved, s.paid')
            ->orderByDesc('s.period')
            ->orderBy('p.display_name');
    }

    /** @param array<string, mixed> $f */
    private static function brandQuery(array $f): Builder
    {
        $tz = (string) config('app.timezone');
        $from = CarbonImmutable::parse($f['from'].' 00:00:00', $tz)->utc()->toDateTimeString();
        $to = CarbonImmutable::parse($f['to'].' 23:59:59', $tz)->utc()->toDateTimeString();
        $company = $f['company_id'];

        // ⓘ শাখা ধরে আগে গোনা (দুই উৎস আলাদা উপ-প্রশ্নে — JOIN-এ সারি গুণ হয় না), তারপর শাখার ব্র্যান্ডে যোগ
        $bookings = DB::table('bw_appointments as a')
            ->where('a.company_id', $company)
            ->tap(ReportEngine::branchWall($f, 'a.branch_id'))
            ->whereBetween('a.starts_at', [$from, $to])
            ->where('a.state', '<>', BookingFlow::RESCHEDULED)
            ->groupBy('a.branch_id')
            ->selectRaw('a.branch_id')
            ->selectRaw('SUM(CASE WHEN a.state <> ? THEN 1 ELSE 0 END) AS booked', [BookingFlow::CANCELLED])
            ->selectRaw('SUM(CASE WHEN a.state IN (?, ?) THEN 1 ELSE 0 END) AS served', BeautyReports::SERVED)
            ->selectRaw('SUM(CASE WHEN a.state = ? THEN 1 ELSE 0 END) AS no_show', [BookingFlow::NO_SHOW])
            ->selectRaw('SUM(CASE WHEN a.state <> ? AND a.channel IN (?, ?, ?) THEN 1 ELSE 0 END) AS online', [BookingFlow::CANCELLED, ...BeautyReports::ONLINE]);
        $sales = DB::table('bw_prepaid_sales as p')
            ->where('p.company_id', $company)
            ->tap(ReportEngine::branchWall($f, 'p.branch_id'))
            ->whereBetween('p.created_at', [$f['from'].' 00:00:00', $f['to'].' 23:59:59'])
            ->groupBy('p.branch_id')
            ->selectRaw('p.branch_id, COUNT(*) AS n');
        $branches = DB::table('branches as br')
            ->where('br.company_id', $company)
            ->tap(ReportEngine::branchWall($f, 'br.id'))
            ->leftJoin('bw_branch_profiles as bp', fn ($j) => $j->on('bp.branch_id', '=', 'br.id')->where('bp.company_id', '=', $company))
            ->leftJoinSub($bookings, 'k', 'k.branch_id', '=', 'br.id')
            ->leftJoinSub($sales, 's', 's.branch_id', '=', 'br.id')
            ->whereRaw('(k.branch_id IS NOT NULL OR s.branch_id IS NOT NULL)')
            ->groupBy('bp.brand_id')
            ->selectRaw('bp.brand_id, COUNT(*) AS branches, COALESCE(SUM(k.booked), 0) AS booked, COALESCE(SUM(k.served), 0) AS served,'
                .' COALESCE(SUM(k.no_show), 0) AS no_show, COALESCE(SUM(k.online), 0) AS online, COALESCE(SUM(s.n), 0) AS prepaid_sales');

        $name = app()->getLocale() === 'bn' ? "COALESCE(NULLIF(bd.name_bn, ''), bd.name_en)" : 'bd.name_en';
        $brand = 'COALESCE('.$name.', '.DB::getPdo()->quote((string) __('beauty::rc.no_brand')).')';

        return DB::query()->fromSub($branches, 'x')
            ->leftJoin('bw_brands as bd', fn ($j) => $j->on('bd.id', '=', 'x.brand_id')->where('bd.company_id', '=', $company))
            ->selectRaw($brand.' AS brand_name')
            ->addSelect(['x.branches', 'x.booked', 'x.served', 'x.no_show', 'x.online', 'x.prepaid_sales'])
            ->selectRaw('CASE WHEN x.booked > 0 THEN ROUND(x.no_show * 100 / x.booked, 1) ELSE 0 END AS no_show_rate')
            ->orderByDesc('x.booked')
            ->orderByRaw($brand);
    }

    private static function branchName(): string
    {
        $name = app()->getLocale() === 'bn' ? "COALESCE(NULLIF(b.name_bn, ''), b.name_en)" : 'b.name_en';

        return 'COALESCE('.$name.', '.DB::getPdo()->quote((string) __('beauty::rc.no_branch')).')';
    }
}
