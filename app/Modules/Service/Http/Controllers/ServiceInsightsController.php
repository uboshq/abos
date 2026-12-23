<?php

declare(strict_types=1);

namespace App\Modules\Service\Http\Controllers;

use App\Core\Services\MenuBuilder;
use App\Core\Support\PhoneInput;
use App\Http\Controllers\Controller;
use App\Modules\Service\Services\ServiceInsights;
use App\Modules\Service\Services\ServiceReports;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Illuminate\Support\Carbon;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/**
 * ⭐ সার্ভিসের পঞ্চম ফাঁকের তালিকা — "আরও রিপোর্ট" ([[ServiceInsights]]): সময়কাল ডিফল্ট শেষ ৩০ দিন; অনুমতি service.report.view।
 */
final class ServiceInsightsController extends Controller implements HasMiddleware
{
    public function __construct(private readonly MenuBuilder $menu) {}

    public static function middleware(): array
    {
        return [new Middleware('can:service.report.view')];
    }

    public function __invoke(Request $request, ServiceInsights $insights, ServiceReports $reports): View
    {
        $request->validate(['from' => ['nullable', 'date'], 'to' => ['nullable', 'date', 'after_or_equal:from']]);
        $to = $request->filled('to') ? Carbon::parse(PhoneInput::moment($request->query('to')) ?? 'now')->endOfDay() : now()->endOfDay();
        $from = $request->filled('from') ? Carbon::parse(PhoneInput::moment($request->query('from')) ?? 'now')->startOfDay() : $to->copy()->subDays(29)->startOfDay();
        // ⓘ শুরু শেষের পরে নয়, আর এক বছরের বেশি নয় — বহু বছরের সব কাজ একসাথে তোলা নয় (abos-64)
        if ($from->gt($to) || $from->diffInDays($to) > 366) {
            throw ValidationException::withMessages(['from' => __('service::validation.insights_span')]);
        }

        return view('service::report.insights', [
            'menu' => $this->menu->forUser($request->user()),
            'from' => $from,
            'to' => $to,
            'sublets' => $insights->sublets($from, $to), // ⭐ ফাঁক ১৭৩
            'customers' => $insights->customers($from, $to), // ⭐ ফাঁক ১৭৪
            'loaners' => $insights->loaners($from, $to), // ⭐ ফাঁক ১৭৫
            'bookings' => $insights->bookings($from, $to), // ⭐ ফাঁক ১৭৬
            'estimates' => $insights->estimates($from, $to), // ⭐ ফাঁক ১৭৭
            'brands' => $reports->profit($from, $to)['brands'], // ⭐ ফাঁক ১৭৮
            'heat' => $insights->intakeHeat($from, $to), // ⭐ ফাঁক ১৭৯
            'contracts' => $insights->contracts($from, $to), // ⭐ ফাঁক ১৮০
            'liability' => $insights->packageLiability(), // ⭐ ফাঁক ১৮১
            'warranty' => $insights->warrantyCost($from, $to), // ⭐ ফাঁক ১৮২
            'skills' => $insights->skills(), // ⭐ ফাঁক ১৮৩
            'lost' => $insights->lost($from, $to), // ⭐ ফাঁক ১৮৫
            'stops' => $insights->clockStops($from, $to), // ⭐ ফাঁক ১৮৮
        ]);
    }
}
