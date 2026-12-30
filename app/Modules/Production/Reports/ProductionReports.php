<?php

declare(strict_types=1);

namespace App\Modules\Production\Reports;

use App\Core\Engines\Report\ReportColumn;
use App\Core\Engines\Report\ReportDefinition;
use App\Core\Engines\Report\ReportEngine;
use App\Modules\Production\Models\BomLine;
use App\Modules\Production\Models\ProductionJobWork;
use App\Modules\Production\Models\ProductionOrder;
use App\Modules\Production\Models\ProductionOrderMove;
use Illuminate\Contracts\Database\Query\Expression;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/**
 * ⭐ উৎপাদনের রিপোর্ট — রিপোর্ট সেন্টারে, মেনুতে নয় (প্রোডাকশন স্যুট, ২২ ডিসেম্বর ২০২৬):
 *   খরচের পার্থক্য (দাম/পরিমাণ/শ্রম-মেশিন) · কাঁচামালের অপচয় · কাজের জায়গার ঘণ্টা · আদেশের সময় (ছাড়া → বন্ধ) · বাইরে থাকা মাল।
 * ⓘ প্রতিটা কাঁচা কোয়েরি নিজের কোম্পানির নাম বলে; শাখা বাছলে আদেশের শাখায় ছাঁকে।
 */
final class ProductionReports
{
    public const VARIANCE = 'production.variance';

    public const MATERIAL_USE = 'production.material_use';

    public const WORK_CENTER_HOURS = 'production.work_center_hours';

    public const LEAD_TIME = 'production.lead_time';

    public const GOODS_OUT = 'production.goods_out';

    public const WIP_MONTH_END = 'production.wip_month_end';

    public const WORK_CENTER_LOG = 'production.work_center_log';

    /**
     * ⛔ দুই চাবি — রিপোর্ট আর দেখা (২৩ ডিসেম্বর ২০২৬): প্রতিটা আদেশের নম্বর আর টাকার অঙ্ক আদেশের পাতা খোলে, যা `production.view`
     *   চায়; কেবল রিপোর্টের চাবিতে পাঠক লিংকে ৪০৩ পেতেন ([[EveryReportFigureOpensItsSourceTest]])।
     */
    public const KEYS = ['production.report', 'production.view'];

    public static function registerAll(ReportEngine $engine): void
    {
        $engine->register(self::variance());
        $engine->register(self::materialUse());
        $engine->register(self::workCenterHours());
        $engine->register(self::leadTime());
        $engine->register(self::goodsOut());
        $engine->register(self::wipMonthEnd());
        $engine->register(self::workCenterLog());
    }

    /** বন্ধ আদেশ — আদর্শে কত ঢুকল আর পার্থক্য তিন ঘরে কত গেল (বন্ধের দিনে) */
    public static function variance(): ReportDefinition
    {
        return new ReportDefinition(
            key: self::VARIANCE,
            permission: self::KEYS,
            title: 'production::report.variance',
            filters: ['date_range', 'branch'],
            query: fn (array $f) => self::closedOrders($f)
                ->orderBy('o.closed_at')
                ->select(['o.id as order_id', 'o.document_no', self::productName(), 'o.made_qty'])
                ->selectRaw('o.received_cost as standard_cost')
                ->selectRaw('o.variance_price as variance_price')
                // ⓘ ব্যবহারের পার্থক্য (usage variance) টাকায় — কলামের নাম `_qty`-তে শেষ হলে পর্দা ওটাকে পরিমাণ ভাবত
                ->selectRaw('o.variance_qty as variance_usage')
                ->selectRaw('o.variance_conversion as variance_conversion')
                ->selectRaw('o.variance_price + o.variance_qty + o.variance_conversion as variance_total'),
            columns: [
                ['key' => 'document_no', 'label' => 'production::field.document_no', 'drill' => ['route' => 'production.order.show', 'params' => ['order' => 'order_id']]],
                ['key' => 'product_name', 'label' => 'production::field.product'],
                ['key' => 'made_qty', 'label' => 'production::field.made_qty', 'type' => ReportColumn::QUANTITY, 'total' => false],
                ['key' => 'standard_cost', 'label' => 'production::report.standard_cost', 'type' => ReportColumn::MONEY, 'permission' => 'inventory.cost.view', 'drill' => ['route' => 'production.order.show', 'params' => ['order' => 'order_id']]],
                ['key' => 'variance_price', 'label' => 'production::field.variance_price', 'type' => ReportColumn::MONEY, 'permission' => 'inventory.cost.view', 'drill' => ['route' => 'production.order.show', 'params' => ['order' => 'order_id']]],
                ['key' => 'variance_usage', 'label' => 'production::field.variance_qty', 'type' => ReportColumn::MONEY, 'permission' => 'inventory.cost.view', 'drill' => ['route' => 'production.order.show', 'params' => ['order' => 'order_id']]],
                ['key' => 'variance_conversion', 'label' => 'production::field.variance_conversion', 'type' => ReportColumn::MONEY, 'permission' => 'inventory.cost.view', 'drill' => ['route' => 'production.order.show', 'params' => ['order' => 'order_id']]],
                ['key' => 'variance_total', 'label' => 'production::report.variance_total', 'type' => ReportColumn::MONEY, 'permission' => 'inventory.cost.view', 'drill' => ['route' => 'production.order.show', 'params' => ['order' => 'order_id']]],
            ],
        );
    }

    /**
     * কাঁচামালের অপচয় — বন্ধ আদেশে যতটা তৈরি হলো তার জন্য BOM যত বলে (অপচয়ের % সহ) বনাম আসলে যত গেল (দেওয়া − ফেরত)।
     * ⓘ বাড়তিটাই অপচয়; ঋণাত্মক মানে BOM-এর চেয়ে কম লেগেছে — লুকানো নয়।
     */
    public static function materialUse(): ReportDefinition
    {
        return new ReportDefinition(
            key: self::MATERIAL_USE,
            permission: self::KEYS,
            title: 'production::report.material_use',
            filters: ['date_range', 'branch'],
            groupBy: 'material_id',
            query: function (array $f): Builder {
                $company = (int) $f['company_id'];

                $used = DB::table('prd_order_moves as mv')
                    ->join('prd_orders as uo', 'uo.id', '=', 'mv.order_id')
                    ->where('uo.company_id', $company)
                    ->whereIn('mv.kind', [ProductionOrderMove::ISSUE, ProductionOrderMove::RETURN])
                    ->groupBy('mv.order_id', 'mv.product_id')
                    ->select(['mv.order_id', 'mv.product_id'])
                    ->selectRaw("SUM(CASE WHEN mv.kind = '".ProductionOrderMove::RETURN."' THEN -mv.qty ELSE mv.qty END) as actual_qty");

                return self::closedOrders($f)
                    ->join('prd_boms as b', 'b.id', '=', 'o.bom_id')
                    ->join('prd_bom_lines as bl', fn ($j) => $j->on('bl.bom_id', '=', 'b.id')->where('bl.kind', BomLine::INPUT))
                    ->join('inv_products as m', 'm.id', '=', 'bl.product_id')
                    ->leftJoinSub($used, 'u', fn ($j) => $j->on('u.order_id', '=', 'o.id')->on('u.product_id', '=', 'bl.product_id'))
                    // ⭐ বিকল্প যা গেছে তা মূল কাঁচামালের এককে — নাহলে বিকল্প দেওয়া আদেশে মূলটা "কম লেগেছে" দেখাত
                    ->leftJoinSub($used, 'us', fn ($j) => $j->on('us.order_id', '=', 'o.id')->on('us.product_id', '=', 'bl.substitute_product_id'))
                    ->groupBy('bl.product_id', 'm.code', 'm.name_en', 'm.name_bn')
                    ->orderBy('m.code')
                    ->select(['bl.product_id as material_id', self::productName('m', 'material_name')])
                    ->selectRaw('SUM(bl.qty * (1 + bl.scrap_percent / 100) * o.made_qty / NULLIF(b.yield_qty, 0)) as standard_qty')
                    ->selectRaw('SUM(COALESCE(u.actual_qty, 0) + COALESCE(us.actual_qty, 0) / COALESCE(NULLIF(bl.substitute_ratio, 0), 1)) as actual_qty')
                    ->selectRaw('SUM(COALESCE(u.actual_qty, 0) + COALESCE(us.actual_qty, 0) / COALESCE(NULLIF(bl.substitute_ratio, 0), 1)) - SUM(bl.qty * (1 + bl.scrap_percent / 100) * o.made_qty / NULLIF(b.yield_qty, 0)) as excess_qty')
                    ->selectRaw('ROUND((SUM(COALESCE(u.actual_qty, 0) + COALESCE(us.actual_qty, 0) / COALESCE(NULLIF(bl.substitute_ratio, 0), 1)) - SUM(bl.qty * (1 + bl.scrap_percent / 100) * o.made_qty / NULLIF(b.yield_qty, 0)))'
                        .' / NULLIF(SUM(bl.qty * (1 + bl.scrap_percent / 100) * o.made_qty / NULLIF(b.yield_qty, 0)), 0) * 100, 2) as excess_pct');
            },
            columns: [
                ['key' => 'material_name', 'label' => 'production::report.material'],
                ['key' => 'standard_qty', 'label' => 'production::report.standard_qty', 'type' => ReportColumn::QUANTITY, 'total' => false],
                ['key' => 'actual_qty', 'label' => 'production::report.actual_qty', 'type' => ReportColumn::QUANTITY, 'total' => false],
                ['key' => 'excess_qty', 'label' => 'production::report.excess_qty', 'type' => ReportColumn::QUANTITY, 'total' => false],
                ['key' => 'excess_pct', 'label' => 'production::report.excess_pct', 'type' => ReportColumn::PERCENT, 'total' => false],
            ],
        );
    }

    /** কাজের জায়গার ঘণ্টা — লেখা সময় (তারিখে), কত আদেশে, শ্রম আর মেশিনের খরচ */
    public static function workCenterHours(): ReportDefinition
    {
        return new ReportDefinition(
            key: self::WORK_CENTER_HOURS,
            permission: self::KEYS,
            title: 'production::report.work_center_hours',
            filters: ['date_range', 'branch'],
            groupBy: 'work_center_id',
            query: function (array $f): Builder {
                $company = (int) $f['company_id'];
                $name = app()->getLocale() === 'bn' ? "COALESCE(NULLIF(wc.name_bn, ''), wc.name_en)" : 'wc.name_en';

                return DB::table('prd_order_times as t')
                    ->join('prd_orders as o', 'o.id', '=', 't.order_id')
                    ->join('prd_work_centers as wc', 'wc.id', '=', 't.work_center_id')
                    ->where('o.company_id', $company)
                    ->where('wc.company_id', $company)
                    ->whereBetween('t.logged_on', [$f['from'], $f['to']])
                    ->tap(ReportEngine::branchWall($f, 'o.branch_id'))
                    ->groupBy('t.work_center_id', 'wc.code', 'wc.name_en', 'wc.name_bn')
                    ->orderBy('wc.code')
                    ->select(['t.work_center_id as work_center_id', DB::raw("CONCAT(wc.code, ' - ', {$name}) as work_center_name")])
                    ->selectRaw('COUNT(DISTINCT t.order_id) as orders')
                    ->selectRaw('ROUND(SUM(t.minutes) / 60, 2) as hours')
                    ->selectRaw('SUM(t.labour_cost) as labour_cost')
                    ->selectRaw('SUM(t.machine_cost) as machine_cost');
            },
            columns: [
                ['key' => 'work_center_name', 'label' => 'production::field.work_center'],
                ['key' => 'orders', 'label' => 'production::report.orders', 'type' => ReportColumn::QUANTITY],
                ['key' => 'hours', 'label' => 'production::report.hours', 'type' => ReportColumn::QUANTITY],
                ['key' => 'labour_cost', 'label' => 'production::report.labour_cost', 'type' => ReportColumn::MONEY, 'permission' => 'inventory.cost.view', 'drill' => self::logDrill()],
                ['key' => 'machine_cost', 'label' => 'production::report.machine_cost', 'type' => ReportColumn::MONEY, 'permission' => 'inventory.cost.view', 'drill' => self::logDrill()],
            ],
        );
    }

    /** আদেশের সময় — ছাড়া থেকে বন্ধ কত দিন (বন্ধের দিনে); ছাড়ার মুহূর্ত না থাকলে পরিকল্পনার তারিখ থেকে */
    public static function leadTime(): ReportDefinition
    {
        return new ReportDefinition(
            key: self::LEAD_TIME,
            permission: self::KEYS,
            title: 'production::report.lead_time',
            filters: ['date_range', 'branch'],
            query: fn (array $f) => self::closedOrders($f)
                ->orderBy('o.closed_at')
                ->select(['o.id as order_id', 'o.document_no', self::productName(), 'o.planned_qty', 'o.made_qty'])
                ->selectRaw('DATE(COALESCE(o.released_at, o.planned_on)) as released_on')
                ->selectRaw('DATE(o.closed_at) as closed_on')
                ->selectRaw('DATEDIFF(o.closed_at, COALESCE(o.released_at, o.planned_on)) as days'),
            columns: [
                ['key' => 'document_no', 'label' => 'production::field.document_no', 'drill' => ['route' => 'production.order.show', 'params' => ['order' => 'order_id']]],
                ['key' => 'product_name', 'label' => 'production::field.product'],
                ['key' => 'planned_qty', 'label' => 'production::field.planned_qty', 'type' => ReportColumn::QUANTITY, 'total' => false],
                ['key' => 'made_qty', 'label' => 'production::field.made_qty', 'type' => ReportColumn::QUANTITY, 'total' => false],
                ['key' => 'released_on', 'label' => 'production::report.released_on', 'type' => ReportColumn::DATE],
                ['key' => 'closed_on', 'label' => 'production::report.closed_on', 'type' => ReportColumn::DATE],
                ['key' => 'days', 'label' => 'production::report.days', 'type' => ReportColumn::QUANTITY, 'total' => false],
            ],
        );
    }

    /** বাইরে থাকা মাল — দিনের শেষে কোন কারিগরের কাছে কোন আদেশের মাল, কত দিন ধরে */
    public static function goodsOut(): ReportDefinition
    {
        return new ReportDefinition(
            key: self::GOODS_OUT,
            permission: self::KEYS,
            title: 'production::report.goods_out',
            filters: ['date_range', 'branch'],
            asOfDate: true,
            query: function (array $f): Builder {
                $company = (int) $f['company_id'];
                $to = (string) $f['to'];
                $name = app()->getLocale() === 'bn' ? "COALESCE(NULLIF(wc.name_bn, ''), wc.name_en)" : 'wc.name_en';

                return DB::table('prd_job_works as j')
                    ->join('prd_orders as o', 'o.id', '=', 'j.order_id')
                    ->join('prd_work_centers as wc', 'wc.id', '=', 'j.work_center_id')
                    ->join('inv_products as p', 'p.id', '=', 'o.product_id')
                    ->where('o.company_id', $company)
                    ->where('j.sent_on', '<=', $to)
                    ->where(fn (Builder $q) => $q->where('j.status', ProductionJobWork::SENT)->orWhere('j.returned_on', '>', $to))
                    ->tap(ReportEngine::branchWall($f, 'o.branch_id'))
                    ->orderBy('j.sent_on')
                    ->select(['o.id as order_id', 'o.document_no', self::productName(), 'j.sent_on', 'j.sent_note',
                        DB::raw("CONCAT(wc.code, ' - ', {$name}) as job_worker")])
                    ->selectRaw('DATEDIFF(?, j.sent_on) as days', [$to]);
            },
            columns: [
                ['key' => 'job_worker', 'label' => 'production::field.job_worker'],
                ['key' => 'document_no', 'label' => 'production::field.document_no', 'drill' => ['route' => 'production.order.show', 'params' => ['order' => 'order_id']]],
                ['key' => 'product_name', 'label' => 'production::field.product'],
                ['key' => 'sent_on', 'label' => 'production::field.sent_on', 'type' => ReportColumn::DATE],
                ['key' => 'sent_note', 'label' => 'production::field.sent_note'],
                ['key' => 'days', 'label' => 'production::report.days', 'type' => ReportColumn::QUANTITY, 'total' => false],
            ],
        );
    }

    /**
     * ⭐ মাসশেষের চলতি কাজ (WIP) — প্রোডাকশন স্যুট দ্বিতীয় ভাগ, ২৩ ডিসেম্বর ২০২৬ (SAP-এর WIP calculation KKAX / D365-এর
     *   "WIP at period end"): বাছা দিনের শেষে যে আদেশ তখনো বন্ধ হয়নি, তাতে কত টাকা আটকে — সেদিন পর্যন্ত দেওয়া কাঁচামাল (− ফেরত)
     *   + লেখা শ্রম-মেশিন + বাইরের কারিগরের বিল − তৈরি মাল আর সহ-পণ্যের গ্রহণ।
     * ⓘ খাতার চলতি কাজের হিসাবও ঠিক এই চলাচলগুলোতেই নড়ে ([[ProductionOrders::post()]]), তাই রিপোর্টের মোট = সেদিন খাতায় এই
     *   আদেশগুলোর চলতি কাজ — মাস বন্ধের মিলানো ([[TheMonthEndWipReportMatchesTheBooksTest]])। পরে বন্ধ হওয়া আদেশ সেদিন খোলা ধরা হয়।
     * ⓘ রিপোর্টের দুই চাবি — রিপোর্ট আর দেখা: প্রতিটা অঙ্ক আদেশের পাতা খোলে, যা `production.view` চায়।
     */
    public static function wipMonthEnd(): ReportDefinition
    {
        $drill = ['route' => 'production.order.show', 'params' => ['order' => 'order_id']];

        return new ReportDefinition(
            key: self::WIP_MONTH_END,
            permission: self::KEYS,
            title: 'production::report.wip_month_end',
            filters: ['date_range', 'branch'],
            asOfDate: true,
            query: function (array $f): Builder {
                $company = (int) $f['company_id'];
                $to = (string) $f['to'];

                $moves = DB::table('prd_order_moves as mv')
                    ->join('prd_orders as mo', 'mo.id', '=', 'mv.order_id')
                    ->where('mo.company_id', $company)
                    ->where('mv.moved_on', '<=', $to)
                    ->groupBy('mv.order_id')
                    ->select('mv.order_id')
                    ->selectRaw("SUM(CASE WHEN mv.kind = '".ProductionOrderMove::ISSUE."' THEN mv.cost WHEN mv.kind = '".ProductionOrderMove::RETURN."' THEN -mv.cost ELSE 0 END) as material_in")
                    ->selectRaw("SUM(CASE WHEN mv.kind IN ('".ProductionOrderMove::OUTPUT."', '".ProductionOrderMove::BY_PRODUCT."') THEN mv.cost ELSE 0 END) as received");
                $times = DB::table('prd_order_times as t')
                    ->join('prd_orders as tor', 'tor.id', '=', 't.order_id')
                    ->where('tor.company_id', $company)
                    ->where('t.logged_on', '<=', $to)
                    ->groupBy('t.order_id')
                    ->select('t.order_id')
                    ->selectRaw('SUM(t.labour_cost + t.machine_cost) as conversion');
                $jobs = DB::table('prd_job_works as j')
                    ->join('prd_orders as jo', 'jo.id', '=', 'j.order_id')
                    ->where('jo.company_id', $company)
                    ->where('j.status', ProductionJobWork::RETURNED)
                    ->where('j.returned_on', '<=', $to)
                    ->groupBy('j.order_id')
                    ->select('j.order_id')
                    ->selectRaw('SUM(j.charge) as job_charge');

                $in = 'COALESCE(mv.material_in, 0)';
                $conv = 'COALESCE(tm.conversion, 0) + COALESCE(jw.job_charge, 0)';
                $out = 'COALESCE(mv.received, 0)';

                return DB::table('prd_orders as o')
                    ->join('inv_products as p', 'p.id', '=', 'o.product_id')
                    ->leftJoinSub($moves, 'mv', 'mv.order_id', '=', 'o.id')
                    ->leftJoinSub($times, 'tm', 'tm.order_id', '=', 'o.id')
                    ->leftJoinSub($jobs, 'jw', 'jw.order_id', '=', 'o.id')
                    ->where('o.company_id', $company)
                    ->whereIn('o.status', [ProductionOrder::RELEASED, ProductionOrder::IN_PROGRESS, ProductionOrder::DONE, ProductionOrder::CLOSED])
                    ->where(fn (Builder $q) => $q->whereNull('o.closed_at')->orWhere(DB::raw('DATE(o.closed_at)'), '>', $to))
                    ->where(fn (Builder $q) => $q->whereNotNull('mv.order_id')->orWhereNotNull('tm.order_id')->orWhereNotNull('jw.order_id'))
                    ->tap(ReportEngine::branchWall($f, 'o.branch_id'))
                    ->orderBy('o.document_no')
                    ->select(['o.id as order_id', 'o.document_no', self::productName(), 'o.planned_qty', 'o.made_qty'])
                    ->selectRaw("{$in} as material_in")
                    ->selectRaw("{$conv} as conversion")
                    ->selectRaw("{$out} as received")
                    ->selectRaw("{$in} + {$conv} - {$out} as wip");
            },
            columns: [
                ['key' => 'document_no', 'label' => 'production::field.document_no', 'drill' => $drill],
                ['key' => 'product_name', 'label' => 'production::field.product'],
                ['key' => 'planned_qty', 'label' => 'production::field.planned_qty', 'type' => ReportColumn::QUANTITY, 'total' => false],
                ['key' => 'made_qty', 'label' => 'production::field.made_qty', 'type' => ReportColumn::QUANTITY, 'total' => false],
                ['key' => 'material_in', 'label' => 'production::report.wip_material_in', 'type' => ReportColumn::MONEY, 'permission' => 'inventory.cost.view', 'drill' => $drill],
                ['key' => 'conversion', 'label' => 'production::report.wip_conversion', 'type' => ReportColumn::MONEY, 'permission' => 'inventory.cost.view', 'drill' => $drill],
                ['key' => 'received', 'label' => 'production::report.wip_received', 'type' => ReportColumn::MONEY, 'permission' => 'inventory.cost.view', 'drill' => $drill],
                ['key' => 'wip', 'label' => 'production::report.wip_balance', 'type' => ReportColumn::MONEY, 'permission' => 'inventory.cost.view', 'drill' => $drill],
            ],
        );
    }

    /**
     * ⭐ কাজের জায়গার সময়ের খাতা — প্রতিটা লেখা সময় এক সারি: দিন, আদেশ, ধাপ, মিনিট, শ্রম আর মেশিনের খরচ। ঘণ্টার রিপোর্টের
     *   টাকার অঙ্কে চাপলে এটাই খোলে, সেই কাজের জায়গায় ছাঁকা (২৩ ডিসেম্বর ২০২৬; অঙ্ক কোথা থেকে এল)।
     */
    public static function workCenterLog(): ReportDefinition
    {
        $drill = ['route' => 'production.order.show', 'params' => ['order' => 'order_id']];

        return new ReportDefinition(
            key: self::WORK_CENTER_LOG,
            permission: self::KEYS,
            title: 'production::report.work_center_log',
            filters: ['date_range', 'branch', 'work_center_id'],
            query: function (array $f): Builder {
                $company = (int) $f['company_id'];
                $name = app()->getLocale() === 'bn' ? "COALESCE(NULLIF(wc.name_bn, ''), wc.name_en)" : 'wc.name_en';

                return DB::table('prd_order_times as t')
                    ->join('prd_orders as o', 'o.id', '=', 't.order_id')
                    ->join('prd_work_centers as wc', 'wc.id', '=', 't.work_center_id')
                    ->where('o.company_id', $company)
                    ->where('wc.company_id', $company)
                    ->whereBetween('t.logged_on', [$f['from'], $f['to']])
                    ->when(is_numeric($f['work_center_id'] ?? null), fn (Builder $q) => $q->where('t.work_center_id', (int) $f['work_center_id']))
                    ->tap(ReportEngine::branchWall($f, 'o.branch_id'))
                    ->orderBy('t.logged_on')->orderBy('t.id')
                    ->select(['o.id as order_id', 'o.document_no', 't.logged_on', 't.step', DB::raw("CONCAT(wc.code, ' - ', {$name}) as work_center_name")])
                    ->selectRaw('t.minutes as minutes')
                    ->selectRaw('t.labour_cost as labour_cost')
                    ->selectRaw('t.machine_cost as machine_cost');
            },
            columns: [
                ['key' => 'logged_on', 'label' => 'production::report.logged_on', 'type' => ReportColumn::DATE],
                ['key' => 'document_no', 'label' => 'production::field.document_no', 'drill' => $drill],
                ['key' => 'work_center_name', 'label' => 'production::field.work_center'],
                ['key' => 'step', 'label' => 'production::field.step_name'],
                ['key' => 'minutes', 'label' => 'production::field.minutes', 'type' => ReportColumn::QUANTITY],
                ['key' => 'labour_cost', 'label' => 'production::report.labour_cost', 'type' => ReportColumn::MONEY, 'permission' => 'inventory.cost.view', 'drill' => $drill],
                ['key' => 'machine_cost', 'label' => 'production::report.machine_cost', 'type' => ReportColumn::MONEY, 'permission' => 'inventory.cost.view', 'drill' => $drill],
            ],
        );
    }

    /** @return array<string, mixed> ঘণ্টার রিপোর্টের টাকা → সেই কাজের জায়গার সময়ের খাতা, একই সময়সীমা আর শাখায় */
    private static function logDrill(): array
    {
        return ['route' => 'production.report.show', 'params' => ['slug' => '=work-center-log', 'from' => '@from', 'to' => '@to',
            'branch_id' => '@branch_id', 'work_center_id' => 'work_center_id']];
    }

    /** বন্ধ আদেশ, বন্ধের দিন বাছা সময়ে */
    private static function closedOrders(array $f): Builder
    {
        return DB::table('prd_orders as o')
            ->join('inv_products as p', 'p.id', '=', 'o.product_id')
            ->where('o.company_id', (int) $f['company_id'])
            ->where('o.status', ProductionOrder::CLOSED)
            ->whereBetween(DB::raw('DATE(o.closed_at)'), [$f['from'], $f['to']])
            ->tap(ReportEngine::branchWall($f, 'o.branch_id'));
    }

    private static function productName(string $alias = 'p', string $as = 'product_name'): Expression
    {
        $name = app()->getLocale() === 'bn' ? "COALESCE(NULLIF({$alias}.name_bn, ''), {$alias}.name_en)" : "{$alias}.name_en";

        return DB::raw("CONCAT({$alias}.code, ' - ', {$name}) as {$as}");
    }
}
