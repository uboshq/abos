<?php

declare(strict_types=1);

namespace App\Modules\Beauty\Http\Controllers;

use App\Core\Engines\Report\ReportEngine;
use App\Core\Services\MenuBuilder;
use App\Http\Controllers\Controller;
use App\Models\Branch;
use App\Modules\Beauty\Reports\BeautyCenterReports;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\View\View;

/**
 * ⭐ বিউটির রিপোর্ট সেন্টারের দরজা ([[BeautyCenterReports]]) — পাতা, ছাপা, রপ্তানি, সূচি সবই রিপোর্ট সেন্টারের একই পাতা
 *   (`accounts::report.show`); চাবি প্রতিটা স্লাগের নিজের, রুট-গোষ্ঠীতে `beauty.view`।
 */
final class BeautyReportCenterController extends Controller implements HasMiddleware
{
    private const SLUGS = [
        'bookings' => ['key' => BeautyCenterReports::BOOKINGS, 'permission' => 'beauty.report.view'],
        'prepaid-sold' => ['key' => BeautyCenterReports::PREPAID_SOLD, 'permission' => 'beauty.report.view'],
        'commission' => ['key' => BeautyCenterReports::COMMISSION, 'permission' => 'beauty.commission.view'],
        'by-brand' => ['key' => BeautyCenterReports::BY_BRAND, 'permission' => 'beauty.report.view'],
        'batch-trace' => ['key' => BeautyCenterReports::BATCH_TRACE, 'permission' => 'beauty.report.view'],
        'walk-ins-lost' => ['key' => BeautyCenterReports::WALK_INS_LOST, 'permission' => 'beauty.report.view'],
    ];

    public function __construct(private readonly ReportEngine $reports, private readonly MenuBuilder $menu) {}

    public static function middleware(): array
    {
        return [];
    }

    public function show(Request $request, string $slug): View
    {
        abort_unless(isset(self::SLUGS[$slug]), 404);
        $this->authorize(self::SLUGS[$slug]['permission']);
        $key = self::SLUGS[$slug]['key'];
        $definition = $this->reports->get($key);

        return view('accounts::report.show', [
            'menu' => $this->menu->forUser($request->user()),
            'slug' => $slug,
            'report' => $definition,
            'result' => $this->reports->run($key, $request->only($definition->requestKeys()), page: max(1, (int) $request->query('page', 1)), byBranch: true),
            'branches' => $definition->hasFilter('branch') ? Branch::query()->active()->orderBy('name_en')->get() : collect(),
            'accounts' => collect(),
            'partyTypes' => collect(),
            // ⓘ বিউটির নিজের টেবিল — x-ui.table, সারিতে ⋮ (ডেমো অডিট, CO ২০ ডিসেম্বর ২০২৬); বাকি পাতা ভাগের
            'statementTable' => 'beauty::report.center-table',
        ]);
    }
}
