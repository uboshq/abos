<?php

declare(strict_types=1);

namespace App\Modules\Approval\Http\Controllers;

use App\Core\Contracts\ApprovalBundles;
use App\Core\Contracts\PartyOpenBills;
use App\Core\Contracts\ShowsItselfForSigning;
use App\Core\Contracts\SignaturesWaitingElsewhere;
use App\Core\Engines\Approval\ApprovalEngine;
use App\Core\Engines\Approval\ApprovalSla;
use App\Core\Engines\Approval\AuthorityService;
use App\Core\Engines\Approval\BulkApproval;
use App\Core\Engines\Approval\DocumentFingerprint;
use App\Core\Engines\Approval\SignedButNotPosted;
use App\Core\Engines\Drill\DrillResolver;
use App\Core\ListFilter\Columns;
use App\Core\ListFilter\FilterSet;
use App\Core\ListFilter\ListSort;
use App\Core\ListFilter\Panel;
use App\Core\ListFilter\Standard;
use App\Core\Panels\FactRegistry;
use App\Core\Services\MenuBuilder;
use App\Core\Services\NotificationService;
use App\Core\Services\PaperPreview;
use App\Core\Services\PermissionSyncer;
use App\Core\Support\AmountInWords;
use App\Core\Support\CompanyContext;
use App\Core\Support\LookPreview;
use App\Core\Support\LookRegistry;
use App\Core\Support\Money;
use App\Core\Support\PerPage;
use App\Core\Support\PhoneInput;
use App\Http\Controllers\Controller;
use App\Models\Approval;
use App\Models\ApprovalDecision;
use App\Models\Branch;
use App\Models\User;
use App\Modules\Approval\Services\ApprovalFacts;
use App\Modules\Approval\Services\ApprovalFlowService;
use App\Modules\Approval\Services\ApprovalInbox;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/**
 * অনুমোদনের পর্দা — "আমার সিদ্ধান্তের অপেক্ষায়" আর "আমার অনুরোধ"।
 *
 * ── কেন দুইটা তালিকা, একটা নয় ───────────────────────────────────────
 * দুইজন মানুষ, দুইটা প্রশ্ন। ম্যানেজার জানতে চান "আমাকে কী দেখতে হবে",
 * আর যিনি ছাড় চেয়েছেন তিনি জানতে চান "আমারটার কী হলো"। একটা তালিকায়
 * মেশালে দুইজনেরই নিজেরটা খুঁজে বের করতে হত।
 */
class ApprovalInboxController extends Controller implements HasMiddleware
{
    /**
     * ইনবক্সে সর্বোচ্চ কয়টা সারি দেখানো হয়।
     *
     * ── কেন সীমা, আর কেন পাতা ভাগ নয় ────────────────────────────────
     * তালিকাটার সীমা ছিল না, আর সেটা নিরীহ মনে হত — অপেক্ষমাণ অনুরোধ
     * তো হাতেগোনা। কিন্তু "হাতেগোনা" ধরে নেওয়াটাই ভুল: ইনবক্স লম্বা
     * হয় ঠিক তখনই যখন কেউ অনুমোদন করছেন না, আর তখনই পর্দাটা খোলা
     * সবচেয়ে জরুরি।
     *
     * ⛔ পাতা ভাগ এখানে চলে না, আর কারণটা উপরের চিপগুলো: ওরা **পুরো
     * তালিকার** সংখ্যা দেখায় (নিচের মন্তব্যে কেন তা লেখা)। পাতা ভাগ
     * বসালে "পাতা ২-এ যান" আর "ক্রয় ১৩৭" — দুইটা আলাদা গল্প একসাথে
     * বলতে হত। বদলে [[ExpenseController]]-এর ছাঁচ: সীমা + আলাদা
     * কোয়েরিতে মোট + পর্দায় স্পষ্ট লেখা কতটা দেখা যাচ্ছে।
     *
     * পঞ্চাশ — বাকি তালিকাগুলোর পাতার মাপের সমান, যাতে "এক পর্দা কত"
     * সংখ্যাটা পুরো সিস্টেমে একটাই থাকে।
     */
    private const INBOX_LIMIT = 50;

    /**
     * ⭐ The inbox board (owner "ok", 23 Nov 2026, sample YRFmwfF7 v5) — papers grouped by kind in coloured boxes on the
     * left, the picked paper on the right — only in the three ABOS looks (rose "ABOS Smart", navy, blue).
     *
     * ⛔ SAP, Dynamic, Odoo and every other look keep their own inbox exactly as it is (owner: "ওই চেহারা যেভাবে থাকে,
     *    ওইখানকার অনুমোদন যেভাবে হয় এইভাবেই হবে") — the same list view, not one pixel moved.
     */
    public const BOARD_LOOKS = ['rose', 'navy', 'blue'];

    /**
     * The colour of a paper kind on the board — the money kinds wear their own tokens (the same as the money pages), any
     * other kind a fixed chart colour by its name, so one kind always wears one colour (never by its place in the list).
     *
     * @return array{0: string, 1: string} [colour, deep colour]
     */
    public static function kindTone(string $module, string $action): array
    {
        $key = strtolower($module.'.'.$action);
        // ⭐ the owner's sample's own colours (YRFmwfF7 v5), the same in rose, navy and blue — never a look's chart palette
        $goods = in_array($module, ['purchase', 'inventory'], true) && preg_match('/receipt|grn|receive/', $key) === 1;
        $tone = match (true) {
            $goods => 'goods',
            preg_match('/receipt|collection/', $key) === 1 => 'receipt',
            str_contains($key, 'payment') => 'payment',
            str_contains($key, 'expense') => 'expense',
            preg_match('/deliver|challan/', $key) === 1 => 'delivery',
            str_contains($key, 'note') => 'note',
            str_contains($key, 'leave') => 'other',
            default => ['other', 'delivery', 'goods', 'note', 'expense'][crc32($key) % 5],
        };
        $one = 'var(--color-inbox-'.$tone.')';

        return [$one, $one];
    }

    public static function boardLook(?User $user): bool
    {
        return in_array(
            LookRegistry::lookFor(LookPreview::orChosen($user?->ui)),
            self::BOARD_LOOKS,
            true,
        );
    }

    public function __construct(
        private readonly MenuBuilder $menu,
        private readonly ApprovalEngine $engine,
        private readonly ApprovalFlowService $flows,
        private readonly ApprovalFacts $facts,
        private readonly ApprovalSla $sla,
        private readonly BulkApproval $bulk,
        private readonly ApprovalInbox $inbox,
    ) {}

    public static function middleware(): array
    {
        return [
            new Middleware('can:approval.view', only: ['mine']),

            /*
             * ⚠️ `index` এখানে নেই, আর কারণটা `show`-এর মতোই।
             *
             * ইনবক্স খোলেন **দুই ধরনের** মানুষ: যিনি সই দেন
             * (`approval.decide`), আর যিনি দেখেন কার সইয়ে কী আটকে আছে
             * (`approval.report` — ম্যানেজার, নিরীক্ষক, মালিক)। দ্বিতীয়
             * দলটার নিজের ইনবক্স খালি, কিন্তু তাঁদেরই ব্যক্তি-ছাঁকনিটা
             * দরকার।
             *
             * ⓘ `can:approval.decide` বসিয়ে রাখলে **যিনি কোনো ছকে নেই
             * তিনি পাতাটাই খুলতে পারতেন না** — অর্থাৎ ছাঁকনিটা ঠিক
             * তাঁদের জন্যই অদৃশ্য হত যাঁদের জন্য বানানো।
             *
             * ⓘ `forward`-ও এই একই চাবিতে: যিনি সই দিতে পারেন কেবল
             * তিনিই সেটা অন্যকে দিতে পারেন। ⛔ আলাদা চাবি দিলে এমন কেউ
             * কাগজ পাঠাতে পারতেন যিনি নিজে ওটায় সই দিতেই পারতেন না।
             */
            /*
             * ⛔ `bulkApprove` এই তালিকায় না থাকায় রুটটা খোলা ছিল।
             *
             * ⚠️ মেনুতে বোতামটা লুকানো থাকলেও লগইন করা যে কেউ
             * সরাসরি POST করতে পারতেন — আর একসাথে একশোটা কাগজে
             * সই দেওয়ার চেয়ে খারাপ আর কিছু নেই।
             *
             * ⓘ [[BulkApproval]] প্রতিটা সারি আলাদা করে `canDecide()`
             * দিয়ে যেত, তাই কাগজ পাশ হত না — তবু দরজাটা খোলা
             * থাকা আর দরজাটা বন্ধ থাকা এক কথা নয়।
             *
             * ⭐ ধরা পড়েছে [[EveryRouteIsGuardedTest]] লাল হয়ে — আমার
             * নিজের কোনো দাবি এটা ধরত না, কারণ প্রতিটাতেই মানুষটার
             * কোনো না কোনো চাবি ছিল।
             */
            new Middleware('can:approval.decide', only: ['approve', 'reject', 'sendBack', 'forward', 'bulkApprove', 'bulkReview', 'confirmAll', 'paper']),

            /*
             * ⚠️ `show` এখানে নেই, আর সেটা ইচ্ছাকৃত।
             *
             * পাতাটা **তিন ধরনের** মানুষ খোলেন: যিনি অনুরোধ করেছেন,
             * যিনি সিদ্ধান্ত দেবেন, আর যিনি নিরীক্ষা করেন
             * (`approval.report` — রিপোর্টের সারি থেকে এসে)। একটামাত্র
             * `can:` দিয়ে "এটা বা ওটা" বলা যায় না, আর `approval.view`
             * বসিয়ে রাখলে **রিপোর্টের প্রতিটা সারি নিরীক্ষকের কাছে
             * ৪০৩ দিত** — দেখতে জীবন্ত, চাপলে বন্ধ।
             *
             * তাই সীমাটা `show()`-এর ভেতরে, যেখানে তিনটা প্রশ্নের
             * উত্তর আলাদাভাবে দেওয়া যায়।
             */
            new Middleware('can:approval.view', only: ['withdraw']),
        ];
    }

    /**
     * ⭐ ইনবক্সের চারটা ট্যাব — অনুমোদন পর্দা ভাগ ২, দফা ২ (মালিকের "হ্যাঁ", ২১ অক্টোবর ২০২৬; SAP Fiori "My Inbox")।
     *
     *   waiting  আমার অপেক্ষায় — [[ApprovalEngine::pendingQueryFor()]]
     *   sent     আমার পাঠানো — আমার যে অনুরোধ এখনো খোলা (অপেক্ষায় বা সংশোধনে ফেরত); পুরো ইতিহাস "আমার অনুরোধ" পাতায়
     *   done     আমি অনুমোদন দিয়েছি — যেগুলোয় আমার অনুমোদনের সারি আছে
     *   behalf   অন্যের হয়ে — দায়িত্ব হস্তান্তরে আমার কাছে আসা অপেক্ষার কাগজ ([[ApprovalEngine::standInQueryFor()]])
     */
    public const TABS = ApprovalInbox::TABS;

    /** ⭐ সাজানো — দফা ৩: দেরি আগে (অপেক্ষার ডিফল্ট), নতুন আগে, অঙ্ক ধরে (বড় আগে) */
    public const SORTS = ApprovalInbox::SORTS;

    /**
     * ⭐ অঙ্কের ছাঁকনি — দফা ৩। [নিচের সীমা, ওপরের সীমা) — নিচেরটা ধরে, ওপরেরটা নয়, তাই কোনো অঙ্ক দুই ধাপে পড়ে না।
     * ⓘ ধাপগুলো অনুমোদনের নিয়মের চেনা সীমায় (১০ হাজার, ১ লাখ, ৫ লাখ) — "৫ লাখ বা বেশি" এক রকম (পরিকল্পনার চতুর্থ যাচাই)।
     */
    public const AMOUNT_BANDS = ApprovalInbox::AMOUNT_BANDS;

    /** ⭐ এক পাতায় কয়টা — দফা ৬: আগে ৫০-এ কাটা পড়ত, এখন পাতা বদল আর দুই মোট */
    public const PER_PAGE = 25;

    /**
     * ⭐ অনুমোদনের ইনবক্স — এক পাতায় বাঁয়ে তালিকা, ডানে বেছে নেওয়া কাগজ (অনুমোদন পর্দা ভাগ ২, দফা ১, ২, ৩, ৬, ৭, ৮)।
     *
     * ⓘ ডানের কাগজ [[detailFor()]]-এর — কাগজের নিজের পাতা ([[show()]]) ঠিক একই তথ্য দেখায়, তাই দুই জায়গা কখনো দুই কথা বলে না।
     * ⓘ অনুমোদন দিলে পরের কাগজ নিজে খোলে: ফর্মের সাথে তালিকার পরের সারিটা যায় ([[nextAfterDecision()]])।
     */
    public function index(Request $request): View
    {
        /** @var User $user */
        $user = $request->user();

        /*
         * ⛔ পাতাটা খোলার চাবি — আর এটা ফসকে গিয়েছিল।
         *
         * রুট থেকে `can:approval.decide` তোলা হয়েছিল কারণ নিরীক্ষককেও
         * ঢুকতে দিতে হবে, **কিন্তু ভেতরে কিছু বসানো হয়নি** — অর্থাৎ
         * কয়েক ঘণ্টা লগইন করা যে কেউ গোটা কোম্পানির অপেক্ষমাণ তালিকা
         * খুলতে পারতেন, অঙ্ক ও অনুরোধকারীসহ।
         *
         * ⚠️ ধরা পড়েছে `EveryRouteIsGuarded` লাল হয়ে — আর ওটাই প্রমাণ
         * করে কেন গার্ডটা আছে: আমার নিজের কোনো টেস্ট এটা ধরত না, কারণ
         * প্রতিটাতেই মানুষটার কোনো না কোনো চাবি ছিল।
         */
        /*
         * ⭐ ছকের বাইরের সই — সবসময় দ্বিতীয় একজনের (নকশা দফা #৬, ২১ অক্টোবর ২০২৬; [[SignaturesWaitingElsewhere]])।
         * ⓘ যাঁর জন্য এমন সই অপেক্ষায়, তিনি `approval.decide` ছাড়াও বাক্সটা খোলেন — কেবল নিজের সারি দেখতে; সারিগুলো মডিউল
         * নিজে ছাঁকে (চাবি, নাগাল, যিনি চেয়েছেন তিনি নন)।
         */
        $elsewhere = app(SignaturesWaitingElsewhere::class)->waitingFor($user);

        abort_unless($user->can('approval.decide') || $user->can('approval.report') || $elsewhere !== [], 403);

        /*
         * কার ইনবক্স — নিজের, নাকি অন্য কারো?
         *
         * ── কেন এটা `approval.report`-এর পেছনে ──────────────────────
         * "রহিমের অপেক্ষায় কী কী" জানা মানে **রহিমের কাজের চাপ জানা** —
         * ম্যানেজার, নিরীক্ষক ও মালিকের প্রশ্ন, সহকর্মীর নয়।
         *
         * ⚠️ অনুমতি না থাকলে প্যারামিটারটা চুপচাপ উপেক্ষা করা হয় না —
         * ওটা থাকলে ৪০৩। নাহলে কেউ ঠিকানায় `?person=7` বসিয়ে দেখতেন
         * নিজেরই তালিকা, আর ভাবতেন রহিমেরটা দেখছেন।
         */
        $subject = $user;
        $signers = [];

        if ($user->can('approval.report')) {
            $signers = $this->theSigners();

            $chosen = (int) $request->query('person', 0);

            if ($chosen > 0 && $chosen !== $user->id) {
                abort_unless(isset($signers[$chosen]), 404);

                $subject = User::query()->whereHas('companies', fn ($q) => $q->whereKey(CompanyContext::id()))->findOrFail($chosen);
            }
        } elseif ($request->query('person') !== null) {
            abort(403);
        }

        $own = $subject->is($user);

        /*
         * ⭐ ট্যাবের প্রশ্নগুলো — অন্যের ইনবক্স দেখার সময় কেবল "অপেক্ষায়"। ⓘ রহিমের পাঠানো বা রহিমের দেওয়া অনুমোদন জানার
         * জায়গা রিপোর্ট; ইনবক্সে সেটা দেখালে নিরীক্ষক আর সহকর্মীর প্রশ্ন গুলিয়ে যেত।
         */
        $tabs = $this->tabQueries($subject, $own);
        $tab = PhoneInput::text($request, 'tab', 'waiting');
        $tab = isset($tabs[$tab]) ? $tab : 'waiting';

        $branch = (int) $request->query('branch', 0);
        $band = PhoneInput::text($request, 'amount', '');
        $band = isset(self::AMOUNT_BANDS[$band]) ? $band : '';
        $sort = PhoneInput::text($request, 'sort', '');
        $sort = in_array($sort, self::SORTS, true) ? $sort : (in_array($tab, ['waiting', 'behalf'], true) ? 'late' : 'new');

        /*
         * ⓘ খোঁজা, শাখা আর অঙ্ক — পুরো তালিকা ছাঁকে, কাজের চিপের সংখ্যাও তার পরে গোনা। ⚠️ কাজ আর দেরি বাছে, চিপের সংখ্যা কমায় না
         * (নিচে), নাহলে "ক্রয়" বাছার পর বাকি চিপ শূন্য দেখাত।
         */
        $filtered = $this->narrowed(
            self::searched(clone $tabs[$tab], PhoneInput::text($request, 'q', '')),
            $branch,
            $band,
        );
        // ⭐ কবে চাওয়া হয়েছে — চিপের সংখ্যা আর মোটও এর পরে গোনা (মালিক, ৩১ ডিসেম্বর ২০২৬; [[Standard]])
        $filtered = $filtered->tap(Standard::on(dates: 'created_at', dateLabel: (string) __('core.list_filter.date')));

        /*
         * কাজ ধরে চিপ — §২.২।
         *
         * ⓘ গোনাটা ডাটাবেজে, group-by দিয়ে — সারি না তুলেই পুরো তালিকার হিসাব (১২ সেপ্টেম্বর ২০২৬)।
         * ⛔ `reorder()` — গোনার কোয়েরিতে ক্রমের কোনো মানে নেই, আর ক্রম ধরে সাজানো একটা group-by কড়া MySQL সরাসরি খারিজ করে
         * (ONLY_FULL_GROUP_BY)।
         */
        $counts = (clone $filtered)
            ->reorder()
            ->withoutEagerLoads()
            ->select('module')
            ->selectRaw('COUNT(*) as tally')
            ->groupBy('module')
            ->pluck('tally', 'module');

        $selected = trim(PhoneInput::text($request, 'module', ''));

        $modules = [];

        foreach ($this->flows->choices() as $code => $entry) {
            if ($counts->has($code) || $code === $selected) {
                $modules[$code] = ['label' => $entry['label'], 'count' => (int) $counts->get($code, 0)];
            }
        }

        /*
         * ⭐ দেরির ছাঁকনি — ২৪ সেপ্টেম্বর ২০২৬। ⓘ শর্তটা একটাই জায়গায় ([[lateOnes]]): চিপের সংখ্যা, সারি আর মোট — তিনটাই।
         */
        $late = $request->boolean('late');

        $lateCount = self::lateOnes((clone $filtered)->reorder()->withoutEagerLoads())->count();

        $list = self::lateOnes(
            (clone $filtered)->when($selected !== '', fn ($q) => $q->where('module', $selected)),
            $late,
        );

        /*
         * ⭐ দুই মোট — দফা ৬: নিচে "এই পাতার মোট" আর "সবগুলোর মোট"। ⓘ সবগুলোর মোট ডাটাবেজে (DECIMAL-এর যোগ, কোনো ভাসমান সংখ্যা
         * নেই), পাতার মোট পাতার সারি থেকে bcmath-এ ([[Money::sumOf()]])। ⛔ দুইটা একই সংখ্যা হলে, অর্থাৎ এক পাতাতেই সব, তাও দুই
         * লাইনেই লেখা — "সব Nটার মোট" দেখে পাঠক জানেন আর কিছু বাকি নেই।
         */
        $visibleTotal = (clone $list)->reorder()->withoutEagerLoads()->count();
        $sumAll = Money::round((string) ((clone $list)->reorder()->withoutEagerLoads()->sum('amount') ?? '0'));

        $approvals = self::sorted($list, $sort)
            ->paginate(PerPage::of(self::PER_PAGE))
            ->withQueryString();

        $rows = $approvals->getCollection();
        $sumPage = Money::sumOf($rows, fn (Approval $a) => (string) ($a->amount ?? '0'));

        /*
         * ⭐ "আমি অনুমোদন দিয়েছি"-র তালিকায় নিজের সিদ্ধান্ত — কখন, কী, কী মন্তব্যে (মালিক, ৭ নভেম্বর ২০২৬, নমুনা ২)। ⓘ পাতার সারিগুলোর
         * একবারে; একই কাগজে একাধিক ধাপে সিদ্ধান্ত থাকলে শেষেরটা।
         */
        $myDecisions = $tab === 'done'
            ? ApprovalDecision::query()->whereIn('approval_id', $rows->pluck('id'))->where('user_id', $subject->id)
                ->orderByDesc('decided_at')->orderByDesc('id')->get()->unique('approval_id')->keyBy('approval_id')
            : collect();

        /*
         * ⭐ ডানের কাগজ — বেছে নেওয়াটা (`?open=`), নাহলে তালিকার প্রথমটা (দফা ১)। ⓘ বেছে নেওয়া কাগজ এই পাতায় না থাকলেও খোলে, যদি
         * পাঠকের দেখার অধিকার থাকে ([[detailFor()]]-এর একই তিন প্রশ্ন); না থাকলে প্রথমটা — খালি ৪০৩ নয়, কারণ ঠিকানাটা ইনবক্সের।
         */
        $openId = (int) $request->query('open', 0);
        $opened = $openId > 0
            ? ($rows->firstWhere('id', $openId) ?? Approval::query()->with('requester')->find($openId))
            : null;
        $detail = $opened !== null ? $this->detailFor($opened, $user) : null;

        if ($detail === null && $rows->isNotEmpty()) {
            $opened = $rows->first();
            $detail = $this->detailFor($opened, $user);
        }

        return view('approval::inbox.index', [
            'menu' => $this->menu->forUser($user),
            'approvals' => $approvals,

            /*
             * ⭐ কার · কী বাবদ · কোথায় — ২০ সেপ্টেম্বর ২০২৬। কাগজগুলো ধরন ধরে একবারে তোলা হয় ([[ApprovalFacts]]), সারি ধরে নয়।
             * ⓘ দেয়াল তোলা কেবল নিজের সারিতে — অন্যের সারি দেখা রিপোর্ট-পাঠক নিজের দেয়ালেই ([[ApprovalFacts::VIEW_WALLS]])
             */
            'facts' => $this->facts->of($rows, $own, $board = self::boardLook($user)),
            // ⭐ the kind-grouped board — only rose, navy and blue ([[BOARD_LOOKS]])
            'board' => $board,
            // ⭐ ছকের বাইরের সই — কেবল নিজের বাক্সে, অন্যের বাক্স দেখার সময় নয়
            'elsewhere' => $own ? $elsewhere : [],
            'visibleTotal' => $visibleTotal,
            'sumAll' => $sumAll,
            'sumPage' => $sumPage,
            'myDecisions' => $myDecisions,
            'labels' => $this->flows->labels(),
            'modules' => $modules,
            'selected' => $selected,
            // "সব" চিপের সংখ্যা — সবসময় পুরো (ছাঁকা) তালিকার, কাজের চিপ নির্বিশেষে
            'total' => (int) $counts->sum(),

            'tab' => $tab,
            'tabCounts' => collect($tabs)->map(fn ($q) => (clone $q)->reorder()->withoutEagerLoads()->count())->all(),
            'branch' => $branch,
            'branches' => $this->branchChoices(),
            'band' => $band,
            'sort' => $sort,

            /*
             * ব্যক্তির তালিকা — কেবল যাঁর অনুমতি আছে তাঁর জন্য। ⚠️ "সবাই" বলে কোনো বিকল্প নেই: "সবার অপেক্ষমাণ" প্রশ্নটার উত্তর
             * **রিপোর্টের**, ইনবক্সের নয় — দুই জায়গায় রাখলে সংখ্যা দুইটা একদিন আলাদা হত।
             */
            'signers' => $signers,
            'person' => $own ? 0 : $subject->id,
            'personName' => $subject->name,

            /*
             * ⭐ প্রতিটা সারির ঘড়ির অবস্থা আর শেষ সময় — পর্দা নিজে হিসাব করে না ([[ApprovalSla]]); ⓘ ধাপ "২ / ৩ · ম্যানেজার"
             * ইঞ্জিনের ধাপ থেকে ([[stepsOf()]]), দফা ৭ আর ৮।
             */
            'sla' => $rows->mapWithKeys(fn (Approval $a) => [$a->id => $this->sla->stateOf($a)])->all(),
            'steps' => $this->stepsOf($rows),
            'standIns' => $this->standInsOf($rows, $user, $own),
            'deadlines' => $rows->mapWithKeys(fn (Approval $a) => [$a->id => $this->deadlineOf($a)])->all(),

            'late' => $late,
            'lateCount' => $lateCount,

            /*
             * ⭐ কোন সারিগুলো একসাথে অনুমোদন দেওয়া যায় — মালিকের সিদ্ধান্ত ৫। ⓘ কেবল নিজের অপেক্ষার তালিকায়; তবু
             * [[BulkApproval]] সার্ভারেও আলাদা করে দেখে — লুকানো একটা চেকবক্স হাতে বানিয়ে পাঠানো যায়।
             */
            'bulkable' => $own && in_array($tab, ['waiting', 'behalf'], true)
                // ⛔ আর মডিউল যে কাজ একটা একটা করে চায় (`no_bulk`; fe, ২১ অক্টোবর ২০২৬)
                ? $rows->reject(fn (Approval $a) => $this->bulk->movesMoney($a) || $this->bulk->oneByOne($a))->pluck('id')->all()
                : [],

            'opened' => $opened,
            'detail' => $detail,
            'nextId' => $opened !== null ? self::nextAfterDecision($rows, (int) $opened->id) : null,
        ]);
    }

    /** ⓘ নিয়মটা [[ApprovalInbox::tabQueries()]]-এ — ওয়েব আর ফোন একই জায়গা থেকে পড়ে (দফা ২১) */
    private function tabQueries(User $subject, bool $own): array
    {
        return $this->inbox->tabQueries($subject, $own);
    }

    /** ⓘ নিয়মটা [[ApprovalInbox::narrowed()]]-এ — ওয়েব আর ফোন একই জায়গা থেকে পড়ে (দফা ২১) */
    private function narrowed($query, int $branch, string $band)
    {
        return $this->inbox->narrowed($query, $branch, $band);
    }

    /** ⓘ নিয়মটা [[ApprovalInbox::sorted()]]-এ — ওয়েব আর ফোন একই জায়গা থেকে পড়ে (দফা ২১) */
    private static function sorted($query, string $sort)
    {
        return ApprovalInbox::sorted($query, $sort);
    }

    /**
     * ⭐ অনুমোদন দেওয়ার পরে কোন কাগজ খুলবে — দফা ১: তালিকায় ঠিক পরেরটা, শেষেরটা হলে আগেরটা, একটাই থাকলে কিছুই নয়।
     *
     * @param  Collection<int, Approval>  $rows
     */
    private static function nextAfterDecision($rows, int $id): ?int
    {
        $ids = $rows->pluck('id')->map(fn ($v) => (int) $v)->values()->all();
        $at = array_search($id, $ids, true);

        if ($at === false) {
            return $ids[0] ?? null;
        }

        return $ids[$at + 1] ?? $ids[$at - 1] ?? null;
    }

    /** ⓘ নিয়মটা [[ApprovalInbox::stepsOf()]]-এ — ওয়েব আর ফোন একই জায়গা থেকে পড়ে (দফা ২১) */
    private function stepsOf($rows): array
    {
        return $this->inbox->stepsOf($rows);
    }

    /** ⓘ নিয়মটা [[ApprovalInbox::standInsOf()]]-এ — ওয়েব আর ফোন একই জায়গা থেকে পড়ে (দফা ২১) */
    private function standInsOf($rows, User $user, bool $own): array
    {
        return $this->inbox->standInsOf($rows, $user, $own);
    }

    /**
     * ⭐ শাখার তালিকা — ছাঁকনির জন্য, এই কোম্পানির (দফা ৩)।
     *
     * @return array<int, string>
     */
    private function branchChoices(): array
    {
        return Branch::query()
            ->ordered()
            ->get()
            ->mapWithKeys(fn ($b) => [(int) $b->id => (string) $b->name()])
            ->all();
    }

    /** ⓘ নিয়মটা [[ApprovalInbox::lateOnes()]]-এ — ওয়েব আর ফোন একই জায়গা থেকে পড়ে (দফা ২১) */
    private static function lateOnes($query, bool $only = true)
    {
        return ApprovalInbox::lateOnes($query, $only);
    }

    /**
     * ⓘ এই কোম্পানির সইকারীরা — সংজ্ঞাটা এখন ইঞ্জিনে।
     *
     * ── ⚠️ কেন সরানো হলো, ২২ সেপ্টেম্বর ২০২৬ ────────────────────────
     * ফরওয়ার্ড বসানোর সময় ঠিক এই তালিকাটাই দ্বিতীয়বার দরকার হলো —
     * *"কার কাছে পাঠানো যায়"*। ⛔ দুই জায়গায় দুইবার লিখলে একদিন
     * একটা বদলাত আর অন্যটা পুরনো নিয়মে চলত, আর পার্থক্যটা **নীরব**
     * হত: ইনবক্স একজনকে দেখাত, বাছাইয়ের তালিকা আরেকজনকে।
     *
     * @return array<int, string>
     */
    private function theSigners(): array
    {
        return $this->engine->signers();
    }

    /** আমার করা অনুরোধগুলো — নতুন আগে। */
    /** ⓘ নিয়মটা [[ApprovalInbox::searched()]]-এ — ওয়েব আর ফোন একই জায়গা থেকে পড়ে (দফা ২১) */
    private static function searched($query, string $term)
    {
        return ApprovalInbox::searched($query, $term);
    }

    /** নিজের পাঠানো আর আটকে থাকা কাগজের ছাঁকনি — তারিখ, মডিউল, অবস্থা */
    private function ownListFilters(bool $withStatus): FilterSet
    {
        $modules = Approval::query()->distinct()->orderBy('module')->pluck('module')->filter()
            ->mapWithKeys(fn ($m) => [$m => $this->flows->choices()[$m]['label'] ?? $m])->all();

        return Columns::set([
            Columns::between(__('core.table.date'), 'created_at'),
            Columns::is('module', __('approval::field.module'), 'module', $modules),
            $withStatus ? Columns::is('state', __('approval::field.status'), 'status', collect([Approval::PENDING, Approval::APPROVED, Approval::REJECTED, Approval::RETURNED, Approval::CANCELLED])
                ->mapWithKeys(fn ($v) => [$v => __('approval::status.'.$v)])->all()) : null,
        ]);
    }

    public function mine(Request $request): View
    {
        // ⭐ সব তালিকার একই ছাঁকনি, ডান পাশের প্যানেলে (মালিকের অডিট, ২৫ নভেম্বর ২০২৬; [[Columns]])
        $base = fn () => self::searched(Approval::query(), PhoneInput::text($request, 'q', ''))
            ->where('requested_by', $request->user()?->id);
        $filters = $this->ownListFilters(withStatus: true);
        $approvals = $base();
        $filters->apply($approvals, $request);
        // ⭐ পুরো বারের সাজানো ([[ListSort]], ২৭ নভেম্বর ২০২৬) — প্রথমটা আগের ক্রম
        // ⓘ ক্রম একই প্রশ্নে বসে — ফেরত মান নয়, $approvals-ই চলে, তাই তার ধরন (Approval) হারায় না (PHPStan, ২৮ নভেম্বর ২০২৬)
        $approvals = $approvals->with(['decisions.user']);
        ListSort::apply($approvals, $request, ['newest' => ['id', 'desc'], 'oldest' => ['id', 'asc']]);
        $approvals = $approvals
            ->paginate(PerPage::of())->withQueryString();

        return view('approval::inbox.mine', [
            'filters' => Panel::of($filters, $base, $request),
            'menu' => $this->menu->forUser($request->user()),
            'labels' => $this->flows->labels(),
            'approvals' => $approvals,
            // ⭐ কাগজের নম্বর আর পক্ষ — মালিক, ১৯ অক্টোবর ২০২৬; নিজের অনুরোধ, তাই দেয়াল তোলা ([[ApprovalFacts::VIEW_WALLS]])
            'facts' => $this->facts->of($approvals->getCollection(), true),
        ]);
    }

    /**
     * ⭐ সই হয়েছে, পোস্ট হয়নি — মালিক, ১১ অক্টোবর ২০২৬ (ক): শেষ সইয়ে কাগজ নিজেই পোস্ট হয়, যা আটকায় তা এখানে
     * ([[SignedButNotPosted]])। ⓘ সই দেন বা রিপোর্ট দেখেন যিনি — গোটা কোম্পানির; বাকিরা নিজের পাঠানো কাগজ — প্রশ্নটা
     * সেবার ভেতরে, তাই যেকোনো লগইন করা মানুষ পাতা খোলেন কিন্তু অন্যের কাগজ দেখেন না।
     */
    public function signedUnposted(Request $request): View
    {
        $signed = app(SignedButNotPosted::class);

        $base = fn () => self::searched($signed->query($request->user()), PhoneInput::text($request, 'q', ''));
        $filters = $this->ownListFilters(withStatus: false);
        $approvals = $base();
        $filters->apply($approvals, $request);
        $approvals = $approvals->with(['decisions.user'])
            ->orderByDesc('decided_at')
            ->paginate(PerPage::of())->withQueryString();

        return view('approval::inbox.mine', [
            'filters' => Panel::of($filters, $base, $request),
            'papers' => $signed->papers($request->user()),
            'menu' => $this->menu->forUser($request->user()),
            'labels' => $this->flows->labels(),
            'heading' => __('approval::menu.signed_unposted'),
            'emptyText' => __('approval::message.no_signed_unposted'),
            'approvals' => $approvals,
            /*
             * ⭐ নম্বরের পাশে পক্ষ — মালিক, ১৯ অক্টোবর ২০২৬। ⓘ দেয়াল তোলা: তালিকাটা আগেই বেছেছে কে কী দেখেন (সইকারী/রিপোর্ট —
             * গোটা কোম্পানি, বাকিরা নিজের পাঠানো; [[SignedButNotPosted::papers()]]), আর নম্বর ঐ একই দেয়াল-ছাড়া পথে আসে।
             */
            'facts' => $this->facts->of($approvals->getCollection(), true),
        ]);
    }

    public function paper(Request $request, int $approval): Response
    {
        /** @var User $user */
        $user = $request->user();
        $detail = $this->detailFor(Approval::query()->findOrFail($approval), $user);

        // ⛔ the same two questions as the paper beside it: may this person open the record, and read the paper itself
        abort_if($detail === null || $detail['documentHidden'], 403);
        abort_unless($detail['document'] instanceof Model, 404);

        return app(PaperPreview::class)->render($detail['document']);
    }

    public function show(Request $request, int $approval): View
    {
        /** @var User $user */
        $user = $request->user();

        $entry = Approval::query()->with(['requester', 'decisions.user', 'decisions.forwardedTo'])->findOrFail($approval);

        $detail = $this->detailFor($entry, $user);

        abort_if($detail === null, 403);

        return view('approval::inbox.show', [
            'menu' => $this->menu->forUser($user),
            ...$detail,

            /*
             * ⭐ আগের আর পরের কাগজ — কেবল যিনি অনুমোদন দিতে পারেন।
             *
             * ⓘ নিরীক্ষক বা অনুরোধকারীর কাছে *"পরেরটা"* কথাটারই কোনো অর্থ নেই — তাঁদের কোনো সারি নেই। ⛔ তবু তীর দুইটা দেখালে
             * সেগুলো মৃত বোতাম হত।
             */
            ...$this->neighboursOf($entry, $user, $detail['canDecide']),
        ]);
    }

    /**
     * ⭐ একটা কাগজের পুরো ছবি — কাগজের নিজের পাতা ([[show()]]) আর ইনবক্সের ডান দিক ([[index()]]) দুই জায়গাতেই, অনুমোদন পর্দা
     * ভাগ ২, দফা ১। ⛔ দুই জায়গায় আলাদা করে বানালে একদিন ইনবক্সের ডানে এক অঙ্ক আর পাতায় আরেক অঙ্ক দেখাত।
     *
     * ⓘ পাঠক পাতাটা খুলতেই না পারলে `null` — ডাকা পক্ষ ঠিক করে ৪০৩ দেবে ([[show()]]) নাকি তালিকার প্রথমটা খুলবে ([[index()]])।
     *
     * @return array<string, mixed>|null
     */
    /**
     * ⭐ "এই পক্ষের আগের কাগজ" — the party's open papers, newest first, each linked (owner, 23 Nov 2026: every number and
     * amount links to its source).
     *
     * ⓘ The modules answer ([[PartyOpenBills]] — sales today); a party no module knows gives an empty box, never a guess.
     * ⓘ The paper being signed is left out — it is already the whole right side.
     *
     * @return list<array{no: string, date: ?string, amount: string, url: ?string}>
     */
    private function partyPapersOf(string $type, int $id, ?object $document): array
    {
        try {
            $bills = app(PartyOpenBills::class)->openBills($type, $id, 6);
        } catch (\Throwable $e) {
            report($e);

            return [];
        }

        $drill = app(DrillResolver::class);
        $out = [];

        foreach ($bills as $bill) {
            $source = (string) ($bill['against_type'] ?? '');
            $billId = (int) ($bill['id'] ?? 0);

            if ($document instanceof Model
                && method_exists($document, 'drillSourceType')
                && $document::drillSourceType() === $source && (int) $document->getKey() === $billId) {
                continue;
            }

            $paper = $source !== '' && $billId > 0 ? $drill->resolve($source, $billId) : null;
            $route = $paper?->drillRoute();

            $out[] = [
                'no' => (string) ($bill['no'] ?? ''),
                'date' => $bill['date'] ?? null,
                'amount' => (string) ($bill['outstanding'] ?? '0'),
                'url' => isset($route[0]) && Route::has($route[0]) ? route($route[0], $route[1] ?? []) : null,
            ];

            if (count($out) === 5) {
                break;
            }
        }

        return $out;
    }

    private function detailFor(Approval $entry, User $user): ?array
    {
        $entry->loadMissing(['requester', 'decisions.user', 'decisions.forwardedTo', 'decisions.onBehalfOf']);

        /*
         * ── তিনটা আলাদা প্রশ্ন, আর ওদের এক করা যাবে না ──────────────
         *
         *   পাতাটা খোলা যাবে?      নিজের · সিদ্ধান্তদাতা · নিরীক্ষক
         *   কাগজটা দেখা যাবে?      নিজের · সিদ্ধান্তদাতা — নিরীক্ষক নয়
         *   বোতাম চাপা যাবে?       কেবল সিদ্ধান্তদাতা
         *
         * ── কেন নিরীক্ষক কাগজটা দেখেন না ────────────────────────────
         * `approval.report` দেয় অনুমোদনের **রেকর্ড** — কে চেয়েছে, কোন
         * স্তরে, কে কী মন্তব্যে সিদ্ধান্ত দিয়েছেন। ওটা নিরীক্ষার জিনিস,
         * আর ওই সংখ্যাগুলো রিপোর্টে এমনিতেই আছে।
         *
         * ⛔ কিন্তু নিচের কাগজটা আলাদা। `documentOf()` গোটা নথিটা তুলে
         * আনে — ক্রয় বিল, উত্তোলন, **আর বেতনের রান**। রেকর্ডের সাথে
         * ওটাও দিয়ে দিলে যে ম্যানেজারের `approval.report` আছে অথচ
         * HR-এর কিছুই নেই, তিনি অনুমোদনের পাতা দিয়ে **বেতনের কাগজ**
         * দেখে ফেলতেন — আর কোনো ত্রুটি আসত না।
         *
         * ⚠️ ধরাও পড়ত না: পরীক্ষা করা হত এমন একজনকে দিয়ে যাঁর দুইটা
         * অনুমতিই আছে। **যাঁর অনুমতি নেই তাঁকে দিয়ে না দেখলে অনুমতির
         * ফাঁক দেখা যায় না।**
         */
        $mine = $entry->requested_by === $user->id;
        $canDecide = $this->engine->canDecide($entry, $user);
        $auditing = $user->can('approval.report');

        /*
         * ⭐ চতুর্থ দল — খবর যাঁকে এই পাতায় পাঠিয়েছে (fe-র নিয়ম, ২৪ অক্টোবর ২০২৬: "খবর যাঁকে কাগজে পাঠায় তিনি সেটা খোলেন;
         * না পারলে কারণটা বাংলায় দেখেন — খালি ৪০৩ কখনো নয়")। ⛔ আগে উপরে-পাঠানোর গন্তব্য যাঁর সীমা ছোট, মনে-করানো পাওয়া
         * সইকারী যাঁর কাগজ অন্যজনের হাতে, বা সীমার বাইরের সইকারী খবর চাপলেই ৪০৩ পেতেন — কেন, কেউ বলত না।
         * ⓘ পড়ার ছাড় কেবল **নিজের খবরে** — `approval.view` থাকলেই নয়; আর সই দেওয়া আগের মতোই কেবল [[ApprovalEngine::canDecide()]]।
         * কাগজটা (`$document`) এঁরা নিরীক্ষকের মতোই দেখেন না — রেকর্ড আর "কেন পারছেন না", এটুকুই।
         */
        $sentHere = ! ($mine || $canDecide || $auditing) && $this->sentHere($entry, $user);

        if (! ($mine || $canDecide || $auditing || $sentHere)) {
            return null;
        }

        /*
         * ⭐ মালিক (সুপার অ্যাডমিন) সব কাগজ খোলেন — সিদ্ধান্তের পরেও (মালিক, ১০ নভেম্বর ২০২৬: "মালিক সব কিছুই দেখতে পারবে, সব কিছুই
         * করতে পারবে")। ⛔ আগে অনুমোদন শেষ হলেই `canDecide` মিথ্যা, আর যিনি চাননি তাঁর কাছে কাগজ বন্ধ — মালিক নিজে অনুমোদন দিয়ে
         * RCV-0440/0441 খুলতে গিয়ে "খোলার অনুমতি আপনার নেই" দেখলেন, অথচ ওই দুটো পোস্ট হয়নি আর কারণটা কাগজেই।
         */
        $owner = $user->roles->contains('name', PermissionSyncer::SUPER_ADMIN_ROLE);
        $mayReadDocument = $mine || $canDecide || $owner;

        $document = $mayReadDocument ? $this->documentOf($entry) : null;

        $steps = $this->stepsOf(collect([$entry]))[(int) $entry->id];

        return [
            'approval' => $entry,

            // ⭐ "ধাপ ২ / ৩ · ম্যানেজার" — তালিকার অবিকল একই হিসাব (দফা ৮)
            'step' => $steps,
            'deadline' => $this->deadlineOf($entry),

            // ⭐ টাকা কথায় — দফা ৬, বিস্তারিতের মাথায় (অঙ্কের নিচে নয়, পাশে বন্ধনীতে, পরিকল্পনার ছবির মতো)
            'amountWords' => $entry->amount === null ? null : AmountInWords::of((string) $entry->amount),

            // ⭐ কার হয়ে অনুমোদন দেবেন — কেবল যিনি দিতে পারেন (দফা ২)
            'standInFor' => $canDecide && ($for = $this->engine->standInFor($entry, $user)) !== null
                ? (string) User::query()->whereKey($for)->value('name')
                : null,

            /*
             * ⛔ পর্দায় যে অঙ্কটা লেখা, সেটা **সই চাওয়ার দিনের** অঙ্ক।
             *
             * ── ⚠️ কেন এটা বলা দরকার, ২২ সেপ্টেম্বর ২০২৬ ────────────
             * অনুমোদন পাওয়ার অপেক্ষায় থাকা কাগজ **খসড়াই থাকে, আর খসড়া
             * সম্পাদনা করা যায়**। ⓘ `approvals.amount` বসে অনুরোধের
             * সময়, তারপর আর বদলায় না।
             *
             * ⛔ ফলে সইকারী ৫০ হাজার দেখে সই দিতে পারতেন, অথচ কাগজটা
             * ততক্ষণে ৫ লাখ। ⚠️ টাকাটা পাশ হয় না — [[Approval::covers()]]
             * পোস্টের সময় আটকায় — কিন্তু **মানুষটা ভুল সংখ্যা দেখে সই
             * দিয়েছেন**, আর খাতায় তাঁর নামই থাকে।
             *
             * ── ⓘ কেন `updated_at`, অঙ্ক মিলিয়ে নয় ─────────────────
             * ইনবক্স সতেরো রকম কাগজ দেখায়, আর "অঙ্ক" প্রত্যেকটায় আলাদা
             * ঘরে থাকে। ⚠️ ওদের নাম জানতে গেলে কোরকে প্রতিটা মডিউলের
             * ভিতরে তাকাতে হত (§১৯.৭)। ⭐ "কাগজটা কি নড়েছে" প্রশ্নটার
             * উত্তর সব কাগজেই একভাবে আছে।
             *
             * ⚠️ তাই মাঝে মাঝে মিথ্যা সতর্কতা আসবে — সম্পর্কিত সারি
             * সেভ হলেও `updated_at` নড়ে। ⓘ সেটা মেনে নেওয়া হলো: এই
             * ভুলটা মানুষকে **তাকাতে** বলে, আর উল্টো ভুলটা তাঁকে না
             * জানিয়ে সই করায়।
             */
            /*
             * ⭐ ছাপ থাকলে ছাপ মিলিয়ে (১৩ অক্টোবর ২০২৬) — ⛔ `updated_at` সারির বদল (খাত, অঙ্ক) দেখত না, সইকারী "বদলায়নি" ভেবে সই
             * দিতেন। ছাপ না থাকলে বা মেলানো না গেলে উপরের ঘড়ির নিয়মই ([[DocumentFingerprint::changedSinceAsked()]])।
             */
            'changedSinceAsked' => $document !== null
                && app(DocumentFingerprint::class)->changedSinceAsked($entry, $document),
            'labels' => $this->flows->labels(),
            'document' => $document,

            /*
             * "নেই" আর "আপনার জন্য নয়" — পর্দাটা দুইটাকে এক দেখাতে
             * পারে না, তাই আলাদা একটা পতাকা। খালি ঘর দেখে নিরীক্ষক
             * ভাববেন কাগজটা মুছে গেছে, আর সেটা মিথ্যা।
             */
            'documentHidden' => ! $mayReadDocument,

            // ⭐ "দেখুন" — ছাপলে যে কাগজ বেরোয় সেটা; ছাপার কাগজ না থাকলে null, তখন আগের জানালাই
            'printView' => $document !== null && $user->can('approval.decide')
                && app(PaperPreview::class)->typeOf($document) !== null
                    ? route('approval.inbox.paper', $entry->id) : null,

            'canDecide' => $canDecide,
            // ⭐ "সংশোধনে ফেরত" আলাদা অবস্থায় যায় কি না — না গেলে পুরনো পথ ("না", কারণ: কাগজের ভুল)
            'canSendBack' => $canDecide && $this->engine->canSendBack($entry),

            /*
             * ⭐ কার কাছে পাঠানো যায় — কেবল ছকে নাম থাকা সইকারীরা।
             *
             * ⚠️ নিজেকে বাদ: কাগজটা নিজের হাতেই ফেরত দেওয়ার কোনো মানে
             * নেই, আর তালিকায় নিজের নাম থাকলে কেউ একবার ভুল করবেনই।
             *
             * ⓘ সিদ্ধান্ত দিতে পারেন না এমন কাউকে ফর্মটাই দেখানো হয় না
             * (`$canDecide`), তাই তালিকাটাও তখন খালি।
             */
            'forwardTo' => $canDecide
                ? array_diff_key($this->engine->signers(), [(int) $user->id => true])
                : [],

            // ⓘ স্তর ধরে ধাপের নাম — "ধাপ ২" কে, সেটা বলার জন্য
            'stepNames' => $this->engine->stepNamesFor($entry),

            /*
             * ⭐ ঘড়ির অবস্থা — ইনবক্সের অবিকল একই হিসাব।
             *
             * ⛔ দুই পর্দায় দুই রকম হলে তালিকায় *"সময় পার"* আর
             * খুললে *"সময়ের ভিতরে"* দেখাত — আর মানুষ কোনটাকে
             * বিশ্বাস করবেন বলতে পারতেন না।
             */
            'slaState' => $this->sla->stateOf($entry),

            /*
             * ⭐ যাত্রাপথ — কাগজটা কোথায় আছে, আর কী বাকি।
             *
             * ── ⚠️ সিদ্ধান্তের ইতিহাস এই প্রশ্নের উত্তর দেয় না ────
             * ⓘ ওই ছকটা বলে **যা হয়ে গেছে**। ⛔ কিন্তু যিনি সই দিচ্ছেন
             * তাঁর প্রশ্ন উল্টো: *"আমার পরে আর কয়জন আছেন?"* — কারণ
             * শেষ সইটা দিলে টাকাটা সত্যিই নড়ে।
             *
             * ⚠️ উত্তরটা আজ পর্যন্ত কোথাও লেখা ছিল না — ডাটাবেজে
             * ছিল, পর্দায় নয়।
             */
            'timeline' => $this->timelineOf($entry),

            /*
             * ⭐ পাশের তথ্য — কার, কী বাবদ, কোথায়।
             *
             * ── ⚠️ কেন এগুলো এই পাতায়ই থাকতে হয় ─────────────────
             * ⓘ যিনি সই দিচ্ড়েন তাঁর পরের প্রশ্ন সবসময় একটাই:
             * *"কার কাগজ, কী বাবদ"*। ⛔ উত্তরটা অন্য পর্দায় থাকলে
             * তিনি হয় সেখানে যান আর ফিরে এসে বোতামটা খোঁজেন, নয়
             * **না দেখেই সই দেন** — আর দ্বিতীয়টাই বেশি হয়।
             *
             * ⓘ তথ্যটা ইনবক্সের অবিকল একই সেবা থেকে ([[ApprovalFacts]]),
             * তাই দুই পর্দা কখনো দুই রকম কথা বলতে পারে না।
             *
             * ⚠️ কাগজটা এই পাঠকের জন্য না হলে তথ্যও নয় — নাহলে
             * নিরীক্ষক কাগজটা দেখতে পারতেন না অথচ পাশে ক্রেতার নাম
             * আর অঙ্ক লেখা থাকত।
             */
            'facts' => $mayReadDocument
                ? ($this->facts->of(collect([$entry]), true, self::boardLook($user))[$entry->id] ?? [])
                : [],

            /*
             * ⭐ কাগজের নিজের সইয়ের পাতা — সারি, মাধ্যম, লেনদেন নম্বর — ২৮ সেপ্টেম্বর ২০২৬।
             *
             * ⓘ মালিকের কাজ: সইকারী যেন এই পাতা ছেড়ে না গিয়েই পুরো কাগজটা
             * দেখেন ([[ShowsItselfForSigning]])। ⚠️ `$document` কাগজ দেখার
             * অনুমতি না থাকলে আগেই `null` — তাই নিরীক্ষক সারিও পান না।
             */
            /*
             * ⭐ এক বিক্রি, এক পাতা — চালান, বিল আর জমা একসাথে ([[ApprovalBundles]])।
             * ⓘ কাগজ দেখার অনুমতি না থাকলে দলও নয় — `$document`-এর একই শর্ত।
             */
            'bundle' => $mayReadDocument ? $this->bundleOf($entry) : null,

            'sheet' => $sheet = $document instanceof ShowsItselfForSigning
                ? $document->signingSheet()
                : null,

            /*
             * ⓘ যার কাগজ তার খবর — ফোন, ঠিকানা, বকেয়া, বাকির সীমা। মডিউলগুলো
             * নিজের নিজের অংশ দেয় ([[FactRegistry]], entity `{type}-card`);
             * অনুমোদন কারও ভিতরে তাকায় না।
             */
            'partyCard' => isset($sheet['party'])
                ? app(FactRegistry::class)->forRecord($sheet['party']['type'].'-card', $sheet['party']['id'])
                : [],

            // ⭐ the board's "এই পক্ষের আগের কাগজ" box (sample YRFmwfF7 v5) — only in the three ABOS looks
            'partyPapers' => isset($sheet['party']) && self::boardLook($user)
                ? $this->partyPapersOf((string) $sheet['party']['type'], (int) $sheet['party']['id'], $document)
                : [],

            /*
             * ⭐ পারছি না — কিন্তু **কেন**।
             *
             * ── ⛔ আগে পর্দা একটাই কথা বলত ────────────────────
             * *"আপনার পালা নয়"* — আর সেটা তিনটা আলাদা কারণের
             * উপর একটাই উত্তর হত: অন্য ধাপের কাজ, নিজের অনুরোধ,
             * বা **কর্তৃত্বের সীমা পার**।
             *
             * ⚠️ তৃতীযটা সবচেয়ে খারাপ হয়: মানুষটা ছকে আছেন, তাই
             * তিনি ধরে নেন কাগজটা অন্য কারো কাছে আছে, আর অপেক্ষা
             * করতে থাকেন — কাগজটা কারো কাছে নেই, আর সেটা কেউ বলে না।
             */
            'whyNot' => $canDecide ? null : $this->whyNot($entry, $user, $mine),
        ];
    }

    /**
     * ⭐ এই মানুষের ঘণ্টায় এমন খবর আছে যা এই অনুরোধের পাতায় পাঠায় — মনে করানো, উপরে পাঠানো, অনুরোধের ফল, নিয়মের যোগ করা
     * প্রাপক, যে-ই হোক।
     *
     * ⓘ ঠিকানার শেষটা মিলিয়ে (`/approvals/{id}`), পুরো ঠিকানা নয় — খবর লেখে কখনো সময়সূচি (APP_URL), কখনো ব্রাউজারের অনুরোধ
     * (তার নিজের ঠিকানা); দুইটার শুরু আলাদা হতে পারে। ⓘ খবর নিজের আর দেখার মতো ([[NotificationService::mine()]] — শাখার দেয়ালসহ)।
     */
    private function sentHere(Approval $approval, User $user): bool
    {
        $path = route('approval.inbox.show', $approval->id, false);

        return app(NotificationService::class)->mine($user)
            ->where('url', 'like', '%'.$path)
            ->exists();
    }

    /**
     * ⭐ সই দিতে পারছেন না — তিনটা কারণের মধ্যে কোনটায়।
     *
     * ── ⚠️ ক্রমটা গুরুত্বপূর্ণ ──────────────────────────────
     * ⓘ নিজের অনুরোধ আগে, কারণ সেটাই সবচেয়ে পরিষ্কার উত্তর।
     * তারপর সীমা, কারণ ওটাই সবচেয়ে কম অনুমানযোগ্য।
     *
     * ⛔ সীমার কথাটা শুধু তাঁকে বলা হয় যিনি সত্যিই ওই ধাপে
     * আছেন। ⚠️ নাহলে যে কেউ পাতাটা খুলে *"আপনার কর্তৃত্বের
     * বাইরে"* পড়তেন, আর সেটা মিথ্যা: তাঁর কোনো কর্তৃত্বই নেই।
     */
    private function whyNot(Approval $approval, User $user, bool $mine): ?string
    {
        if ($approval->status !== Approval::PENDING) {
            return null;
        }

        if ($mine) {
            return __('approval::message.own_request');
        }

        /*
         * ⭐ কাগজটা অন্যজনের হাতে দেওয়া (`assigned_to`) — তখন ধাপের সইকারীরাও সই দেন না, যতক্ষণ না ফেরত আসে
         * ([[ApprovalEngine::canDecide()]])। ⛔ আগে এঁরা "এই স্তরে ছকে আপনি নেই" পড়তেন — মিথ্যা: ছকে আছেন, কাগজটা অন্যের কাছে।
         */
        if ($approval->assigned_to !== null && (int) $approval->assigned_to !== (int) $user->id) {
            return __('approval::message.forwarded_to_other', [
                'name' => (string) ($approval->assignee?->name ?? '—'),
            ]);
        }

        // ⓘ পালা যাঁর — ধাপের সইকারী, হাতে দেওয়া কাগজের মানুষ, বা উপরে-পাঠানোর গন্তব্য; সীমার কথা কেবল এঁদেরই বলা হয়
        $atThisLevel = (int) $approval->assigned_to === (int) $user->id
            || $this->engine->escalatedHere($approval, $user)
            || $this->engine->stepsFor($approval)
                ->where('level', (int) $approval->current_level)
                ->contains(fn ($step) => $step->allows($user));

        if ($atThisLevel && ! app(AuthorityService::class)->allows($user, $approval)) {
            return __('approval::message.beyond_your_authority');
        }

        return __('approval::message.not_your_turn');
    }

    /** ⓘ নিয়মটা [[ApprovalInbox::timelineOf()]]-এ — ওয়েব আর ফোন একই জায়গা থেকে পড়ে (দফা ২১) */
    private function timelineOf(Approval $approval): array
    {
        return $this->inbox->timelineOf($approval);
    }

    /**
     * ⭐ এই সারির আগে আর পরে কোনটা — ইনবক্সের অবিকল একই ক্রমে।
     *
     * ── ⚠️ কেন তালিকাটাই তোলা হয় ─────────────────────────
     * ⓘ ক্রমটা `requested_at` ধরে, তাই *"এর পরেরটা"* একটা
     * `where` দিয়েও বের করা যেত। ⛔ কিন্তু দুইটা অনুরোধের সময় এক
     * হলে সেটা লুপে পড়ত — দুইটা একে অপরকে *"পরেরটা"* বলত।
     *
     * ⓘ তালিকাটা ইনবক্সের সীমাতেই বাঁধা, আর কেবল চাবিগুলো —
     * পঞ্চাশটা সংখ্যা, সারি নয়।
     *
     * @return array{prev: int|null, next: int|null}
     */
    private function neighboursOf(Approval $approval, User $user, bool $canDecide): array
    {
        if (! $canDecide) {
            return ['prev' => null, 'next' => null];
        }

        $queue = $this->engine->pendingQueryFor($user)
            ->withoutEagerLoads()
            ->limit(self::INBOX_LIMIT)
            ->pluck('id')
            ->all();

        $at = array_search((int) $approval->id, array_map('intval', $queue), true);

        if ($at === false) {
            return ['prev' => null, 'next' => null];
        }

        return [
            'prev' => $queue[$at - 1] ?? null,
            'next' => $queue[$at + 1] ?? null,
        ];
    }

    /**
     * ⭐ একসাথে অনেকগুলো — তবে টাকা নড়ার কাজে নয়।
     *
     * ── ⭐ মালিকের সিদ্ধান্ত, ২৪ সেপ্টেম্বর ২০২৬ ──────────────
     * পরিশোধ, উত্তোলন, টাকা স্থানান্তর, আদায়, বছর বন্ধ —
     * একটা একটা করে দেখে সই দিতে হবে।
     *
     * ⛔ নিয়মটা [[BulkApproval]]-এ, এখানে নয় — বোতাম লুকানো
     * নিরাপত্তা নয়, আর কেউ সরাসরি POST করলেও আটকাতে হবে।
     */
    /**
     * ⭐ দফা ১৩ — একসাথে সইয়ের আগে দেখা (অনুমোদন মডিউলের নকশা, মালিক ২১ অক্টোবর ২০২৬): কয়টা সই হবে, মোট কত টাকা, আর কোনগুলো
     * কেন বাদ। ⓘ কিছু লেখে না; নিয়ম [[BulkApproval::review()]]-এর, যেটা আসল সইও মানে — তাই দেখা আর করা মেলে।
     */
    public function bulkReview(Request $request): View
    {
        $data = $request->validate(['ids' => ['required', 'array', 'max:100'], 'ids.*' => ['integer']]);
        $review = app(BulkApproval::class)->review(array_map('intval', $data['ids']), $request->user());

        return view('approval::inbox.bulk-review', [
            'menu' => $this->menu->forUser($request->user()),
            'sign' => $review['sign'],
            'skip' => $review['skip'],
            'total' => $review['total'],
        ]);
    }

    public function bulkApprove(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'ids' => ['required', 'array', 'max:100'],
            'ids.*' => ['integer'],
            'remarks' => ['nullable', 'string', 'max:500'],
        ]);

        $result = app(BulkApproval::class)->approve(
            array_map('intval', $data['ids']),
            $request->user(),
            $data['remarks'] ?? null,
        );

        /*
         * ⓘ যা হয়নি তাও বলা হয়, কারণসহ।
         *
         * ⚠️ "৪টা হলো" বলে চুপ করলে বাকি তিনটা কোথায় গেল
         * তা কেউ জানত না, আর মানুষ ভাবতেন সবগুলোই হয়ে গেছে।
         */
        $note = __('approval::message.bulk_done', ['count' => $result['done']]);

        foreach ($result['skipped'] as $why => $count) {
            $note .= ' · '.__('approval::message.bulk_skipped_'.$why, ['count' => $count]);
        }

        return redirect()
            ->route('approval.inbox.index')
            ->with('saved', $note);
    }

    public function approve(Request $request, int $approval): RedirectResponse
    {
        $validated = $request->validate(['remarks' => ['nullable', 'string', 'max:500']]);

        $entry = Approval::query()->findOrFail($approval);

        $this->settle($entry, fn () => $this->engine->approve($entry, $request->user(), $validated['remarks'] ?? null));

        return $this->backToInbox($request)
            ->with('saved', __('approval::message.approved'));
    }

    /**
     * প্রত্যাখ্যানে মন্তব্য বাধ্যতামূলক।
     *
     * "না" শুনে মানুষ প্রথমেই জানতে চান কেন। কারণটা না লিখলে তিনি
     * একই অনুরোধ আবার পাঠান, আর দ্বিতীয়বারও একই কারণে না হয়।
     */
    /**
     * ⭐ কাগজটা অন্যের হাতে দেওয়া।
     *
     * ── ⓘ কারণ লেখা বাধ্যতামূলক, ঠিক ফেরত পাঠানোর মতো ───────────────
     * কাগজটা কারো হাতে এসে পড়লে তাঁর প্রথম প্রশ্ন *"আমাকে কেন?"*। ⛔
     * উত্তর না থাকলে তিনি আবার কাউকে পাঠান, আর কাগজটা ঘুরতেই থাকে।
     *
     * ── ⚠️ কার কাছে যাবে, সেটা এখানে যাচাই হয় না ────────────────────
     * নিয়মটা ইঞ্জিনে ([[ApprovalEngine::forward()]]), কারণ ওটা
     * ব্যবসার নিয়ম — পর্দার নয়। ⓘ এখানে বসালে আগামীকাল কোনো কনসোল
     * কমান্ড বা API ওটা এড়িয়ে যেতে পারত।
     */
    /**
     * এক বিক্রির সব অপেক্ষমাণ অনুরোধ একসাথে নিশ্চিত — ২৮ সেপ্টেম্বর ২০২৬, মালিকের কাজ।
     *
     * ⓘ মালিক: *"এটা অনুমোদন বললে ভুল হবে, এটা কনফার্মেশন"* — সিস্টেম আগেই আটকে
     * রেখেছে, মানুষটা কেবল পুরো ছবিটা দেখে হ্যাঁ বলেন।
     *
     * ⛔ সব বা কিছুই না: দলের একটা কাগজও এই মানুষটার পালা না হলে ([[ApprovalEngine::canDecide()]])
     * কিছুই সই হয় না, আর কোনগুলো তাঁর নয় তা বলা হয় — আধা-সই করা বিক্রি থাকে না।
     * ⓘ প্রতিটা অনুরোধ তবু নিজের সিদ্ধান্ত-সারি পায় (ইঞ্জিনের `approve()`), একই মানুষ,
     * একই মুহূর্ত; শেষ সইয়ে বিক্রিটা নিজেই শেষ হয় ([[FinishTheHeldSaleOnTheLastSignature]])।
     */
    public function confirmAll(Request $request, int $approval): RedirectResponse
    {
        $validated = $request->validate(['remarks' => ['nullable', 'string', 'max:500']]);

        /** @var User $user */
        $user = $request->user();
        $entry = Approval::query()->findOrFail($approval);
        $bundle = $this->bundleOf($entry);

        abort_if($bundle === null, 404);

        $waiting = collect($bundle['approvals'])
            ->filter(fn (Approval $a) => $a->status === Approval::PENDING)
            ->values();

        if ($waiting->isEmpty()) {
            throw ValidationException::withMessages(['confirm' => __('approval::message.bundle_nothing')]);
        }

        $notYours = $waiting->reject(fn (Approval $a) => $this->engine->canDecide($a, $user));

        if ($notYours->isNotEmpty()) {
            throw ValidationException::withMessages(['confirm' => __('approval::message.bundle_not_yours', [
                'papers' => $notYours->map(fn (Approval $a) => $this->paperName($a))->implode(', '),
            ])]);
        }

        $remarks = $validated['remarks'] ?? __('approval::message.bundle_remark');

        DB::transaction(function () use ($waiting, $user, $remarks): void {
            foreach ($waiting as $pending) {
                $this->engine->approve($pending->fresh(), $user, $remarks);
            }
        });

        return $this->backToInbox($request)
            ->with('saved', __('approval::message.bundle_confirmed', ['count' => $waiting->count()]));
    }

    /** দলটা — যে মডিউল জানে সে বাঁধে; না বাঁধলে `null`। */
    private function bundleOf(Approval $entry): ?array
    {
        return app()->bound(ApprovalBundles::class)
            ? app(ApprovalBundles::class)->bundleFor($entry)
            : null;
    }

    /** কাগজের নাম — নম্বর থাকলে নম্বর, নাহলে ধরন আর আইডি। */
    private function paperName(Approval $entry): string
    {
        // ⓘ ভুল-বার্তার নাম — পাঠক সইকারী নাও হতে পারেন, তাই দেয়ালসহ খোঁজা (৯ অক্টোবর ২০২৬, অডিট)
        $class = (string) $entry->approvable_type;
        $document = class_exists($class) ? $class::query()->find($entry->approvable_id) : null;

        return $document !== null && method_exists($document, 'drillDocumentNo')
            ? (string) $document->drillDocumentNo()
            : class_basename((string) $entry->approvable_type).' #'.$entry->approvable_id;
    }

    public function forward(Request $request, int $approval): RedirectResponse
    {
        $validated = $request->validate([
            'to' => ['required', 'integer', 'min:1'],
            'remarks' => ['required', 'string', 'max:500'],
        ]);

        $entry = Approval::query()->findOrFail($approval);

        /*
         * ⚠️ `User::query()` কোম্পানির দেয়ালের বাইরে — `User`-এ কোনো
         * গ্লোবাল স্কোপ নেই। ⓘ তাই ব্যক্তিটা সত্যিই এই কোম্পানির সইকারী
         * কি না সেটা ইঞ্জিন মেলায়; এখানে কেবল সারিটা তোলা হয়।
         */
        $to = User::query()->whereHas('companies', fn ($q) => $q->whereKey(CompanyContext::id()))->findOrFail($validated['to']);

        $this->settle($entry, fn () => $this->engine->forward($entry, $request->user(), $to, $validated['remarks']));

        return $this->backToInbox($request)
            ->with('saved', __('approval::message.forwarded', ['name' => $to->name]));
    }

    public function reject(Request $request, int $approval): RedirectResponse
    {
        $validated = $request->validate([
            'remarks' => ['required', 'string', 'max:500'],

            /*
             * ⭐ কারণ-কোড — ঐচ্ছিক, আর সেটা ইচ্ছাকৃত।
             *
             * ⛔ বাধ্যতামূলক করলে পুরনো সব ডাকা জায়গা ভাঙত —
             * আর একজন মানুষ যত দ্রুত *"দাম ঠিক নেই"* লিখতে পারেন,
             * তার আগে একটা ড্রপডাউন বাধ্য করলে তিনি যেকোনো একটা
             * বেছে দিতেন, আর রিপোর্টটা দেখতে পরিষ্কার হয়ে মিথ্যা হত।
             *
             * ⓘ অচেনা কোড [[ApprovalEngine::reject()]] নিজে "অন্য" করে,
             * তাই এখানে `Rule::in` নয় — দুই জায়গায় একই তালিকা রাখা
             * হয় না।
             */
            'reason_code' => ['nullable', 'string', 'max:32'],
        ]);

        $entry = Approval::query()->findOrFail($approval);

        $this->settle($entry, fn () => $this->engine->reject(
            $entry,
            $request->user(),
            $validated['remarks'],
            ($validated['reason_code'] ?? '') !== '' ? $validated['reason_code'] : null,
        ));

        return $this->backToInbox($request)
            ->with('saved', __('approval::message.rejected'));
    }

    /**
     * ⭐ সংশোধনে ফেরত — নোট বাধ্যতামূলক (মালিকের আদেশ, ১৪ অক্টোবর ২০২৬)। ⓘ নিয়ম ইঞ্জিনে ([[ApprovalEngine::sendBack()]]) — ফোনও একই পথে।
     */
    public function sendBack(Request $request, int $approval): RedirectResponse
    {
        $validated = $request->validate(['remarks' => ['required', 'string', 'max:500']]);

        $entry = Approval::query()->findOrFail($approval);
        $this->settle($entry, fn () => $this->engine->sendBack($entry, $request->user(), $validated['remarks']));

        return $this->backToInbox($request)
            ->with('saved', __('approval::message.sent_back'));
    }

    /** অনুরোধকারী নিজে প্রত্যাহার করলে। */
    public function withdraw(Request $request, int $approval): RedirectResponse
    {
        $entry = Approval::query()->findOrFail($approval);

        $this->settle($entry, fn () => $this->engine->cancel($entry, $request->user()));

        return redirect()
            ->route('approval.inbox.mine')
            ->with('saved', __('approval::message.withdrawn'));
    }

    /**
     * ⭐ ইঞ্জিনকে ডাকা — কাগজটা মাঝখানে কেউ মীমাংসা করে ফেললে ৫০০ নয়, পর্দায় কথা (ফোনের দরজার [[ApprovalApiController::settle()]]
     *   একই নিয়ম)। ডেমোর ফর্ম-হাঁটা, ২৩ ডিসেম্বর ২০২৬: আগেই সই হওয়া কাগজে "না" চাপলে ৫০০ — পুরনো পাতা বা দুই ট্যাব থেকে এমনই হয়।
     * ⛔ কাগজটা তখনও অপেক্ষায় থাকলে ব্যতিক্রমটা অন্য কিছুর — চাপা দেওয়া হয় না।
     */
    private function settle(Approval $entry, callable $decide): mixed
    {
        try {
            return $decide();
        } catch (\RuntimeException $e) {
            if ($entry->fresh()?->isPending() === false) {
                throw ValidationException::withMessages(['approval' => __('approval::message.already_decided')]);
            }

            throw $e;
        }
    }

    /** ⓘ নিয়মটা [[ApprovalInbox::deadlineOf()]]-এ — ওয়েব আর ফোন একই জায়গা থেকে পড়ে (দফা ২১) */
    private function deadlineOf(Approval $approval): ?array
    {
        return $this->inbox->deadlineOf($approval);
    }

    /** ⓘ ইনবক্সের যে ছাঁকনিগুলো সিদ্ধান্তের পরে ফেরার পথে সাথে যায় — বাকি সব ফেলে দেওয়া হয় */
    private const KEEP_AFTER_DECISION = ['tab', 'module', 'branch', 'amount', 'late', 'sort', 'q', 'page'];

    /** ⓘ অন্য যে ইনবক্সগুলো সিদ্ধান্তের পরে নিজের কাছে ফেরত চায় — রুটের নাম → সাথে যাওয়া চাবি ([[backToInbox()]]) */
    private const OTHER_INBOXES = ['documents.inbox' => ['tab', 'q', 'sort', 'page']];

    /**
     * ⭐ সিদ্ধান্তের পরে ইনবক্সে ফেরা — একই ট্যাব, একই ছাঁকনি, আর পরের কাগজ খোলা (অনুমোদন পর্দা ভাগ ২, দফা ১: "অনুমোদন দিলে পরের
     * কাগজ নিজে খোলে")। ⓘ ফর্ম দুইটা জিনিস পাঠায়: `next` (তালিকার পরের সারি, [[nextAfterDecision()]]) আর `from` (ইনবক্সের ঠিকানার
     * প্রশ্ন-অংশ)। ⛔ `from` থেকে কেবল চেনা চাবিগুলো নেওয়া হয় — অন্য কিছু (ধরুন বাইরের ঠিকানা) ফেরার পথে ঢোকে না।
     */
    private function backToInbox(Request $request): RedirectResponse
    {
        /*
         * ⭐ অন্য মডিউলের ইনবক্স থেকে সিদ্ধান্ত — সেখানেই ফেরা (ডকুমেন্ট ইনবক্স, মালিক "ok", ১ ডিসেম্বর ২০২৬)।
         * ⛔ কেবল [[OTHER_INBOXES]]-এর রুটের নাম — বাইরের ঠিকানা বা যেকোনো রুট নয়; প্রশ্ন-অংশ থেকেও কেবল চেনা চাবি।
         */
        $back = PhoneInput::posted($request, 'back', '');

        if (isset(self::OTHER_INBOXES[$back]) && Route::has($back)) {
            parse_str(PhoneInput::posted($request, 'from', ''), $from);

            return redirect()->route($back, array_intersect_key(array_filter($from, 'is_scalar'), array_flip(self::OTHER_INBOXES[$back])));
        }

        parse_str(PhoneInput::posted($request, 'from', ''), $from);

        $keep = [];

        foreach (self::KEEP_AFTER_DECISION as $key) {
            if (isset($from[$key]) && is_scalar($from[$key]) && (string) $from[$key] !== '') {
                $keep[$key] = (string) $from[$key];
            }
        }

        $next = (int) $request->input('next', 0);

        if ($next > 0) {
            $keep['open'] = $next;
        }

        return redirect()->route('approval.inbox.index', $keep);
    }

    /**
     * যে ডকুমেন্টটার জন্য অনুরোধ — থাকলে।
     *
     * মুছে গিয়ে থাকলে null, আর পর্দায় সেটা লেখা থাকে। না লিখলে
     * "ডকুমেন্ট খুলুন" বোতামটা চাপার পর কিছুই হত না।
     */
    private function documentOf(Approval $entry): ?object
    {
        $class = $entry->approvable_type;

        if (! class_exists($class)) {
            return null;
        }

        // ⓘ হেডারের শাখা সইয়ের কাগজ লুকায় না — [[ApprovalFacts::VIEW_WALLS]]; ডাক আসে কেবল `$mayReadDocument`-এ
        return $class::query()->withoutGlobalScopes(ApprovalFacts::VIEW_WALLS)->find($entry->approvable_id);
    }
}
