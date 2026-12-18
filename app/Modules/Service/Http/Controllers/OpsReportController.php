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
            new Middleware('can:service.report.view', only: ['aging', 'partsByModel', 'lostVisits']),
            new Middleware('can:service.job.view', only: ['skills']),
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
            ->whereNotIn('state', [\App\Modules\Service\Models\FieldVisit::CANCELLED])
            ->orderByRaw('stop_no is null')->orderBy('stop_no')->orderBy('scheduled_at')->get()->groupBy('technician_id'); // ⭐ ফাঁক ২৭০ — পথের ক্রম আগে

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

    /**
     * ⭐ ফাঁক ২৫৬ — দক্ষতার ছক (ServiceTitan / Zoho FSM-এর "skills matrix"): দেখার শাখার চালু টেকনিশিয়ান × দক্ষতা — আছে, সনদ
     *   শিগগির শেষ (৩০ দিনের মধ্যে), শেষ হয়ে গেছে; প্রতিটা দক্ষতায় কয়জন কাজ পাওয়ার মতো (নিচের সারি)।
     */
    public function skills(Request $request): View
    {
        $techs = \App\Modules\Service\Models\Technician::query()->inViewedBranch()->with('user')->where('is_active', true)->get()
            ->sortBy(fn ($t) => $t->name())->values();
        $soon = today()->addDays(30);
        $cell = function ($t, string $skill) use ($soon): string {
            if (! in_array($skill, $t->skills ?? [], true)) {
                return 'none';
            }
            if ($t->skillExpired($skill)) {
                return 'expired';
            }
            $until = $t->skillUntil($skill);

            return $until !== null && $until->lte($soon) ? 'soon' : 'ok';
        };
        $grid = $techs->map(fn ($t) => ['technician' => $t, 'cells' => collect(\App\Modules\Service\Models\Technician::SKILLS)
            ->mapWithKeys(fn (string $s) => [$s => $cell($t, $s)])->all()]);

        return view('service::report.skills', ['menu' => $this->menu->forUser($request->user()), 'grid' => $grid,
            'able' => collect(\App\Modules\Service\Models\Technician::SKILLS)->mapWithKeys(fn (string $s) => [$s => $grid->filter(fn ($r) => in_array($r['cells'][$s], ['ok', 'soon'], true))->count()])->all()]);
    }

    /** ⭐ ফাঁক ২৭৪ — ব্যর্থ আর বাতিল ভিজিট */
    public function lostVisits(Request $request, OpsReports $reports): View
    {
        [$from, $to] = KpiController::span($request);

        return view('service::report.lost-visits', ['menu' => $this->menu->forUser($request->user()), 'from' => $from, 'to' => $to,
            'lost' => $reports->lostVisits($from, $to)]);
    }
}
