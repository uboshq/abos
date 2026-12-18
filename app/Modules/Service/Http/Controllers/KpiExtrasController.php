<?php

declare(strict_types=1);

namespace App\Modules\Service\Http\Controllers;

use App\Core\Services\MenuBuilder;
use App\Http\Controllers\Controller;
use App\Modules\Service\Services\KpiExtras;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * ⭐ সার্ভিসের ফাঁক ২২৭, ২২৯, ২৩০ — KPI-র CSV, ফেরা গ্রাহক, টেকনিশিয়ানের ব্যবহার ([[KpiExtras]])। সময়কাল KPI পাতার একই নিয়মে
 *   ([[KpiController::span()]])। হেডারের শাখা মানে।
 */
final class KpiExtrasController extends Controller implements HasMiddleware
{
    public function __construct(private readonly MenuBuilder $menu) {}

    public static function middleware(): array
    {
        return [new Middleware('can:service.report.view')];
    }

    /** ⭐ ফাঁক ২২৭ — এক সারি এক KPI: নাম, এখন, আগে, বদল; Excel খোলে (UTF-8 BOM); রপ্তানির খাতায় লেখা */
    public function csv(Request $request, KpiExtras $extras): StreamedResponse
    {
        [$from, $to] = KpiController::span($request);
        $rows = $extras->csvRows($from, $to);
        app(\App\Core\Services\ExportJournal::class)->wrote(count($rows));
        // ⓘ = + - @ দিয়ে শুরু লেখা Excel-এ সূত্র হত (CSV injection) — আগে একটা ' বসে; কেবল সংখ্যা (যেমন -২.৫০) বাদে
        $safe = fn (string $v): string => preg_match('/^[=+\-@\t\r]/', ltrim($v, ' ')) === 1 && preg_match('/^-?[0-9.]+$/', $v) !== 1 ? "'".$v : $v;

        return response()->streamDownload(function () use ($rows, $safe, $from, $to): void {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF");
            fputcsv($out, [(string) __('service::kpix.csv_period', ['from' => $from->toDateString(), 'to' => $to->toDateString()])]);
            fputcsv($out, array_map(fn (string $k): string => (string) __('service::kpix.csv_col.'.$k), ['key', 'label', 'now', 'before', 'change']));
            foreach ($rows as $r) {
                fputcsv($out, array_map($safe, [$r['key'], $r['label'], $r['now'], $r['before'], $r['change']]));
            }
            fclose($out);
        }, 'service-kpi-'.$from->toDateString().'-'.$to->toDateString().'.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    /** ⭐ ফাঁক ২২৯ — ফেরা গ্রাহক */
    public function retention(Request $request, KpiExtras $extras): View
    {
        [$from, $to] = KpiController::span($request);

        return view('service::report.retention', ['menu' => $this->menu->forUser($request->user()), 'from' => $from, 'to' => $to,
            'ret' => $extras->returning($from, $to)]);
    }

    /** ⭐ ফাঁক ২৩০ — টেকনিশিয়ানের ব্যবহার, শেষ ১২ সপ্তাহ */
    public function utilisation(Request $request, KpiExtras $extras): View
    {
        return view('service::report.utilisation', ['menu' => $this->menu->forUser($request->user()), 'util' => $extras->utilisation(12)]);
    }
}
