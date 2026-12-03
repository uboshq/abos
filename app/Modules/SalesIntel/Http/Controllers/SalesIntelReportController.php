<?php

declare(strict_types=1);

namespace App\Modules\SalesIntel\Http\Controllers;

use App\Core\Engines\Report\ReportEngine;
use App\Core\Services\MenuBuilder;
use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Illuminate\View\View;

/**
 * সেলস ইন্টেলিজেন্সের রিপোর্টের পাতা — ABOS-এর রিপোর্ট ইঞ্জিনের একই পাতা ([[accounts::report.show]]); নমুনা v3-এর পর্দা ১২।
 */
final class SalesIntelReportController extends Controller implements HasMiddleware
{
    public const SLUGS = [
        'daily-ims' => 'sales_intel.daily_ims',
        'delivery' => 'sales_intel.delivery',
        'lifting' => 'sales_intel.lifting',
        'distributor-summary' => 'sales_intel.distributor_summary',
        'incentive' => 'sales_intel.incentive',
        'collection' => 'sales_intel.collection',
        'sr-daily' => 'sales_intel.sr_daily',
        'by-area' => 'sales_intel.by_area',
        'by-region' => 'sales_intel.by_region',
        'by-division' => 'sales_intel.by_division',
        'budget' => 'sales_intel.budget',
        'by-month' => 'sales_intel.by_month',
        // ⓘ মেনুতে নেই — সারাংশের অঙ্ক থেকে খোলে (সেই সারির এন্ট্রি)
        'entries' => 'sales_intel.entries',
    ];

    public function __construct(
        private readonly ReportEngine $reports,
        private readonly MenuBuilder $menu,
    ) {}

    public static function middleware(): array
    {
        return [new Middleware('can:sales_intel.report')];
    }

    public function show(Request $request, string $slug): View
    {
        abort_unless(isset(self::SLUGS[$slug]), 404);

        $key = self::SLUGS[$slug];
        $definition = $this->reports->get($key);

        return view('accounts::report.show', [
            'menu' => $this->menu->forUser($request->user()),
            'slug' => $slug,
            'report' => $definition,
            'result' => $this->reports->run($key, $request->only($definition->requestKeys()), page: max(1, (int) $request->query('page', 1)), byBranch: true),
            'branches' => collect(),
            'accounts' => collect(),
            'partyTypes' => collect(),
            'notice' => __('sales_intel::report.notice'),
        ]);
    }
}
