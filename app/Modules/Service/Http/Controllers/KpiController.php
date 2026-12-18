<?php

declare(strict_types=1);

namespace App\Modules\Service\Http\Controllers;

use App\Core\Services\MenuBuilder;
use App\Http\Controllers\Controller;
use App\Modules\Service\Services\ServiceKpis;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Illuminate\Support\Carbon;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/**
 * ⭐ সার্ভিসের ফাঁক ২১৬ — KPI পাতা: এই সময়কাল বনাম আগের সমান সময়কাল ([[ServiceKpis]])। সময়কাল সর্বোচ্চ ৩৬৬ দিন।
 */
final class KpiController extends Controller implements HasMiddleware
{
    public function __construct(private readonly MenuBuilder $menu) {}

    public static function middleware(): array
    {
        return [new Middleware('can:service.report.view')];
    }

    /** @return array{0: Carbon, 1: Carbon} */
    public static function span(Request $request): array
    {
        $request->validate(['from' => ['nullable', 'date'], 'to' => ['nullable', 'date', 'after_or_equal:from']]);
        $to = $request->filled('to') ? Carbon::parse((string) $request->query('to'))->endOfDay() : now()->endOfDay();
        $from = $request->filled('from') ? Carbon::parse((string) $request->query('from'))->startOfDay() : $to->copy()->subDays(29)->startOfDay();
        if ($from->gt($to) || $from->diffInDays($to) > 366) {
            throw ValidationException::withMessages(['from' => __('service::validation.insights_span')]);
        }

        return [$from, $to];
    }

    public function __invoke(Request $request, ServiceKpis $kpis): View
    {
        [$from, $to] = self::span($request);

        return view('service::report.kpi', ['menu' => $this->menu->forUser($request->user()), 'from' => $from, 'to' => $to, 'kpi' => $kpi = $kpis->compare($from, $to),
            'techs' => $kpis->technicianScorecard($from, $to), // ⭐ ফাঁক ২১৭
            'quotes' => $kpis->quoteFunnel($from, $to), // ⭐ ফাঁক ২১৮
            'partsWait' => $kpis->partsWait($from, $to), // ⭐ ফাঁক ২১৯
            'firstResponse' => $kpis->firstResponse($from, $to), // ⭐ ফাঁক ২৩৫
            'variance' => $kpis->estimateVariance($from, $to), // ⭐ ফাঁক ২৩৯
            'sla' => $kpis->slaBreaches($from, $to), // ⭐ ফাঁক ২২০
            'backlog' => $kpis->backlogTrend(), // ⭐ ফাঁক ২২১
            'ticket' => $kpis->ticketMix($from, $to), // ⭐ ফাঁক ২২২
            'branches' => $kpis->branchComparison($from, $to), // ⭐ ফাঁক ২২৩
            'arrive' => $kpis->fieldOnTime($from, $to), // ⭐ ফাঁক ২২৪
            'travel' => $kpis->fieldTravel($from, $to), // ⭐ ফাঁক ২৪১
            'revisit' => $kpis->revisitRate($from, $to), // ⭐ ফাঁক ২৪২
            'duration' => $kpis->visitDuration($from, $to), // ⭐ ফাঁক ২৪৯
            'declines' => $kpis->declineReasons($from, $to), // ⭐ ফাঁক ২৬০
            'compliance' => $kpis->equipmentCompliance($from, $to), // ⭐ ফাঁক ২৭২
            'fleet' => $kpis->fleet(), // ⭐ ফাঁক ৩০৪
            'moves' => $kpis->rescheduleRate($from, $to), // ⭐ ফাঁক ৩১৬
            'safety' => $kpis->fieldSafety($from, $to), // ⭐ ফাঁক ৩৩৪
            'downtime' => $kpis->downtime($from, $to), // ⭐ ফাঁক ৩৪১
            'onSite' => $kpis->onSite($from, $to), // ⭐ ফাঁক ৩৬৪
            'targets' => $kpis->targets($kpi['now']), // ⭐ ফাঁক ২২৫
            'warranty' => $kpis->warrantyCost($from, $to)]); // ⭐ ফাঁক ২২৬
    }
}
