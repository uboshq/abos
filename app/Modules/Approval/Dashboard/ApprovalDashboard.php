<?php

declare(strict_types=1);

namespace App\Modules\Approval\Dashboard;

use App\Core\Contracts\ProvidesDashboard;
use App\Core\Dashboard\Viz\Card;
use App\Core\Dashboard\Viz\Svg;
use App\Core\Engines\Approval\ApprovalEngine;
use App\Core\Engines\Dashboard\Breakdown;
use App\Core\Engines\Dashboard\DashboardDefinition;
use App\Core\Engines\Dashboard\Listing;
use App\Core\Engines\Dashboard\Stat;
use App\Core\Engines\Dashboard\Tile;
use App\Core\Engines\Report\ReportEngine;
use App\Core\Module\ModuleRegistry;
use App\Core\Services\DataScope;
use App\Core\Support\Money;
use App\Models\Approval;
use App\Models\ApprovalDelegation;
use App\Models\User;
use App\Models\UserDataScope;
use App\Modules\Approval\Services\ApprovalFacts;
use App\Modules\Approval\Services\ApprovalFlowService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\HtmlString;

/**
 * অনুমোদন মডিউলের ড্যাশবোর্ড।
 *
 * ── কেন এখানে "অপেক্ষমাণ" সবচেয়ে বড় সংখ্যা ──────────────────────────
 * অনুমোদনের পুরো কাজটাই **কেউ অপেক্ষা করছেন** — একটা ছাড়, একটা বিল,
 * একটা ছুটি আটকে আছে কারও সিদ্ধান্তের জন্য। বাকি সংখ্যাগুলো ইতিহাস;
 * এটাই আজকের কাজ।
 */
final class ApprovalDashboard implements ProvidesDashboard
{
    /**
     * ⭐ সইয়ের অপেক্ষায় কয়টা — এই পাতার প্রথম সংখ্যার একমাত্র সংজ্ঞা।
     *
     * ⓘ মালিকের কেন্দ্র ([[Figures]]) ঠিক এটাই ডাকে, প্রতিটা কোম্পানির ভিতরে — ⛔ নিজের COUNT লিখলে
     * একদিন দুই পর্দা দুই সংখ্যা বলত (৮ অক্টোবর ২০২৬)। ⓘ শাখা ধরে ভাগ হয় না: অনুমোদনের সারিতে শাখা নেই।
     */
    public static function pendingCount(): int
    {
        return self::pendingSeen()->count();
    }

    /**
     * অপেক্ষমাণ অনুরোধ — এই মানুষের চোখে যতটুকু পড়ে ([[seen()]])।
     *
     * ⓘ মালিকের কেন্দ্রের "সইয়ের অপেক্ষায়" সংখ্যা আর তালিকা দুটোই এটা পড়ে — ⛔ নিজে `Approval::query()` লিখলে রিপোর্টের
     * চাবি ছাড়া মানুষও (মালিকের দেওয়া দ্বিতীয় রোল) গোটা কোম্পানির কাগজ দেখতেন, যে ফাঁকটা ৯ অক্টোবর এই পাতায় বন্ধ হলো।
     * মালিক রিপোর্টের চাবিতে আগের মতোই গোটা কোম্পানি দেখেন (cloud/command-center 40103b8b, ১১ অক্টোবর ২০২৬)।
     *
     * @return Builder<Approval>
     */
    public static function pendingSeen(): Builder
    {
        return self::seen()->where('approvals.status', Approval::PENDING);
    }

    public static function dashboard(): DashboardDefinition
    {
        return new DashboardDefinition(
            title: __('approval::dashboard.title'),
            subtitle: __('approval::dashboard.subtitle'),

            tiles: [
                new Tile(label: __('approval::menu.inbox'), href: route('approval.inbox.index'),
                    permission: 'approval.view', icon: 'inbox'),
                new Tile(label: __('approval::menu.flows'), href: route('approval.flow.index'),
                    permission: 'approval.flow.manage', icon: 'settings'),
            ],

            stats: [
                new Stat(
                    label: __('approval::dashboard.pending'),
                    value: (string) self::seen()->where('status', Approval::PENDING)->count(),
                    hint: __('approval::dashboard.pending_hint'),
                    href: route('approval.inbox.index'),
                    tone: Stat::WARN,
                ),
                new Stat(
                    label: __('approval::dashboard.approved'),
                    value: (string) self::seen()->where('status', Approval::APPROVED)->count(),
                    hint: __('approval::dashboard.approved_hint'),
                    href: self::decidedDoor('approved', ReportEngine::ALL_TIME),
                    tone: Stat::GOOD,
                ),
                new Stat(
                    label: __('approval::dashboard.rejected'),
                    value: (string) self::seen()->where('status', Approval::REJECTED)->count(),
                    hint: __('approval::dashboard.rejected_hint'),
                    href: self::decidedDoor('rejected', ReportEngine::ALL_TIME),
                    tone: Stat::BAD,
                ),
                ...self::decisionsAndDelays(),
            ],

            panels: [self::howLongWaiting(), ...self::byModule(), ...self::byPerson(), ...self::myQueue()],

            listings: [self::waitingNow()],

            // ⭐ খোলার পর্দায় ছয়টা গ্রাফ — মালিক, ২০ নভেম্বর ২০২৬ (নমুনা RoPEayT7 "ok"); যে সংখ্যা-চার্ট গ্রাফে এল, পাতায় আর আলাদা নয়
            // ⓘ এ পর্যন্ত অনুমোদিত আর নাকচের মোট কোনো গ্রাফে নেই — ঢাকা নয়, নিচে থাকে (নিরীক্ষা, ২৩ নভেম্বর ২০২৬); গড় সময় কাঁটা-মিটারের মাথায়
            sections: [Card::board(fn (): array => self::charts(), covers: [
                __('approval::dashboard.pending'), __('approval::dashboard.average_time'),
                __('approval::dashboard.how_long'), __('approval::dashboard.by_module'), __('approval::dashboard.by_person'),
            ])],
        );
    }

    /**
     * ⭐ অনুমোদনের গ্রাফের বোর্ড — মডিউল ধরে অপেক্ষায় (ডোনাট), কত দিন ধরে (রঙিন কলাম), কার কাছে (লোলিপপ), 14 দিনের সিদ্ধান্ত
     *   (স্তূপ-এলাকা), সময়মতো সিদ্ধান্তের হার (কাঁটা-মিটার), অনুরোধ কখন আসে (হিটম্যাপ)। সবই [[seen()]]-এর একই ছাঁকনিতে।
     *
     * @return list<array<string, mixed>>
     */
    private static function charts(): array
    {
        $parts = fn (array $breakdowns) => $breakdowns === [] ? [] : $breakdowns[0]->parts;
        // ⛔ লাইভ 1.3.7 (২১ নভেম্বর ২০২৬): বোর্ড সুইচ বন্ধেও আঁকা হয়, অথচ এই দুই ভাগ সুইচ দেখত — অপেক্ষমাণ অনুমোদন থাকতেও কার্ড ফাঁকা
        $byModule = $parts(self::byModule(board: true));
        $byPerson = $parts(self::byPerson(board: true));
        $waiting = self::howLongWaiting()->parts;
        $pending = array_sum(array_map(fn ($p) => (int) $p['value'], $waiting));

        // 14 দিনের সিদ্ধান্ত — দিন ধরে অনুমোদিত আর নাকচ
        $from = Carbon::today()->subDays(13);
        $decided = self::seen()->whereIn('status', [Approval::APPROVED, Approval::REJECTED])
            ->where('decided_at', '>=', $from)
            ->selectRaw('DATE(decided_at) as d, status, COUNT(*) as n')->groupBy('d', 'status')->toBase()->get();
        $days = [];
        $approved = [];
        $rejected = [];
        for ($i = 0; $i < 14; $i++) {
            $day = $from->copy()->addDays($i)->toDateString();
            $days[] = $i === 0 || $i === 13 || $i === 6 ? $from->copy()->addDays($i)->format('d M') : '';
            $approved[] = (int) $decided->where('d', $day)->where('status', Approval::APPROVED)->sum('n');
            $rejected[] = (int) $decided->where('d', $day)->where('status', Approval::REJECTED)->sum('n');
        }

        // সময়মতো — এ মাসে যেগুলোর সিদ্ধান্ত হয়েছে, তার কতগুলো জমার 8 ঘণ্টার মধ্যে
        $month = self::seen()->whereIn('status', [Approval::APPROVED, Approval::REJECTED])
            ->whereNotNull('requested_at')->where('decided_at', '>=', Carbon::today()->startOfMonth())
            ->get(['requested_at', 'decided_at']);
        $quick = $month->filter(fn ($a) => $a->requested_at->diffInMinutes($a->decided_at) <= 480)->count();
        $onTime = $month->count() > 0 ? $quick / $month->count() : null;
        // ⓘ গড় সময় — নিচের পুরনো "সিদ্ধান্তে গড় সময়" ঘরের একই হিসাব (এ মাসে শেষ হ্যাঁ বা না, জমা থেকে সিদ্ধান্ত); সুইচ নয়
        $average = $month->count() > 0
            ? self::duration((string) intdiv((int) $month->sum(fn ($a) => max(0, (int) $a->requested_at->diffInSeconds($a->decided_at))), $month->count()))
            : '';

        // অনুরোধ কখন আসে — গত 30 দিন, বার × সময়
        $weekdays = [6 => 'শনি', 0 => 'রবি', 1 => 'সোম', 2 => 'মঙ্গল', 3 => 'বুধ', 4 => 'বৃহঃ'];
        $bands = ['9–11' => [9, 11], '11–1' => [11, 13], '1–3' => [13, 15], '3–5' => [15, 17], '5–7' => [17, 19]];
        $grid = array_fill_keys(array_keys($weekdays), array_fill(0, count($bands), 0));
        foreach (self::seen()->where('requested_at', '>=', Carbon::today()->subDays(29))->pluck('requested_at') as $at) {
            $at = Carbon::parse($at);
            if (! isset($grid[$at->dayOfWeek])) {
                continue;
            }
            foreach (array_values($bands) as $k => [$a, $b]) {
                if ($at->hour >= $a && $at->hour < $b) {
                    $grid[$at->dayOfWeek][$k]++;
                }
            }
        }

        return [
            Card::make(__('approval::dashboard.by_module'), 'donut', [
                'c' => (string) $pending, 'cs' => __('approval::dashboard.pending'),
                'p' => array_map(fn ($p) => [$p['label'], (int) $p['value'], null, $p['value']], $byModule),
            ], value: (string) $pending, sub: __('approval::dashboard.by_module_hint'), href: route('approval.inbox.index'), colour: '#f59e0b'),
            Card::make(__('approval::dashboard.how_long'), 'bars', [
                'v' => array_map(fn ($p) => (int) $p['value'], $waiting),
                'l' => array_map(fn ($p) => $p['label'], $waiting),
                'colors' => Svg::STATUS,
            ], sub: __('approval::dashboard.how_long_hint'), colour: '#f97316'),
            Card::make(__('approval::dashboard.by_person'), 'lollipop', [
                'v' => array_map(fn ($p) => (int) $p['value'], $byPerson),
                'l' => array_map(fn ($p) => $p['label'], $byPerson),
            ], sub: __('approval::dashboard.by_person_hint'), colour: '#e11d48'),
            Card::make(__('approval::dashboard.decisions_14'), 'stackedArea', [
                'series' => [$approved, $rejected], 'colors' => [Svg::STATUS[0], Svg::STATUS[3]], 'l' => $days,
            ], sub: __('approval::dashboard.decisions_14_hint'), legend: [
                [__('approval::dashboard.approved'), Svg::STATUS[0]], [__('approval::dashboard.rejected'), Svg::STATUS[3]],
            ], colour: '#16a34a'),
            // ⭐ নমুনার "সিদ্ধান্তে গড় সময়" — মাথায় গড় সময়, কাঁটায় 8 ঘণ্টার মধ্যে সিদ্ধান্তের ভাগ, নিচে কয়টার কয়টা
            Card::make(__('approval::dashboard.average_time'), 'gauge', $onTime === null ? [] : [
                'v' => $onTime, 'label' => intdiv(100 * $quick, $month->count()).'%',
                'sub' => __('approval::dashboard.on_time_sub', ['n' => $quick, 'of' => $month->count()]),
            ], value: $average, sub: __('approval::dashboard.on_time_hint'), colour: '#2160d8'),
            Card::make(__('approval::dashboard.when_requests'), 'heat', [
                'rows' => array_values($weekdays), 'cols' => array_keys($bands), 'v' => array_values($grid),
            ], sub: __('approval::dashboard.when_requests_hint'), colour: '#7c3aed'),
        ];
    }

    /**
     * ⭐ "এখন যা আটকে আছে" — কাগজের নাম, নম্বর আর পক্ষ (মালিক, ১৯ অক্টোবর ২০২৬: *"অনেক জায়গায় তালিকায় শুধু ভাউচার নম্বর
     * দেওয়া। সেখানে নম্বরের পাশে গ্রাহকের নাম আর পয়েন্টের নাম দিলে সহজে বোঝা যায়।"*)।
     *
     * ⛔ আগে কাঁচা ইংরেজি চাবি ("sales", "delivery_order") আর কাঁচা অঙ্ক ("125000.0000"), নম্বর ছিলই না — কোন কাগজ আটকে, বোঝার
     * উপায় ছিল না। ⓘ এখন ইনবক্সের হুবহু ঘর (`inbox.partials.what`): মডিউলের ঘোষিত নাম, নম্বর · পক্ষ এক লাইনে, আর কারণ।
     * ⓘ পক্ষ গোটা তালিকার জন্য একবারে ([[ApprovalFacts]]); দেয়াল তোলা, কারণ সারিগুলো আগেই [[seen()]] দিয়ে বাছা — নিজের, নিজের
     * হাতে, নিজের সই, অথবা শাখার সীমাহীন রিপোর্টের চাবি। ⓘ ফোনের ড্যাশবোর্ড একই ঘর লেখা হিসেবে পায় ([[DashboardApiController]])।
     */
    private static function waitingNow(): Listing
    {
        $rows = self::seen()->where('status', Approval::PENDING)->latest('id')->limit(8)->get();
        $facts = app(ApprovalFacts::class)->of($rows, true);
        $labels = app(ApprovalFlowService::class)->labels();
        $engine = app(ApprovalEngine::class);

        return new Listing(
            label: __('approval::dashboard.waiting_now'),
            columns: [
                ['key' => 'paper', 'label' => __('approval::field.action'),
                    'render' => fn ($a) => view('approval::inbox.partials.what', [
                        'approval' => $a,
                        'labels' => $labels,
                        'paperNo' => $facts[$a->id]['no'] ?? null,
                        'party' => $facts[$a->id]['party'] ?? null,
                    ])],
                /*
                 * ⛔ বেতনের রানের অঙ্ক বেতনের খবর — কেবল `hr.payroll.view`-এ (নিরীক্ষা, ২৩ নভেম্বর ২০২৬); বাকিদের কাছে ঢাকা।
                 * ⓘ ইনবক্সে যিনি সই দেন তাঁর পর্দা আলাদা; এই তালিকা ড্যাশবোর্ডের, অনুমোদনের চাবিওয়ালা সবার চোখে পড়ে।
                 */
                ['key' => 'amount', 'label' => __('approval::dashboard.amount'), 'width' => '9rem',
                    'render' => fn ($a) => $a->amount === null ? '—' : (self::isPayroll($a) && ! auth()->user()?->can('hr.payroll.view')
                        ? Stat::HIDDEN : Money::format((string) $a->amount))],
                /*
                 * ⭐ ডানে অবস্থার চিপ (মালিকের অনুমোদিত নকশা, ২০ অক্টোবর ২০২৬) — `x-ui.paper-state` (paper_states.json):
                 * অপেক্ষমাণ = waiting, ধাপ ছক থেকে ([[ApprovalEngine::stepsFor()]])।
                 */
                ['key' => 'state', 'label' => __('approval::dashboard.state'), 'width' => '13rem',
                    'render' => fn ($a) => new HtmlString(Blade::render(
                        '<x-ui.paper-state state="waiting" :level="$level" :levels="$levels" />',
                        ['level' => $a->current_level, 'levels' => $engine->stepsFor($a)->count() ?: null],
                    ))],
            ],
            rows: $rows,
            empty: __('approval::dashboard.nothing_waiting'),
            href: route('approval.inbox.index'),
            // ⭐ হোমের অনুমোদনের কার্ডে এই তালিকা, চিপসহ — মালিকের অনুমোদিত নমুনা (২০ অক্টোবর ২০২৬)
            onHome: true,
        );
    }

    /** বেতনের রানের অনুরোধ — অনুমোদনের ছকের একই চিহ্ন ([[ApprovalFlowService::PAYROLL]]) */
    private static function isPayroll(Approval $approval): bool
    {
        return [(string) $approval->module, (string) $approval->action] === ApprovalFlowService::PAYROLL;
    }

    /**
     * ⛔ কোন অনুরোধগুলো এই মানুষের চোখে পড়ে — পুনঃনিরীক্ষা, ৯ অক্টোবর ২০২৬।
     *
     * ── কী ভুল ছিল ───────────────────────────────────────────────────
     * ⚠️ পাতাটা কেবল `approval.view` চাইত, অথচ প্রতিটা সংখ্যা আর "এখন
     * অপেক্ষায়" তালিকা গোটা কোম্পানির — অর্থাৎ নিজের ছুটির খবর নিতে আসা
     * একজন কর্মীও দেখতেন কোন মডিউলে কত টাকার কী আটকে আছে, কার টেবিলে।
     *
     * ⭐ এখন দুই রকম চোখ:
     *   · রিপোর্টের চাবি (`approval.report`) আর শাখার সীমা নেই — গোটা কোম্পানি,
     *     অনুমোদনের রিপোর্টগুলোর হুবহু নিয়মে।
     *   · বাকি সবাই — নিজের: যা নিজে চেয়েছেন, যা নিজের হাতে দেওয়া, যাতে
     *     নিজে সই দিয়েছেন, আর ইনবক্সের হুবহু সইয়ের তালিকা
     *     ([[ApprovalEngine::pendingQueryFor()]])।
     *
     * ⓘ শাখার সীমা কেন রিপোর্টের চাবিকেও নামিয়ে আনে: অনুমোদনের সারিতে শাখার
     * ঘর নেই, তাই শাখায় ভাগ করা যায় না — রিপোর্টগুলো তাই `WHOLE_COMPANY`,
     * আর শাখায় আটকানো মানুষকে ইঞ্জিন ফেরায়। ⛔ এখানে ছাড় দিলে ঐ দেয়ালটা
     * ড্যাশবোর্ড দিয়ে টপকানো যেত।
     *
     * @return Builder<Approval>
     */
    private static function seen(): Builder
    {
        $user = auth()->user();

        if (! $user instanceof User) {
            return Approval::query()->whereRaw('1 = 0');
        }

        if (self::seesTheWholeCompany($user)) {
            return Approval::query();
        }

        $queue = $user->can('approval.decide')
            ? app(ApprovalEngine::class)->pendingQueryFor($user)->reorder()->select('approvals.id')
            : null;

        return Approval::query()->where(fn (Builder $q) => $q
            ->where('approvals.requested_by', $user->id)
            ->orWhere('approvals.assigned_to', $user->id)
            ->orWhereHas('decisions', fn (Builder $d) => $d->where('user_id', $user->id))
            ->when($queue !== null, fn (Builder $w) => $w->orWhereIn('approvals.id', $queue)));
    }

    /**
     * ভারের হিসাবও একই নিয়মে — গোটা কোম্পানির চোখ না থাকলে কেবল নিজের দেওয়া বা পাওয়া ভার।
     *
     * @return Builder<ApprovalDelegation>
     */
    private static function delegationsSeen(): Builder
    {
        $user = auth()->user();

        if (! $user instanceof User) {
            return ApprovalDelegation::query()->whereRaw('1 = 0');
        }

        if (self::seesTheWholeCompany($user)) {
            return ApprovalDelegation::query();
        }

        return ApprovalDelegation::query()->where(fn (Builder $q) => $q
            ->where('from_user_id', $user->id)->orWhere('to_user_id', $user->id));
    }

    private static function seesTheWholeCompany(User $user): bool
    {
        return $user->can('approval.report')
            && ! app(DataScope::class)->isLimited($user, UserDataScope::BRANCH);
    }

    /**
     * ⭐ কত দিন ধরে অপেক্ষায় — মালিকের ড্যাশবোর্ড নকশা (২ অক্টোবর ২০২৬)।
     *
     * ⓘ "অপেক্ষমাণ" সংখ্যাটা বলে কত; এটা বলে **কতক্ষণ** — আর আটকে থাকার আসল খরচ সময়ে। উপরের ঘরের একই
     * ছাঁকনি (অবস্থা অপেক্ষমাণ), এক কোয়েরিতে বয়স ধরে ভাগ — বয়স জমা দেওয়ার মুহূর্ত (`requested_at`) থেকে; যোগফল সবসময় ঐ সংখ্যার সমান।
     */
    private static function howLongWaiting(): Breakdown
    {
        $now = Carbon::now();
        $day = $now->copy()->subDay();
        $three = $now->copy()->subDays(3);
        $seven = $now->copy()->subDays(7);

        $row = self::seen()->where('status', Approval::PENDING)
            ->selectRaw('SUM(CASE WHEN requested_at >= ? THEN 1 ELSE 0 END) as fresh', [$day])
            ->selectRaw('SUM(CASE WHEN requested_at < ? AND requested_at >= ? THEN 1 ELSE 0 END) as days', [$day, $three])
            ->selectRaw('SUM(CASE WHEN requested_at < ? AND requested_at >= ? THEN 1 ELSE 0 END) as week', [$three, $seven])
            ->selectRaw('SUM(CASE WHEN requested_at < ? THEN 1 ELSE 0 END) as stale', [$seven])
            ->toBase()->first();

        return new Breakdown(
            label: __('approval::dashboard.how_long'),
            parts: [
                ['label' => __('approval::dashboard.under_a_day'), 'value' => (string) (int) ($row->fresh ?? 0)],
                ['label' => __('approval::dashboard.one_to_three'), 'value' => (string) (int) ($row->days ?? 0)],
                ['label' => __('approval::dashboard.three_to_seven'), 'value' => (string) (int) ($row->week ?? 0)],
                ['label' => __('approval::dashboard.over_a_week'), 'value' => (string) (int) ($row->stale ?? 0)],
            ],
            hint: __('approval::dashboard.how_long_hint'),
        );
    }

    /**
     * ⭐ কার কাছে আটকে — অপেক্ষমাণ সই, যাঁর টেবিলে পড়ে আছে তাঁর নামে (মালিকের ড্যাশবোর্ড নকশা, ৩ অক্টোবর ২০২৬)।
     *
     * ⓘ বাঁয়ের দুই চার্টের একই ছাঁকনি (অবস্থা অপেক্ষমাণ); নাম `assigned_to`-র মানুষের — কাউকে বসানো না থাকলে
     * "নির্দিষ্ট কেউ নন" (যে কেউ চাবিধারী সই দিতে পারেন)। বড় থেকে ছোট, প্রথম ছয়জন; বাকিরা "অন্যরা"-তে, যোগফল এক।
     * ⓘ নাম কেবল এই কোম্পানির মানুষের — অনুমোদনের সারি কোম্পানির স্কোপে, তাই অন্য কোম্পানির টেবিল এখানে আসে না।
     * ⓘ নতুন ড্যাশবোর্ডের অংশ — বাকিগুলোর সাথে একসাথে চালু হবে (config abos.dashboards_v2)।
     *
     * @return list<Breakdown>
     */
    private static function byPerson(bool $board = false): array
    {
        // ⭐ গ্রাফের বোর্ড (`$board`) সুইচ ছাড়াই — সে দুই অবস্থাতেই আঁকা হয়; আগের চার্ট সুইচ মানে আগের মতো
        if (! $board && ! config('abos.dashboards_v2')) {
            return [];
        }

        $rows = self::seen()->where('status', Approval::PENDING)
            ->selectRaw('assigned_to, COUNT(*) as n')
            ->groupBy('assigned_to')
            ->orderByDesc('n')
            ->toBase()->get();

        if ($rows->isEmpty()) {
            return [];
        }

        $names = User::query()->whereKey($rows->pluck('assigned_to')->filter()->all())->pluck('name', 'id');

        $parts = $rows->take(6)->map(fn ($r) => [
            'label' => $r->assigned_to === null ? __('approval::dashboard.anyone') : ($names[$r->assigned_to] ?? '—'),
            'value' => (string) (int) $r->n,
        ])->all();

        $rest = (int) $rows->slice(6)->sum('n');

        if ($rest > 0) {
            $parts[] = ['label' => __('approval::dashboard.others'), 'value' => (string) $rest];
        }

        return [new Breakdown(
            label: __('approval::dashboard.by_person'),
            parts: $parts,
            hint: __('approval::dashboard.by_person_hint'),
        )];
    }

    /**
     * ⭐ কোন মডিউলে কতটা আটকে — মালিকের ড্যাশবোর্ড নকশা, ৩ অক্টোবর ২০২৬।
     *
     * ⓘ বাঁয়ের "কত দিন ধরে"-র একই ছাঁকনি (অবস্থা অপেক্ষমাণ), তাই দুই ভাগের যোগফল সবসময় এক। নাম মডিউলের নিজের
     * নাম ([[ModuleRegistry]]) — অনুমোদনের সারির `module` থেকে; চেনা না গেলে কোডটাই। বড় থেকে ছোট।
     * ⓘ নতুন ড্যাশবোর্ডের অংশ — বাকিগুলোর সাথে একসাথে চালু হবে (config abos.dashboards_v2)।
     *
     * @return list<Breakdown>
     */
    private static function byModule(bool $board = false): array
    {
        // ⭐ গ্রাফের বোর্ড (`$board`) সুইচ ছাড়াই — সে দুই অবস্থাতেই আঁকা হয়; আগের চার্ট সুইচ মানে আগের মতো
        if (! $board && ! config('abos.dashboards_v2')) {
            return [];
        }

        $rows = self::seen()->where('status', Approval::PENDING)
            ->selectRaw('module, COUNT(*) as n')
            ->groupBy('module')
            ->orderByDesc('n')
            ->toBase()->get();

        if ($rows->isEmpty()) {
            return [];
        }

        $registry = app(ModuleRegistry::class);
        $locale = app()->getLocale();

        return [new Breakdown(
            label: __('approval::dashboard.by_module'),
            parts: $rows->map(function ($r) use ($registry, $locale) {
                $module = $r->module !== null ? $registry->get((string) $r->module) : null;

                return [
                    'label' => $module ? ($module->name[$locale] ?? $module->name['en']) : (string) ($r->module ?? '—'),
                    'value' => (string) (int) $r->n,
                ];
            })->all(),
            hint: __('approval::dashboard.by_module_hint'),
        )];
    }

    /**
     * ⭐ আজকের সিদ্ধান্ত, গতি, দেরি আর ভার — মালিকের ড্যাশবোর্ড নকশা (৬ অক্টোবর ২০২৬)।
     *
     * ⓘ আজ অনুমোদিত / আজ নাকচ = চূড়ান্ত অবস্থা আর `decided_at` আজকের দিনে (দিনের শুরু-শেষ PHP থেকে, SQL-এর ঘড়ি নয়)।
     * ⓘ গড় সময় = এ মাসে যেগুলোর শেষ সিদ্ধান্ত (হ্যাঁ বা না) হয়েছে, জমা (`requested_at`) থেকে সিদ্ধান্ত (`decided_at`) পর্যন্ত;
     * ৪৮ ঘণ্টার কম হলে ঘণ্টায়, নইলে দিনে। কোনো সিদ্ধান্ত না থাকলে "—", শূন্য নয় — শূন্য মানে "সাথে সাথে"।
     * ⓘ সময় পার = অপেক্ষমাণ আর ছকের দেওয়া সময় (`due_at`) পেরিয়ে গেছে; সময়সীমা ছাড়া ছকের অনুরোধ এতে নেই, ঘরের ব্যাখ্যাতেও তাই লেখা।
     * ⓘ চালু ভার = আজকের তারিখে চালু, হাতে বন্ধ হয়নি ([[ApprovalDelegation::scopeActive()]]-এর একই তিন শর্ত)।
     * ⓘ নতুন ড্যাশবোর্ডের অংশ (config abos.dashboards_v2)।
     *
     * @return list<Stat>
     */
    private static function decisionsAndDelays(): array
    {
        if (! config('abos.dashboards_v2')) {
            return [];
        }

        $now = Carbon::now();
        $today = Carbon::today();
        $monthStart = $today->copy()->startOfMonth();

        $decidedToday = fn (string $status): string => (string) self::seen()
            ->where('status', $status)
            ->whereBetween('decided_at', [$today, $today->copy()->endOfDay()])
            ->count();

        $speed = self::seen()
            ->whereIn('status', [Approval::APPROVED, Approval::REJECTED])
            ->whereBetween('decided_at', [$monthStart, $monthStart->copy()->endOfMonth()])
            ->selectRaw('COUNT(*) as n, AVG(TIMESTAMPDIFF(SECOND, requested_at, decided_at)) as secs')
            ->toBase()->first();

        $decided = (int) ($speed->n ?? 0);

        $overdue = self::seen()
            ->where('status', Approval::PENDING)
            ->whereNotNull('due_at')
            ->where('due_at', '<', $now)
            ->count();

        return [
            new Stat(
                label: __('approval::dashboard.approved_today'),
                value: $decidedToday(Approval::APPROVED),
                hint: __('approval::dashboard.approved_today_hint'),
                href: self::decidedDoor('approved', $today->toDateString()),
                tone: Stat::GOOD,
            ),
            new Stat(
                label: __('approval::dashboard.rejected_today'),
                value: $decidedToday(Approval::REJECTED),
                hint: __('approval::dashboard.rejected_today_hint'),
                href: self::decidedDoor('rejected', $today->toDateString()),
                tone: Stat::BAD,
            ),
            new Stat(
                label: __('approval::dashboard.average_time'),
                value: $decided > 0 ? self::duration((string) $speed->secs) : '—',
                hint: __('approval::dashboard.average_time_hint', ['count' => $decided]),
            ),
            new Stat(
                label: __('approval::dashboard.overdue'),
                value: (string) $overdue,
                hint: __('approval::dashboard.overdue_hint'),
                href: route('approval.inbox.index', ['late' => 1]),
                tone: $overdue > 0 ? Stat::BAD : Stat::NEUTRAL,
            ),
            new Stat(
                label: __('approval::dashboard.delegations_today'),
                value: (string) self::delegationsSeen()->active($today->toDateString())->count(),
                hint: __('approval::dashboard.delegations_today_hint'),
                href: route('approval.delegation.index'),
            ),
        ];
    }

    /**
     * সেকেন্ড থেকে পড়ার মতো সময় — ৪৮ ঘণ্টার কম হলে ঘণ্টায়, নইলে দিনে; এক দশমিক (৬ অক্টোবর ২০২৬)।
     *
     * ⓘ SQL-এর AVG দশমিক লেখা ফেরত দেয়; ভাগ আর গোল করা bcmath-এ ([[Money::round()]]), টাকার মতোই।
     */
    private static function duration(string $seconds): string
    {
        $seconds = bccomp($seconds, '0', 4) < 0 ? '0' : $seconds;
        $hours = bcdiv($seconds, '3600', 6);

        return bccomp($hours, '48', 6) < 0
            ? __('approval::dashboard.hours', ['n' => Money::round($hours, 1)])
            : __('approval::dashboard.days', ['n' => Money::round(bcdiv($hours, '24', 6), 1)]);
    }

    /**
     * ⭐ আমার সইয়ের অপেক্ষায়, মডিউল ধরে — মালিকের ড্যাশবোর্ড নকশা (৬ অক্টোবর ২০২৬)।
     *
     * ⓘ ইনবক্সের হুবহু একই তালিকা ([[ApprovalEngine::pendingQueryFor()]]) — হাতে দেওয়া, ছকে আমার ধাপ, সময় পেরিয়ে উপরে আসা;
     * এখানে আলাদা নিয়ম লিখলে ইনবক্স আর চার্ট দুই কথা বলত। যোগফল হোমের "আমার সিদ্ধান্তের অপেক্ষায়" সংখ্যার সমান।
     * ⓘ ইনবক্সের ক্রম (`requested_at`) গোনায় লাগে না, আর ONLY_FULL_GROUP_BY-তে ভাঙত — তাই `reorder()`।
     * ⛔ সই দেওয়ার চাবি (`approval.decide`) ছাড়া চার্টই নেই — হোমের ঘরের একই চাবি।
     * ⓘ নতুন ড্যাশবোর্ডের অংশ (config abos.dashboards_v2)।
     *
     * @return list<Breakdown>
     */
    private static function myQueue(): array
    {
        $user = auth()->user();

        if (! config('abos.dashboards_v2') || $user === null || ! $user->can('approval.decide')) {
            return [];
        }

        $rows = app(ApprovalEngine::class)->pendingQueryFor($user)
            ->reorder()
            ->selectRaw('module, COUNT(*) as n')
            ->groupBy('module')
            ->orderByDesc('n')
            ->toBase()->get();

        if ($rows->isEmpty()) {
            return [];
        }

        $registry = app(ModuleRegistry::class);
        $locale = app()->getLocale();

        return [new Breakdown(
            label: __('approval::dashboard.my_queue'),
            parts: $rows->map(function ($r) use ($registry, $locale) {
                $module = $r->module !== null ? $registry->get((string) $r->module) : null;

                return [
                    'label' => $module ? ($module->name[$locale] ?? $module->name['en']) : (string) ($r->module ?? '—'),
                    'value' => (string) (int) $r->n,
                ];
            })->all(),
            hint: __('approval::dashboard.my_queue_hint', ['count' => (int) $rows->sum('n')]),
            chart: 'hbars',
        )];
    }

    /**
     * ⭐ সিদ্ধান্ত হওয়া অনুরোধের দরজা — অনুমোদিত বা প্রত্যাখ্যাতের রিপোর্ট, ঘরের নিজের সময়ে (C-01, ৩০ ডিসেম্বর ২০২৬)।
     *
     * ⛔ আগে চার ঘরই ইনবক্সে নামত, অথচ ইনবক্সে কেবল অপেক্ষার কাগজ। ⓘ রিপোর্টের চাবি না থাকলে ইনবক্সই।
     */
    private static function decidedDoor(string $slug, string $from): string
    {
        return auth()->user()?->can('approval.report')
            ? route('approval.report.show', ['slug' => $slug, 'from' => $from, 'to' => Carbon::today()->toDateString()])
            : route('approval.inbox.index');
    }
}
