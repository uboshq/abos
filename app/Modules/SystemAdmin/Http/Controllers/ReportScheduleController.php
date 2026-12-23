<?php

declare(strict_types=1);

namespace App\Modules\SystemAdmin\Http\Controllers;

use App\Core\Engines\Report\ReportDefinition;
use App\Core\Engines\Report\ReportEngine;
use App\Core\Services\MenuBuilder;
use App\Core\Support\CompanyContext;
use App\Core\Support\PerPage;
use App\Core\Support\PhoneInput;
use App\Http\Controllers\Controller;
use App\Models\ReportRun;
use App\Models\ReportSchedule;
use App\Models\User;
use App\Modules\SystemAdmin\Services\ScheduleService;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Illuminate\Validation\Rule;

/**
 * নির্ধারিত রিপোর্টের সূচি — বানানো, বদলানো, থামানো।
 *
 * ফাইল তৈরি ও অনুমতির আসল কাজ ScheduleService ও ScheduledReportRunner-এ;
 * এই কন্ট্রোলার কেবল পর্দা আর ফর্ম।
 */
final class ReportScheduleController extends Controller implements HasMiddleware
{
    public function __construct(
        private readonly ScheduleService $schedules,
        private readonly ReportEngine $reports,
        private readonly MenuBuilder $menu,
    ) {}

    public static function middleware(): array
    {
        return [new Middleware('can:system_admin.reports.schedule')];
    }

    public function index(): View
    {
        $request = request();
        $titles = $this->reportTitles();
        $find = is_string($request->query('q')) ? mb_strtolower(trim(PhoneInput::text($request, 'q'))) : '';
        // ⓘ খোঁজা রিপোর্টের নামে (দেখানো নাম) আর চাবিতে
        $keys = $find === '' ? [] : array_keys(array_filter($titles, fn ($t, $k) => str_contains(mb_strtolower((string) $t.' '.$k), $find), ARRAY_FILTER_USE_BOTH));

        return view('system_admin::reports.index', [
            'menu' => $this->menu->forUser(request()->user()),
            // ⓘ সূচি জমে প্রতিষ্ঠান যত রিপোর্ট নির্ধারণ করে — পাতা ভাগ (EveryListScreenPaginatesTest-এর STILL_BEING_DONE থেকে সরানো, ২৩ নভেম্বর ২০২৬)
            // ⭐ পুরো বার — খোঁজা, কত দিন পরপর, অবস্থা, সাজানো (মালিক, ২৪ নভেম্বর ২০২৬)
            'schedules' => ReportSchedule::query()
                ->when($find !== '', fn ($q) => $q->where(fn ($w) => $w->whereIn('report_key', $keys)->orWhere('report_key', 'like', '%'.addcslashes($find, '%_\\').'%')))
                ->when(in_array($request->query('frequency'), ['daily', 'weekly', 'monthly'], true), fn ($q) => $q->where('frequency', $request->query('frequency')))
                ->when(in_array($request->query('state'), ['on', 'off'], true), fn ($q) => $q->where('is_active', $request->query('state') === 'on'))
                ->when($request->query('sort') === 'next', fn ($q) => $q->orderByRaw('next_run_at IS NULL')->orderBy('next_run_at'),
                    fn ($q) => $q->orderBy('created_at', $request->query('sort') === 'oldest' ? 'asc' : 'desc'))
                ->orderBy('id')
                ->paginate(PerPage::of())->withQueryString(),
            'runs' => ReportRun::query()->latest('ran_at')->limit(20)->get(),
            'reportTitles' => $titles,
        ]);
    }

    public function create(): View
    {
        return $this->form(new ReportSchedule([
            'format' => 'xlsx',
            'frequency' => 'daily',
            'at_time' => '08:00',
            'timezone' => config('app.timezone'),
        ]));
    }

    public function store(Request $request): RedirectResponse
    {
        $this->schedules->create($this->validated($request));

        return redirect()
            ->route('system_admin.reports.schedule.index')
            ->with('saved', __('system_admin::schedule.saved'));
    }

    public function edit(ReportSchedule $schedule): View
    {
        return $this->form($schedule);
    }

    public function update(Request $request, ReportSchedule $schedule): RedirectResponse
    {
        $this->schedules->update($schedule, $this->validated($request));

        return redirect()
            ->route('system_admin.reports.schedule.index')
            ->with('saved', __('system_admin::schedule.saved'));
    }

    /** চালু/বন্ধ — মোছা নয়। */
    public function toggle(ReportSchedule $schedule): RedirectResponse
    {
        $schedule->is_active
            ? $this->schedules->deactivate($schedule)
            : $this->schedules->activate($schedule);

        return back()->with('saved', __('system_admin::schedule.saved'));
    }

    private function form(ReportSchedule $schedule): View
    {
        return view('system_admin::reports.form', [
            'menu' => $this->menu->forUser(request()->user()),
            'schedule' => $schedule,
            'reportTitles' => $this->reportTitles(),
            /*
             * ⛔ চলতি কোম্পানির মানুষজনই — ৬ সেপ্টেম্বর ২০২৬।
             *
             * ⓘ এটা "রিপোর্টটা কাকে পাঠাব" তালিকা। ⚠️ ছাঁকনি ছাড়া এক
             * কোম্পানির রিপোর্ট **অন্য কোম্পানির লোককে** পাঠানোর জন্য
             * বেছে নেওয়া যেত — নাম ফাঁস নয়, **তথ্য পাচার**।
             */
            'users' => User::query()
                ->whereHas('companies', fn ($q) => $q->whereKey(CompanyContext::id()))
                ->where('is_active', true)->orderBy('name')->get(['id', 'name']),
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private function validated(Request $request): array
    {
        $data = $request->validate([
            'report_key' => ['required', 'string'],

            /*
             * ⛔ ছাঁকনি — পুনঃনিরীক্ষা, ৯ অক্টোবর ২০২৬। ⚠️ আগে এই তালিকায় ছিলই না, তাই
             * পাঠানো শাখা/খাত/তারিখ নীরবে ঝরে যেত, আর সূচি গোটা নাগালের রিপোর্ট পাঠাত।
             * ⓘ কেবল এক-একটা লেখা বা সংখ্যা; কোন চাবি চলবে তা রিপোর্টের ঘোষণা বলে (নিচে)।
             */
            'filters' => ['nullable', 'array'],
            'filters.*' => ['nullable', 'string', 'max:191'],
            'format' => ['required', 'string', 'in:csv,xlsx,json,pdf'],
            'frequency' => ['required', 'string', 'in:daily,weekly,monthly'],
            'at_time' => ['required', 'string'],
            'day_of_week' => ['nullable', 'integer', 'between:0,6'],
            'day_of_month' => ['nullable', 'integer', 'between:1,28'],
            'on_month_end' => ['nullable', 'boolean'],
            'timezone' => ['nullable', 'string', 'timezone'],
            'recipients' => ['nullable', 'array'],

            /*
             * ⛔ শুধু চলতি কোম্পানির মানুষ — ৭ সেপ্টেম্বর ২০২৬।
             *
             * ── ⚠️ কী ভাঙা ছিল ─────────────────────────────────────────
             * নিয়মটা ছিল `['integer']`, অর্থাৎ **যেকোনো আইডি**। ⓘ ৬
             * সেপ্টেম্বরে ড্রপডাউনটা ছেঁকে দেওয়া হয়েছিল, আর সেটাকেই
             * সারাই ধরে নেওয়া হয়েছিল।
             *
             * ⛔ কিন্তু **পর্দা ছাঁকা মানে অনুরোধ ছাঁকা নয়** — হাতে একটা
             * অনুরোধ বানিয়ে অন্য কোম্পানির যেকোনো ব্যবহারকারীকে প্রাপক
             * বসিয়ে দেওয়া যেত। ⚠️ আর ফলটা একটা নাম ফাঁস নয়, **পুরো
             * রিপোর্ট** — বিক্রি, বকেয়া, মজুদ — প্রতি সপ্তাহে, নিজে থেকে,
             * ইমেইলে।
             *
             * ⓘ তালিকা ছাঁকা ভুল ঠেকায়; দরজা পাহারা আক্রমণ ঠেকায়। দুইটাই
             * লাগে, আর এতদিন কেবল প্রথমটা ছিল।
             */
            'recipients.*' => ['integer',
                Rule::exists('company_user', 'user_id')
                    ->where('company_id', CompanyContext::id())
                    ->where('is_active', true)],
        ]);

        /*
         * ⓘ রিপোর্ট যে ছাঁকনি চেনে কেবল সেগুলো — অচেনা চাবি সূচিতে বসে থাকলে কেউ জানত না
         * কেন রিপোর্টটা অন্য রকম আসছে। ⓘ ঘরটা না এলে চাবিটাই থাকে না, যাতে সম্পাদনায় আগের
         * ছাঁকনি মুছে না যায় ([[ScheduleService::update()]])।
         */
        if (array_key_exists('filters', $data)) {
            $keys = in_array((string) $data['report_key'], $this->reports->keys(), true)
                ? $this->reports->get((string) $data['report_key'])->requestKeys()
                : [];

            $data['filters'] = array_filter(
                array_intersect_key($data['filters'] ?? [], array_flip($keys)),
                fn ($value) => $value !== null && $value !== '',
            );

            /*
             * ⭐ শুরুর তারিখ না দিলে সংরক্ষণের মুহূর্তের সময়কাল সূচিতে লেখা (১৭ অক্টোবর ২০২৬) — পরে রিপোর্টের ডিফল্ট বদলালেও
             * মেইলের ফাইল যেমন ছিল তেমনই থাকে ([[ReportDefinition::SCHEDULE_PERIOD]])।
             */
            if (in_array((string) $data['report_key'], $this->reports->keys(), true)
                && ! isset($data['filters']['from'])
                && $this->reports->get((string) $data['report_key'])->hasFilter('date_range')) {
                $data['filters'][ReportDefinition::SCHEDULE_PERIOD]
                    = $this->reports->get((string) $data['report_key'])->defaultPeriod;
            }
        }

        return $data;
    }

    /**
     * রিপোর্টের key => শিরোনাম — ড্রপডাউন ও তালিকার নামের জন্য।
     *
     * @return array<string, string>
     */
    private function reportTitles(): array
    {
        $titles = [];

        foreach ($this->reports->keys() as $key) {
            $titles[$key] = __($this->reports->get($key)->title);
        }

        asort($titles);

        return $titles;
    }
}
