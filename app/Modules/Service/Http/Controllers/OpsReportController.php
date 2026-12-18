<?php

declare(strict_types=1);

namespace App\Modules\Service\Http\Controllers;

use App\Core\Services\MenuBuilder;
use App\Http\Controllers\Controller;
use App\Modules\Service\Services\OpsReports;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Illuminate\View\View;

/** ⭐ সার্ভিসের দশম তালিকা — কাজ চালানোর রিপোর্ট ([[OpsReports]]) */
final class OpsReportController extends Controller implements HasMiddleware
{
    public function __construct(private readonly MenuBuilder $menu) {}

    public static function middleware(): array
    {
        return [
            new Middleware('can:service.report.view', only: ['aging', 'partsByModel']),
            new Middleware('can:viewAny,'.\App\Modules\Service\Models\FieldVisit::class, only: ['daySheet']),
        ];
    }

    /** ⭐ ফাঁক ২৪৬ — খোলা কাজের বয়স */
    public function aging(Request $request, OpsReports $reports): View
    {
        return view('service::report.aging', ['menu' => $this->menu->forUser($request->user()), 'aging' => $reports->aging()]);
    }

    /**
     * ⭐ ফাঁক ২৪৭ — টেকনিশিয়ানের দিনের কাগজ (ServiceTitan-এর "daily route sheet"): একটা দিনের ভিজিট, টেকনিশিয়ান ধরে সময়ের ক্রমে —
     *   সময়, কাজ, গ্রাহক, ফোন, ঠিকানা, উদ্দেশ্য; ছাপার মতো। মাঠের ব্যবস্থাপক সবারটা, বাকিরা কেবল নিজেরটা (বোর্ডের একই নিয়ম)।
     */
    public function daySheet(Request $request): View
    {
        $request->validate(['date' => ['nullable', 'date']]);
        $user = $request->user();
        $day = ($request->filled('date') ? \Illuminate\Support\Carbon::parse((string) $request->query('date')) : today())->startOfDay();
        $technicians = \App\Modules\Service\Models\Technician::query()->inViewedBranch()->with('user')->where('is_active', true)
            ->when(! $user->can('service.field.manage'), fn ($q) => $q->where('user_id', $user->id))
            ->get()->sortBy(fn ($t) => $t->name())->values();
        $visits = \App\Modules\Service\Models\FieldVisit::query()->with('job')->whereIn('technician_id', $technicians->pluck('id'))
            ->whereBetween('scheduled_at', [$day, $day->copy()->endOfDay()])
            ->whereNotIn('state', [\App\Modules\Service\Models\FieldVisit::CANCELLED])->orderBy('scheduled_at')->get()->groupBy('technician_id');

        return view('service::field.day-sheet', ['menu' => $this->menu->forUser($request->user()), 'day' => $day,
            'sheets' => $technicians->filter(fn ($t) => $visits->has($t->id))->map(fn ($t) => ['technician' => $t, 'visits' => $visits->get($t->id)])->values()]);
    }

    /** ⭐ ফাঁক ২৪৮ — মডেল ধরে যন্ত্রাংশের ব্যবহার */
    public function partsByModel(Request $request, OpsReports $reports): View
    {
        [$from, $to] = KpiController::span($request);

        return view('service::report.parts-by-model', ['menu' => $this->menu->forUser($request->user()), 'from' => $from, 'to' => $to,
            'usage' => $reports->partsByModel($from, $to)]);
    }
}
