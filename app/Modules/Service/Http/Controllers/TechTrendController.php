<?php

declare(strict_types=1);

namespace App\Modules\Service\Http\Controllers;

use App\Core\Services\MenuBuilder;
use App\Http\Controllers\Controller;
use App\Modules\Service\Services\ServiceReports;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * ⭐ সার্ভিসের ফাঁক ১৬৬ — টেকনিশিয়ানের মাসে মাসে KPI ([[ServiceReports::technicianMonths()]]): একটা মাপ বেছে
 *   টেকনিশিয়ান × মাসের ছক। অনুমতি service.report.view।
 */
final class TechTrendController extends Controller implements HasMiddleware
{
    public const METRICS = ['done', 'csat', 'comeback_rate', 'avg_minutes'];

    public function __construct(private readonly MenuBuilder $menu) {}

    public static function middleware(): array
    {
        return [new Middleware('can:service.report.view')];
    }

    public function __invoke(Request $request, ServiceReports $reports): View
    {
        $data = $request->validate([
            'months' => ['nullable', 'integer', 'min:2', 'max:12'],
            'metric' => ['nullable', Rule::in(self::METRICS)],
            'by' => ['nullable', Rule::in(['device_type', 'brand'])], // ⭐ ফাঁক ১৬৮
        ]);
        $months = (int) ($data['months'] ?? 6);

        return view('service::report.tech-trend', [
            'mix' => $reports->intakeMonths($months, ($data['by'] ?? 'device_type')), // ⭐ ফাঁক ১৬৮
            'by' => $data['by'] ?? 'device_type',
            'menu' => $this->menu->forUser($request->user()),
            'trend' => $reports->technicianMonths($months),
            'months' => $months,
            'metric' => $data['metric'] ?? 'done',
        ]);
    }
}
