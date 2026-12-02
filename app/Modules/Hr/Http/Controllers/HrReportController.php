<?php

declare(strict_types=1);

namespace App\Modules\Hr\Http\Controllers;

use App\Core\Engines\Report\ReportEngine;
use App\Core\Services\MenuBuilder;
use App\Http\Controllers\Controller;
use App\Models\Branch;
use App\Modules\Hr\Reports\HrReports;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * মানবসম্পদের রিপোর্টের দরজা — হিসাবের পর্দার ভিউ দিয়েই ([[\App\Modules\Customer\Http\Controllers\CustomerReportController]]-এর
 * একই ধাঁচ; বাকি রিপোর্টের তালিকা, ২ ডিসেম্বর ২০২৬)।
 *
 * ⓘ প্রতিটা রিপোর্টের চাবি আলাদা (ছুটি, বেতন, কর্মী), তাই দরজা রিপোর্টের নিজের ঘোষণাই জিজ্ঞেস করে ([[ReportDefinition::allows()]]) —
 * সূচি, ফোন আর দরজা একই উত্তর দেয় ([[\Tests\Feature\Architecture\EveryReportNamesTheKeyItsWebDoorAsksForTest]])।
 */
final class HrReportController extends Controller
{
    /** @var array<string, string> */
    private const SLUGS = [
        'leave-balance' => HrReports::LEAVE_BALANCE,
        'payroll-cost' => HrReports::PAYROLL_COST,
        'headcount' => HrReports::HEADCOUNT,
    ];

    public function __construct(
        private readonly ReportEngine $reports,
        private readonly MenuBuilder $menu,
    ) {}

    public function show(Request $request, string $slug): View
    {
        $key = self::SLUGS[$slug] ?? null;
        $definition = $key !== null ? $this->reports->get($key) : null;

        // ⛔ চাবির প্রশ্ন আগে — অজানা ঠিকানাও চাবিহীনকে ৪০৩, ৪০৪ নয়
        abort_unless($definition !== null ? $definition->allows($request->user()) : (bool) $request->user()?->can('hr.employee.view'), 403);
        abort_unless($definition !== null, 404);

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
            'branches' => $definition->hasFilter('branch') ? Branch::query()->active()->orderBy('name_en')->get() : collect(),
            'accounts' => collect(),
            'partyTypes' => collect(),
        ]);
    }
}
