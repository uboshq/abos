<?php

declare(strict_types=1);

namespace App\Modules\Production\Http\Controllers;

use App\Core\Engines\Report\ReportEngine;
use App\Core\Services\MenuBuilder;
use App\Http\Controllers\Controller;
use App\Models\Branch;
use App\Modules\Production\Reports\ProductionReports;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * ⭐ উৎপাদনের রিপোর্টের দরজা — রিপোর্ট সেন্টার থেকে খোলে (প্রোডাকশন স্যুট, ২২ ডিসেম্বর ২০২৬)।
 * ⓘ পর্দাটা সবার এক (`accounts::report.show`); চাবি রুটে (`can:production.report`), সংজ্ঞাও একই চাবি বলে।
 */
class ProductionReportController extends Controller
{
    private const SLUGS = [
        'variance' => ProductionReports::VARIANCE,
        'material-use' => ProductionReports::MATERIAL_USE,
        'work-center-hours' => ProductionReports::WORK_CENTER_HOURS,
        'lead-time' => ProductionReports::LEAD_TIME,
        'goods-out' => ProductionReports::GOODS_OUT,
        'wip-month-end' => ProductionReports::WIP_MONTH_END,
        'work-center-log' => ProductionReports::WORK_CENTER_LOG,
    ];

    public function __construct(
        private readonly ReportEngine $reports,
        private readonly MenuBuilder $menu,
    ) {}

    public function show(Request $request, string $slug): View
    {
        abort_unless(isset(self::SLUGS[$slug]), 404);

        $key = self::SLUGS[$slug];
        $definition = $this->reports->get($key);

        $result = $this->reports->run(
            $key,
            $request->only($definition->requestKeys()),
            page: max(1, (int) $request->query('page', 1)),
            byBranch: true,
        );

        return view('accounts::report.show', [
            'menu' => $this->menu->forUser($request->user()),
            'slug' => $slug,
            'report' => $definition,
            'result' => $result,
            'branches' => $definition->hasFilter('branch')
                ? Branch::query()->active()->orderBy('name_en')->get()
                : collect(),
            'accounts' => collect(),
            'partyTypes' => collect(),
        ]);
    }
}
