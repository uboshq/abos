<?php

declare(strict_types=1);

namespace App\Modules\Accounts\Http\Controllers;

use App\Core\Engines\Audit\AuditEngine;
use App\Core\Services\MenuBuilder;
use App\Core\Support\CompanyContext;
use App\Core\Support\PhoneInput;
use App\Http\Controllers\Controller;
use App\Models\FinancialYear;
use App\Models\PeriodLock;
use App\Modules\Accounts\Services\MonthEndChecklist;
use App\Modules\Accounts\Services\PostingBacklog;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Illuminate\Support\Carbon;
use Illuminate\View\View;

/**
 * মাস বন্ধ করা ও খোলা।
 *
 * ── কেন বছর সমাপনীর সাথে এক পর্দায় নয় ──────────────────────────────
 * বছর সমাপনী বছরে একবার ঘটে, আর তাতে খোলা জের পরের বছরে টানা হয়, নম্বর
 * সিরিজ রিসেট হয় — একটা বড় ঘটনা। মাস বন্ধ করা রোজকার শৃঙ্খলা: রিপোর্ট
 * পাঠানো হয়ে গেছে, তাই মাসটা আর নড়বে না। একই পর্দায় রাখলে মাসিক কাজটা
 * করতে গিয়ে কেউ বছরের বোতামে হাত দিতেন।
 *
 * ── খোলার অনুমতি আলাদা ──────────────────────────────────────────────
 * বন্ধ করা শৃঙ্খলা; খোলা একটা ব্যতিক্রম। যিনি রোজ মাস বন্ধ করেন তাঁর
 * হাতে খোলার ক্ষমতা থাকলে তালাটা আর তালা নয় — এক মুহূর্তের জন্য খুলে
 * এন্ট্রি বসিয়ে আবার বন্ধ করে দেওয়া যেত, আর কেউ জানত না।
 */
class PeriodLockController extends Controller implements HasMiddleware
{
    public function __construct(
        private readonly MenuBuilder $menu,
        private readonly AuditEngine $audit,
    ) {}

    public static function middleware(): array
    {
        return [
            new Middleware('can:accounts.period.close', only: ['index', 'close']),
            new Middleware('can:accounts.period.reopen', only: ['reopen']),
        ];
    }

    /**
     * ⛔ পাতা ভাগ নেই, ইচ্ছাকৃত — সারি বারোটা, আর বারোটাই থাকবে।
     *
     * তালিকাটা একটা অর্থবছরের মাসগুলো ([[monthsOf]]), তাই সর্বোচ্চ
     * বারো সারি। বছর বদলালে আবার বারোটা — জমে না।
     *
     * ⚠️ আর পুরো বছরটা একসাথে দেখতে পাওয়াই এই পর্দার কাজ: কোন মাস
     * তালাবদ্ধ আর কোনটা খোলা, সেটা পাশাপাশি না দেখলে বোঝাই যায় না
     * কোথায় ফাঁক রয়ে গেছে।
     *
     * কারণটা `EveryListScreenPaginatesTest`-এর ছাড়ের তালিকাতেও আছে।
     */
    public function index(Request $request): View
    {
        /*
         * ⭐ আগের অর্থবছরও (২৪ নভেম্বর ২০২৬) — আগে কেবল চলতি বছর আসত, তাই আগের বছরের বন্ধ মাস এই পাতা থেকে খোলাই যেত না।
         * ⓘ খোলা-বন্ধের নিয়ম একটাও বদলায়নি: পরের মাস বন্ধ থাকলে আগেরটা খোলে না, কারণ লাগে। না বাছলে আগের মতো চলতি বছর।
         */
        $years = FinancialYear::query()->where('starts_on', '<=', Carbon::today()->toDateString())->orderByDesc('starts_on')->get();
        $chosen = $request->query('fy');
        $year = (is_string($chosen) && ctype_digit($chosen) ? $years->firstWhere('id', (int) $chosen) : null)
            ?? FinancialYear::query()->where('is_current', true)->first()
            ?? FinancialYear::query()->orderByDesc('starts_on')->first();

        $state = in_array($request->query('state'), ['open', 'closed'], true) ? $request->query('state') : '';
        $term = is_string($request->query('q')) ? mb_strtolower(trim(PhoneInput::text($request, 'q'))) : '';
        $sort = $request->query('sort') === 'oldest' ? 'oldest' : 'recent';

        $months = array_values(array_filter($this->monthsOf($year), fn (array $m): bool => ($state === '' || ($state === 'closed') === ($m['lock'] !== null))
            && ($term === '' || str_contains(mb_strtolower($m['label'].' '.sprintf('%02d/%04d', $m['month'], $m['year']).' '.($m['lock']?->reason ?? '')), $term))));

        return view('accounts::period.index', [
            'menu' => $this->menu->forUser($request->user()),
            'year' => $year,
            'years' => $years,
            'months' => $sort === 'oldest' ? array_reverse($months) : $months,
        ]);
    }

    /**
     * অর্থবছরের মাসগুলো — আজ পর্যন্ত, ভবিষ্যতেরগুলো নয়।
     *
     * ভবিষ্যতের মাস বন্ধ করার কোনো অর্থ নেই: ওখানে এখনো কিছু ঘটেনি,
     * আর বন্ধ করলে কাল সকালেই কাজ থেমে যেত।
     *
     * @return list<array{year: int, month: int, label: string, lock: ?PeriodLock}>
     */
    private function monthsOf(?FinancialYear $year): array
    {
        if ($year === null) {
            return [];
        }

        $locks = PeriodLock::query()->get()
            ->keyBy(fn (PeriodLock $lock) => $lock->year.'-'.$lock->month);

        $cursor = Carbon::parse($year->starts_on)->startOfMonth();
        $last = Carbon::parse($year->ends_on)->startOfMonth();
        $today = Carbon::today()->startOfMonth();

        $months = [];

        while ($cursor->lte($last) && $cursor->lte($today)) {
            $months[] = [
                'year' => (int) $cursor->year,
                'month' => (int) $cursor->month,
                'label' => $cursor->locale(app()->getLocale())->isoFormat('MMMM YYYY'),
                'lock' => $locks->get($cursor->year.'-'.$cursor->month),
            ];

            $cursor->addMonth();
        }

        return array_reverse($months);
    }

    public function close(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'year' => ['required', 'integer', 'min:2000', 'max:2100'],
            'month' => ['required', 'integer', 'min:1', 'max:12'],
            'reason' => ['nullable', 'string', 'max:255'],
        ]);

        /*
         * চলতি মাস বন্ধ করা যায় না।
         *
         * বন্ধ করলে আজকের বিক্রিই থেমে যেত, আর প্রথম যিনি বিল কাটতে
         * যেতেন তিনি বুঝতেই পারতেন না কী হয়েছে।
         *
         * ⛔ সংখ্যায় এনে তুলনা — অডিট ম১৯, ১০ অক্টোবর ২০২৬ ([[TheCurrentMonthStaysOpenTest]])। ⓘ `integer` নিয়ম মান বদলায় না:
         * ফর্ম থেকে "2026" লেখা হয়েই আসে, আর `===` লেখা-বনাম-সংখ্যায় কখনো মেলে না — তাই চলতি মাসও বন্ধ হয়ে যেত।
         */
        $data['year'] = (int) $data['year'];
        $data['month'] = (int) $data['month'];

        if ($data['year'] === (int) now()->year && $data['month'] === (int) now()->month) {
            return back()->withErrors(['month' => __('accounts::validation.cannot_close_this_month')]);
        }

        /*
         * ⛔ ভবিষ্যতের মাস নয়, আর খোলা কাগজসহ মাস নয় — পুরো-ERP অডিট, ৬ অক্টোবর ২০২৬ (হিসাব ⚠️৯; [[AMonthLocksOnlyWhenItIsDoneTest]])।
         * ⓘ আগে যেকোনো মাস তালাবন্ধ করা যেত: আগামী মাস বন্ধ হলে সেই মাস এলে প্রথম বিলেই সব থামত; আর খসড়া বা সইয়ের অপেক্ষার কাগজ
         * থাকা মাস বন্ধ হলে ওই কাগজ আর কখনো খাতায় উঠতে পারত না — বছর বন্ধের একই নিয়ম ([[YearEndService::assertCanClose()]])।
         * মাস-শেষের তালিকাই মাপে ([[MonthEndChecklist]]), সব শাখা জুড়ে।
         */
        $month = CarbonImmutable::create($data['year'], $data['month'], 1);

        if ($month->greaterThan(CarbonImmutable::now()->startOfMonth())) {
            return back()->withErrors(['month' => __('accounts::validation.cannot_close_future_month')]);
        }

        /*
         * ⛔ আগের মাস খোলা রেখে পরের মাস নয় — পুরো-ERP পুনঃঅডিট, ৯ অক্টোবর ২০২৬ (হিসাব, ঠিক ৬)।
         * ⚠️ আগে সেপ্টেম্বর বন্ধ করা যেত আগস্ট খোলা রেখেই: আগস্টে পরে বসা বিল সেপ্টেম্বরের ছাপা প্রারম্ভিক জের বদলে দিত,
         * অথচ সেপ্টেম্বর "বন্ধ" দেখাত। ⓘ কেবল একই অর্থবছরের আগের মাস — বছরের প্রথম মাসের আগে বছর বন্ধ নিজেই পাহারা।
         */
        if (($open = $this->earliestOpenMonthBefore($month)) !== null) {
            return back()->withErrors(['month' => __('accounts::validation.earlier_month_open', [
                'earlier' => $open->locale(app()->getLocale())->isoFormat('MMMM YYYY'),
                'month' => $month->locale(app()->getLocale())->isoFormat('MMMM YYYY'),
            ])]);
        }

        $rows = collect(app(MonthEndChecklist::class)->run($month))->keyBy('key');
        $drafts = (int) ($rows['drafts']['count'] ?? 0);
        $awaiting = (int) ($rows['awaiting']['count'] ?? 0);
        // ⓘ বাসি অনুরোধের খসড়া — drafts-এর গোনায় আছে, তাই মাস আটকায়; কেবল কথা আলাদা: "আবার পোস্ট করুন" (fe, ২৪ অক্টোবর ২০২৬)
        $stale = (int) ($rows['stale']['count'] ?? 0);

        /*
         * ⛔ অন্য মডিউলের কাগজও — Accounts লাইন-ধরে নিরীক্ষা, ১৩ অক্টোবর ২০২৬ ([[AMonthWaitsForEveryModulesPapersTest]])। ⓘ মাস-শেষের তালিকা
         * কেবল ভাউচার গোনে; ২৮ আগস্টের আদায়, সরবরাহকারীর পরিশোধ বা স্থানান্তর সইয়ের অপেক্ষায় থাকতে আগস্ট বন্ধ হত, আর শেষ সইয়ে
         * পোস্ট "মাস বন্ধ" বলে থামত — কাগজ চিরকাল আটকে, বছর বন্ধও আর হত না। বছর বন্ধের একই দুই প্রশ্ন ([[PostingBacklog]]): সইয়ের
         * অপেক্ষা (সব মডিউল, ভাউচারসহ) আর নিশ্চিত হয়েও খাতায় না-ওঠা।
         */
        $backlog = app(PostingBacklog::class);
        // ⓘ সব মডিউলের অপেক্ষা গোনে, বাসি ভাউচারসহ — বাসিগুলো নিজের বাক্যে, তাই এখান থেকে বাদ
        $awaiting = max($awaiting, $backlog->awaitingSignatureBetween($month->startOfMonth()->toDateString(), $month->endOfMonth()->toDateString()) - $stale);
        $unposted = $backlog->countBetween($month->startOfMonth()->toDateString(), $month->endOfMonth()->toDateString());

        if ($drafts + $awaiting > 0) {
            return back()->withErrors(['month' => array_values(array_filter([
                __('accounts::validation.month_has_open_papers', ['drafts' => $drafts, 'awaiting' => $awaiting]),
                $stale > 0 ? __('accounts::validation.month_has_changed_drafts', ['stale' => $stale]) : null,
            ]))]);
        }

        if ($unposted > 0) {
            return back()->withErrors(['month' => __('accounts::validation.month_has_unposted', ['count' => $unposted])]);
        }

        /*
         * ⛔ খাতা না মিললে, বা কাজ হওয়া কোনো কর্মদিবস দিন শেষের হিসাবে বন্ধ না হলে মাস বন্ধ নয় — মালিক, ১৭ নভেম্বর ২০২৬ (মাস শেষের
         * পরিকল্পনা "Ok"): *"দিন-শেষগুলোর যোগ মাসের অঙ্কের সমান না হলে মাস বন্ধ হবে না"* ([[MonthEndChecklist::MUST_CLEAR]];
         * [[AMonthClosesOnlyWhenItsDaysAreClosedTest]])। ⓘ মাস বন্ধ রোজকার কাজ থামায় না — কেবল তালাটা পরে পড়ে।
         */
        if ((int) ($rows['balanced']['count'] ?? 0) > 0) {
            return back()->withErrors(['month' => __('accounts::validation.month_books_off')]);
        }

        if ((int) ($rows['days_closed']['count'] ?? 0) > 0) {
            return back()->withErrors(['month' => __('accounts::validation.month_days_open', [
                'count' => $rows['days_closed']['count'],
                'days' => $this->dayList($rows['days_closed']['dates'] ?? []),
            ])]);
        }

        /*
         * ⭐ বাকি কাজ রেখে বন্ধ — কারণ লিখে, আর কী বাকি ছিল তা তালায় লেখা থাকে (দিন বন্ধের একই নিয়ম — মালিক, ১৮ নভেম্বর ২০২৬:
         * "সব পরিষ্কার হলে, নয়তো কারণ লিখে")। ⓘ ব্যাংক না মেলা, নগদ না গোনা, অবচয় না বসা, বন্ধ দিনে পরে যোগ, আটকে থাকা উল্টো —
         * আন্তর্জাতিক নিয়মে মাস-শেষের ব্যতিক্রম লিখে রাখা হয়, চুপচাপ পার হয় না।
         */
        $left = collect(MonthEndChecklist::NEEDS_REASON)
            ->filter(fn (string $key) => ($rows[$key]['state'] ?? null) === MonthEndChecklist::PENDING)
            ->mapWithKeys(fn (string $key) => [$key => (int) $rows[$key]['count']])
            ->all();
        $reason = trim((string) ($data['reason'] ?? ''));

        if ($left !== [] && mb_strlen($reason) < 3) {
            return back()->withErrors(['reason' => __('accounts::validation.month_needs_reason', [
                'items' => MonthEndChecklist::itemList($left),
            ])]);
        }

        $lock = PeriodLock::query()->firstOrCreate(
            ['company_id' => CompanyContext::id(), 'year' => $data['year'], 'month' => $data['month']],
            ['reason' => $reason !== '' ? $reason : null, 'open_items' => $left !== [] ? $left : null,
                'locked_by' => $request->user()?->id, 'locked_at' => now()],
        );

        return back()->with('saved', __('accounts::message.period_closed', ['month' => $lock->label()]));
    }

    /** @param  list<string>  $dates  প্রথম পাঁচটা দিন, "dd-mm" */
    private function dayList(array $dates): string
    {
        $shown = array_map(fn (string $d) => Carbon::parse($d)->format('d-m'), array_slice($dates, 0, 5));

        return implode(', ', $shown).(count($dates) > 5 ? ' …' : '');
    }

    /** একই অর্থবছরে এই মাসের আগের প্রথম খোলা মাস — সব বন্ধ থাকলে `null` */
    private function earliestOpenMonthBefore(CarbonImmutable $month): ?CarbonImmutable
    {
        $year = FinancialYear::forDate($month->toDateString());

        if ($year === null) {
            return null;
        }

        $locked = PeriodLock::query()->get(['year', 'month'])
            ->map(fn (PeriodLock $lock) => $lock->year.'-'.$lock->month)
            ->all();

        for ($cursor = CarbonImmutable::parse($year->starts_on)->startOfMonth(); $cursor->lessThan($month); $cursor = $cursor->addMonthNoOverflow()) {
            if (! in_array($cursor->year.'-'.$cursor->month, $locked, true)) {
                return $cursor;
            }
        }

        return null;
    }

    /**
     * মাসটা আবার খোলা — কারণ ছাড়া নয়।
     *
     * ── কেন কারণটা বাধ্যতামূলক ──────────────────────────────────────
     * বন্ধ মাস খোলা মানে ছাপা হয়ে যাওয়া হিসাব বদলানোর দরজা খোলা। ছয়
     * মাস পরে নিরীক্ষক যখন জিজ্ঞেস করবেন "জুন মাসটা অক্টোবরে খোলা
     * হয়েছিল কেন", তখন উত্তরটা কোথাও থাকতে হবে। অডিটে কে খুলেছেন তা
     * লেখা থাকে, কেন তা নয়।
     */
    public function reopen(Request $request, PeriodLock $lock): RedirectResponse
    {
        $data = $request->validate([
            'reason' => ['required', 'string', 'min:3', 'max:255'],
        ]);

        $label = $lock->label();

        /*
         * ⛔ পরের মাস তালাবন্ধ থাকলে আগেরটা খোলে না — Accounts লাইন-ধরে নিরীক্ষা, ১৩ অক্টোবর ২০২৬ ([[AnEarlierMonthStaysShutWhileALaterOneIsTest]])।
         * ⓘ বন্ধের দিকে নিয়মটা আছে ([[earliestOpenMonthBefore()]]): আগের মাস খোলা রেখে পরেরটা বন্ধ নয়, কারণ আগের মাসে পরে বসা হিসাব
         * পরের মাসের ছাপা শুরুর জের বদলায়। খোলার দিকে ছিল না — আগস্ট খুলে বসালে সেপ্টেম্বর "বন্ধ" দেখাত, অথচ তার শুরুর জের বদলে গেছে।
         * ক্রম উল্টো: আগে পরের মাস খুলুন।
         */
        $later = PeriodLock::query()
            ->where(fn ($q) => $q->where('year', '>', $lock->year)
                ->orWhere(fn ($w) => $w->where('year', $lock->year)->where('month', '>', $lock->month)))
            ->orderByDesc('year')->orderByDesc('month')
            ->first();

        if ($later !== null) {
            return back()->withErrors(['reason' => __('accounts::validation.later_month_locked', [
                'later' => $later->label(),
                'month' => $label,
            ])]);
        }

        $this->audit->recordAction($lock, 'reopened', $data['reason']);

        $lock->delete();

        return back()->with('saved', __('accounts::message.period_reopened', ['month' => $label]));
    }
}
