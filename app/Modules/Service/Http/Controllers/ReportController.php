<?php

declare(strict_types=1);

namespace App\Modules\Service\Http\Controllers;

use App\Core\Services\MenuBuilder;
use App\Core\Support\PhoneInput;
use App\Http\Controllers\Controller;
use App\Modules\Service\Services\ServiceReports;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Illuminate\Support\Carbon;
use Illuminate\View\View;

/**
 * ⭐ S5 — সার্ভিসের রিপোর্ট এক পাতায় ([[ServiceReports]]); সময়সীমা ডিফল্ট শেষ ৩০ দিন, সর্বোচ্চ ৩৬৬ দিন।
 */
class ReportController extends Controller implements HasMiddleware
{
    public function __construct(private readonly MenuBuilder $menu) {}

    public static function middleware(): array
    {
        return [new Middleware('can:service.report.view')];
    }

    public function __invoke(Request $request, ServiceReports $reports): View
    {
        $request->validate(['from' => ['nullable', 'date'], 'to' => ['nullable', 'date']]);
        $to = $request->filled('to') ? Carbon::parse(PhoneInput::moment($request->query('to')) ?? 'now')->endOfDay() : now()->endOfDay();
        $from = $request->filled('from') ? Carbon::parse(PhoneInput::moment($request->query('from')) ?? 'now')->startOfDay() : $to->copy()->subDays(29)->startOfDay();
        if ($from->greaterThan($to) || $from->diffInDays($to) > 366) {
            $from = $to->copy()->subDays(29)->startOfDay();
        }

        return view('service::report.index', [
            'menu' => $this->menu->forUser($request->user()),
            'from' => $from, 'to' => $to,
            'open' => $reports->openByStage(),
            'tat' => $reports->turnaround($from, $to),
            'techs' => $reports->technicians($from, $to),
            'money' => $reports->money($from, $to),
            'comeback' => $reports->comebackRate($from, $to),
            'ftf' => $reports->firstTimeFix($from, $to), // ⭐ ফাঁক ৭৫
            'variance' => $reports->partsVariance($from, $to), // ⭐ ফাঁক ৫০
            'comebacks' => $reports->comebackReasons($from, $to), // ⭐ ফাঁক ৭৪
            'faults' => $reports->faultCodes($from, $to), // ⭐ ফাঁক ৮০
            'flat' => $reports->flatRate($from, $to), // ⭐ ফাঁক ৯০
            'profit' => $reports->profit($from, $to), // ⭐ ফাঁক ১০৪
            'kpis' => $reports->benchKpis($from, $to), // ⭐ ফাঁক ৭৬
            'held' => $reports->held(), // ⭐ ফাঁক ৫২
            'demand' => $reports->partsDemand(), // ⭐ ফাঁক ৫৮
            'heard' => $reports->heardFrom($from, $to), // ⭐ ফাঁক ১৩৭
        ]);
    }
}
