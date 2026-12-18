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
            new Middleware('can:service.report.view', only: ['aging', 'partsByModel', 'lostVisits', 'overtime', 'travelClaims', 'overtimeCsv', 'repeatFailures', 'jobsByArea', 'hazards', 'availability']),
            new Middleware('can:service.job.view', only: ['skills']),
            new Middleware('can:viewAny,'.\App\Modules\Service\Models\FieldVisit::class, only: ['daySheet']),
            new Middleware('can:service.field.manage', only: ['handover']),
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
        $visits = \App\Modules\Service\Models\FieldVisit::query()->with(['job.equipment', 'technician'])->whereIn('technician_id', $technicians->pluck('id')) // ⭐ ফাঁক ৩৬৫ — যন্ত্রও
            ->whereBetween('scheduled_at', [$day, $day->copy()->endOfDay()])
            ->whereNotIn('state', [\App\Modules\Service\Models\FieldVisit::CANCELLED])
            ->orderByRaw('stop_no is null')->orderBy('stop_no')->orderBy('scheduled_at')->get()->groupBy('technician_id'); // ⭐ ফাঁক ২৭০ — পথের ক্রম আগে

        // ⭐ ফাঁক ৩৩১ — সহকারী হিসেবে যাওয়া ভিজিটও তাঁর দিনের কাগজে (ফাঁক ৩২৯), প্রধানের নামসহ — আলাদা ঘরে, যোগফল আর ভ্যানের তালিকায় নয়
        $helping = \App\Modules\Service\Models\FieldVisit::query()->with(['job', 'technician.user'])->whereIn('helper_technician_id', $technicians->pluck('id'))
            ->whereBetween('scheduled_at', [$day, $day->copy()->endOfDay()])
            ->whereNotIn('state', [\App\Modules\Service\Models\FieldVisit::CANCELLED])
            ->orderBy('scheduled_at')->get()->groupBy('helper_technician_id');

        // ⭐ ফাঁক ৩০৮ — ভ্যানে তোলার তালিকা (ServiceTitan-এর "truck load list"): টেকনিশিয়ানের খোলা ভিজিটের কাজের দামের হিসাবে থাকা,
        //   এখনও না বসানো যন্ত্রাংশ (গ্রাহকের নিজের আনা বাদ), নাম ধরে যোগ
        $Q = \App\Modules\Service\Models\QuoteLine::class;
        $loads = $visits->map(function ($vs) use ($Q) {
            $jobIds = $vs->filter(fn ($v) => $v->isOpen())->pluck('job_card_id')->filter()->unique()->values()->all();

            return $jobIds === [] ? collect() : $Q::query()->whereIn('job_card_id', $jobIds)->where('kind', $Q::PART)
                ->where(fn ($q) => $q->whereNull('customer_supplied')->orWhere('customer_supplied', false))
                ->where(fn ($q) => $q->whereNull('used_qty')->orWhere('used_qty', 0))->get(['description', 'qty'])
                ->groupBy(fn ($l) => trim((string) $l->description))
                ->map(fn ($g, $name) => ['name' => $name, 'qty' => rtrim(rtrim((string) $g->reduce(fn (string $s, $l) => bcadd($s, (string) $l->qty, 4), '0'), '0'), '.')])
                ->sortKeys()->values();
        });

        return view('service::field.day-sheet', ['menu' => $this->menu->forUser($request->user()), 'day' => $day, 'loads' => $loads,
            'everyone' => $technicians->mapWithKeys(fn ($t) => [(int) $t->id => $t->name()])->all(),
            'sheets' => $technicians->filter(fn ($t) => $visits->has($t->id) || $helping->has($t->id))
                ->map(fn ($t) => ['technician' => $t, 'visits' => $visits->get($t->id, collect()), 'helping' => $helping->get($t->id, collect())])->values()]);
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

    /**
     * ⭐ ফাঁক ২৮০ — দিনের হাতবদল (ServiceTitan-এর "bulk reassign"): কেউ অসুস্থ হলে তার সেই দিনের যে ভিজিটে এখনও রওনা হয়নি,
     *   সব একসাথে আরেকজনের হাতে; দুজনই দেখার শাখার চালু টেকনিশিয়ান। নতুন জনকে একটা নোটিশ। রওনা দেওয়া/শেষ হওয়া ভিজিট থাকে।
     */
    public function handover(Request $request): \Illuminate\Http\RedirectResponse
    {
        $ids = \App\Modules\Service\Models\Technician::query()->inViewedBranch()->where('is_active', true)->pluck('id')->all();
        $data = $request->validate([
            'date' => ['required', 'date'],
            'from_technician_id' => ['required', 'integer', \Illuminate\Validation\Rule::in($ids)],
            'to_technician_id' => ['required', 'integer', 'different:from_technician_id', \Illuminate\Validation\Rule::in($ids)],
        ]);
        $day = \Illuminate\Support\Carbon::parse((string) $data['date'])->startOfDay();
        $moved = \Illuminate\Support\Facades\DB::transaction(function () use ($data, $day): int {
            $visits = \App\Modules\Service\Models\FieldVisit::query()->where('technician_id', (int) $data['from_technician_id'])
                ->where('state', \App\Modules\Service\Models\FieldVisit::PLANNED)->whereBetween('scheduled_at', [$day, $day->copy()->endOfDay()])
                ->lockForUpdate()->get();
            $visits->each(fn ($v) => $v->forceFill(['technician_id' => (int) $data['to_technician_id'], 'stop_no' => null])->save());

            return $visits->count();
        });
        $to = \App\Modules\Service\Models\Technician::query()->with('user')->find((int) $data['to_technician_id']);
        if ($moved > 0 && $to?->user !== null) {
            app(\App\Core\Services\NotificationService::class)->send($to->user, 'service.day_handover',
                __('service::notify.day_handover', ['n' => $moved, 'date' => $day->format('d/m/Y')]), null,
                route('service.field.day_sheet', ['date' => $day->toDateString()]), key: 'svc-handover:'.$data['from_technician_id'].':'.$to->id.':'.$day->toDateString());
        }

        return redirect()->route('service.field.day_sheet', ['date' => $day->toDateString()])->with('saved', __('service::message.day_handover_done', ['n' => $moved]));
    }

    /** ⭐ ফাঁক ২৮৩ — বাড়তি সময় */
    public function overtime(Request $request, OpsReports $reports): View
    {
        [$from, $to] = KpiController::span($request);

        return view('service::report.overtime', ['menu' => $this->menu->forUser($request->user()), 'from' => $from, 'to' => $to,
            'ot' => $reports->overtime($from, $to)]);
    }

    /**
     * ⭐ ফাঁক ২৮৭ — যাতায়াতের দাবির CSV (বেতনের জন্য; ServiceTitan-এর "mileage & expense export"): সময়ে শেষ হওয়া প্রতিটা ভিজিট —
     *   দিন, টেকনিশিয়ান, কাজ, মিনিট, কিমি, কিমি-ভাতা (`service.field.km_rate`, bcmath), পথের খরচ আর কী বাবদ। দেখার শাখার ভিজিট।
     */
    public function travelClaims(Request $request): \Symfony\Component\HttpFoundation\StreamedResponse
    {
        [$from, $to] = KpiController::span($request);
        $rate = (string) app(\App\Core\Services\SettingsService::class)->get('service.field.km_rate', '0');
        $rate = is_numeric($rate) && bccomp($rate, '0', 4) > 0 ? bcadd($rate, '0', 4) : '0';
        $FV = \App\Modules\Service\Models\FieldVisit::class;
        $query = \App\Core\Support\ViewedBranch::narrow($FV::query(), 'svc_field_visits.branch_id')->where('state', $FV::DONE)
            ->whereBetween('finished_at', [$from, $to])->where(fn ($q) => $q->whereNotNull('travel_minutes')->orWhereNotNull('trip_expense'))
            ->with(['technician.user', 'job'])->orderBy('technician_id')->orderBy('finished_at');
        app(\App\Core\Services\ExportJournal::class)->wrote((clone $query)->count());

        return $this->csv('travel-claims', ['day', 'technician', 'job', 'minutes', 'km', 'allowance', 'expense', 'expense_note'],
            fn () => $query->lazy(500)->map(fn ($v) => [$v->finished_at?->format('Y-m-d'), $v->technician?->name(), $v->job?->document_no, $v->travel_minutes,
                $v->travel_km, bcmul((string) ($v->travel_km ?? '0'), $rate, 2), $v->trip_expense === null ? null : bcadd((string) $v->trip_expense, '0', 2), $v->trip_expense_note]));
    }

    /** ⭐ ফাঁক ২৯০ — বাড়তি সময়ের CSV (বেতনের জন্য): দিন, টেকনিশিয়ান, কাজের মিনিট, বাড়তি মিনিট — রিপোর্টের একই হিসাব */
    public function overtimeCsv(Request $request, OpsReports $reports): \Symfony\Component\HttpFoundation\StreamedResponse
    {
        [$from, $to] = KpiController::span($request);
        $rows = $reports->overtime($from, $to)['rows'];
        app(\App\Core\Services\ExportJournal::class)->wrote($rows->count());

        return $this->csv('overtime', ['day', 'technician', 'worked', 'over'],
            fn () => $rows->map(fn (array $r) => [$r['day'], $r['technician'], $r['minutes'], $r['over']]));
    }

    /**
     * ⓘ CSV লেখা: Excel-এর বাংলার জন্য BOM, সূত্র-ঢোকানো আটকাতে ' আগে; শিরোনাম `service::field.ops_csv.*`
     *
     * @param  list<string>  $head
     * @param  \Closure(): iterable<int, array<int, mixed>>  $rows
     */
    private function csv(string $name, array $head, \Closure $rows): \Symfony\Component\HttpFoundation\StreamedResponse
    {
        $safe = fn (mixed $v): string => preg_match('/^[=+\-@\t\r]/', ltrim((string) $v, ' ')) === 1 ? "'".$v : (string) $v;

        return response()->streamDownload(function () use ($head, $rows, $safe): void {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF");
            fputcsv($out, array_map(fn (string $k): string => (string) __('service::field.ops_csv.'.$k), $head));
            foreach ($rows() as $r) {
                fputcsv($out, array_map($safe, $r));
            }
            fclose($out);
        }, $name.'-'.now()->format('Ymd').'.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    /** ⭐ ফাঁক ২৯২ — বারবার বিকল হওয়া যন্ত্র */
    public function repeatFailures(Request $request, OpsReports $reports): View
    {
        return view('service::report.repeat-failures', ['menu' => $this->menu->forUser($request->user()), 'report' => $reports->repeatFailures()]);
    }

    /** ⭐ ফাঁক ৩১৪ — এলাকা ধরে কাজ */
    public function jobsByArea(Request $request, OpsReports $reports): View
    {
        [$from, $to] = KpiController::span($request);

        return view('service::report.jobs-by-area', ['menu' => $this->menu->forUser($request->user()), 'from' => $from, 'to' => $to,
            'rows' => $reports->jobsByArea($from, $to)]);
    }

    /** ⭐ ফাঁক ৩৩২ — বিপদের খাতা */
    public function hazards(Request $request, OpsReports $reports): View
    {
        [$from, $to] = KpiController::span($request);

        return view('service::report.hazards', ['menu' => $this->menu->forUser($request->user()), 'from' => $from, 'to' => $to,
            'rows' => $reports->hazards($from, $to)]);
    }

    /** ⭐ ফাঁক ৩৪৮ — সপ্তাহের হাতে-সময়; ?week=YYYY-MM-DD (সেই সপ্তাহের সোমবার থেকে) */
    public function availability(Request $request, OpsReports $reports): View
    {
        $raw = (string) $request->query('week', '');
        $week = (preg_match('/^\d{4}-\d{2}-\d{2}$/', $raw) === 1 ? \Illuminate\Support\Carbon::parse($raw) : \Illuminate\Support\Carbon::today())->startOfWeek(\Carbon\CarbonInterface::MONDAY);

        return view('service::report.availability', ['menu' => $this->menu->forUser($request->user()), 'week' => $week,
            'rows' => $reports->availability($week)]);
    }
}
