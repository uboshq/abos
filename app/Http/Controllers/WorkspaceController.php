<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Core\Dashboard\ActivityRegistry;
use App\Core\Dashboard\DashboardRegistry;
use App\Core\Engines\Dashboard\DashboardEngine;
use App\Core\Services\MenuBuilder;
use App\Core\Support\Accent;
use App\Core\Support\CompanyContext;
use App\Core\Support\LookRegistry;
use App\Core\Support\PhoneInput;
use App\Core\Support\Ui;
use App\Core\Support\UserLocale;
use App\Http\Middleware\RefuseSwitchedOffScreens;
use App\Models\Company;
use App\Models\LookSkin;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * শেলের নিজের কাজ — ড্যাশবোর্ড, কোম্পানি সুইচ, ভাষা সুইচ।
 *
 * মডিউলের কোনো কাজ এখানে নেই এবং থাকবে না; মডিউল নিজের কন্ট্রোলার নিজের
 * ফোল্ডারে রাখে (সেকশন ১৯.১)।
 */
class WorkspaceController extends Controller
{
    public function __construct(
        private readonly MenuBuilder $menu,
        private readonly DashboardRegistry $widgets,
        private readonly DashboardEngine $engine,
        private readonly ActivityRegistry $activity,
        private readonly RefuseSwitchedOffScreens $doors,
    ) {}

    /**
     * হোম পর্দা।
     *
     * ── এখানে কোনো মডিউলের নাম নেই ──────────────────────────────────
     * সংখ্যাগুলো মডিউলরা নিজেরা দেয় (module.php → widgets), আর কোর
     * কেবল জিজ্ঞেস করে। নতুন মডিউল যোগ হলে তার সংখ্যা এখানে আপনিই
     * উঠবে — এই ফাইল ছোঁয়া লাগবে না (সেকশন ১৯.৭)।
     */
    public function dashboard(Request $request): View
    {
        $menu = $this->menu->forUser($request->user());

        /*
         * ⓘ বার্তা সবার জন্য খোলা (মালিক, ২৪ নভেম্বর ২০২৬) — কেবল ঐ সারিটা থাকা মানে ভূমিকা আছে, তা নয়; তাই "কেন ফাঁকা" বলার
         *   সময় ওটা গোনা হয় না ([[ANewUserSawAnEmptyScreenAndNoReasonTest]])।
         */
        $hasWork = collect($menu)->contains(fn (array $m): bool => array_diff($m['codes'] ?? [$m['code']], ['messaging']) !== []);

        // ⭐ হোমের ছাঁকনি — কেবল নতুন ড্যাশবোর্ডে; তালিকার বাইরের নম্বর নেয় না (মালিক, ৪ অক্টোবর ২০২৬)
        // ⓘ ৫ অক্টোবর ২০২৬ থেকে নতুন হোম সব সাইটে, সুইচ ছাড়াই — তাই ফিল্টারও সবসময়
        $filterChoices = app(\App\Core\Contracts\HomeSalesFilters::class)->choices();
        $filter = \App\Core\Dashboard\HomeFilter::fromRequest($request, $filterChoices, app(\App\Core\Contracts\HomeSalesFilters::class));

        // ⭐ বাছা সময় — মূল সূচকের প্রবাহগুলো এটা মানে ([[HomePeriod]], ৫ অক্টোবর ২০২৬)
        $period = in_array($request->query('period'), \App\Core\Dashboard\Widget::PERIODS, true)
            ? PhoneInput::text($request, 'period')
            : 'today';

        /*
         * ⭐ নতুন হোম (মালিকের পরিকল্পনা ২, ৫ অক্টোবর ২০২৬) — সব সাইটে, সুইচ abos.dashboards_v2 ছাড়াই।
         * ⓘ মালিক আসল সাইটে (সুইচ বন্ধ) পুরনো পাতা দেখে বললেন *"tumar plane r moto hoyni"* — অনুমোদিত হোম তাঁর
         * পর্দাতেই আসার কথা। সুইচ এখন কেবল মডিউলের ড্যাশবোর্ডের নতুন রূপ বাঁধে; চার্ট সারিতে তাই সুইচ বন্ধে
         * মডিউলের পুরনো প্রথম চার্ট, চালুতে নতুনটা।
         */
        /*
         * ⭐ গোটা-ব্যবসার বোর্ড কেবল নতুন "ABOS"-এ ([[Ui::home()]]); বাকি সব রূপ আগের হোম হুবহু পায় — মালিকের নিয়ম, ১৯ নভেম্বর
         * ২০২৬: অন্য রূপের নকশা এক পিক্সেলও বদলাবে না। ⓘ বোর্ডের কোয়েরিও কেবল তখন চলে।
         */
        $board = \App\Core\Support\Ui::home(\App\Core\Support\LookRegistry::lookFor(
            \App\Core\Support\LookPreview::orChosen($request->user()?->ui))) === 'board';

        return view($board ? 'workspace.home-abos' : 'workspace.home', [
            'menu' => $menu,

            /*
             * ⭐ মেনু খালি হলে কারণটা ঠিকমতো বলা — ২১ সেপ্টেম্বর ২০২৬।
             *
             * ⓘ দুইটা অবস্থা দেখতে এক, উত্তর সম্পূর্ণ আলাদা:
             *   কোথাও ভূমিকা নেই       → প্রশাসককে বলতে হবে
             *   অন্য কোম্পানিতে আছে  → উপর থেকে কোম্পানি বদলালেই হয়
             *
             * ⛔ লাইভে একজন কর্মীর বেলায় ঠিক দ্বিতীয়টা ঘটেছিল (মেপে
             * দেখা): ভূমিকা Demo-তে, আর তিনি দাঁড়িয়ে Test Company-তে।
             * ⚠️ তখন "কোনো ভূমিকা দেওয়া হয়নি" বলা সরাসরি **মিথ্যা** —
             * ভূমিকা আছে, তিনি ভুল দরজায়। ⓘ মিথ্যা কারণ দিলে মানুষ
             * প্রশাসকের কাছে ছোটেন, আর তিনিও খুঁজে পান না — সবই ঠিক আছে।
             *
             * ⚠️ খোঁজাটা কেবল মেনু খালি হলে — রোজকার পাতা খোলায় একটা
             * বাড়তি কোয়েরি বসানোর কোনো কারণ নেই।
             */
            'hasWork' => $hasWork,
            'roleLivesIn' => ! $hasWork ? $this->whereTheirRolesAre($request->user()) : [],

            // ⭐ হোমের ছাঁকনি — কেবল এই কার্ডগুলো গোনার সময় চালু; বদলায় শুধু বিক্রি আর বকেয়া ([[HomeFilter]])
            'groups' => $filter->during(fn () => \App\Core\Dashboard\HomePeriod::during($period,
                fn () => $this->widgets->forUser($request->user()))),
            'period' => $period,
            'filter' => $filter,
            'filterChoices' => $filterChoices,

            /*
             * ── গোটা ব্যবসার এক সারি ─────────────────────────────────
             * প্রতিটা মডিউলের মাথার সংখ্যাটা, পাশাপাশি। মালিকের
             * নির্দেশ, ২ সেপ্টেম্বর ২০২৬: Home-এ একটা **কেন্দ্রীয়**
             * ড্যাশবোর্ড থাকবে, সব নিয়ে।
             *
             * মডিউলের নিজের পর্দা গভীর — এক বিষয়ের ছয়টা সংখ্যা। এটা
             * চওড়া — বারো বিষয়ের একটা করে, আর কোথায় নামতে হবে সেই
             * সিদ্ধান্ত।
             */
            /*
             * ⛔ বন্ধ দরজার ঘর নয় — ২ অক্টোবর ২০২৬। শাখায় বা কোম্পানিতে যে মডিউল বন্ধ, তার ড্যাশবোর্ড
             * ৪০৪ দেয়; সারিতে তার ঘর রাখলে চাপলেই ভাঙা পাতা। ⓘ প্রশ্নটা দরজার পাহারাদারকেই করা হয়
             * ([[RefuseSwitchedOffScreens::refuses()]]), যাতে সারি আর দরজা কখনো দুই কথা না বলে।
             */
            'overall' => array_values(array_filter(
                // ⓘ চার্টও হোমের বাছা সময়ে আঁকা হয় — যে চার্ট সময় মানে (এ মাসের আয়-ব্যয়), সে HomePeriod::chosen() পড়ে (৫ অক্টোবর ২০২৬)
                \App\Core\Dashboard\HomePeriod::during($period, fn () => $this->engine->overall($request->user())),
                fn (array $row) => ! $this->doors->refuses('module.dashboard', ['module' => $row['module']]),
            )),

            /*
             * সদ্য যা হয়েছে — করণীয়ের পাশে।
             *
             * করণীয় বলে কী আটকে আছে; এটা বলে কী হয়ে গেছে। দিনের
             * শুরুতে মালিকের প্রথম প্রশ্নটা দ্বিতীয়টাই — "আমি না
             * থাকতে কী কী হলো"। আজ পর্যন্ত সেটার উত্তর পেতে বিক্রয়,
             * আদায়, ক্রয় ও নগদ গণনার চারটা তালিকা আলাদা করে খুলতে হত।
             */
            'happenings' => $this->activity->forUser($request->user()),

            // ⭐ হোমের সাজ — ব্যবহারকারীর নিজের ক্রম আর লুকানো অংশ (মালিক, ৪ অক্টোবর ২০২৬)
            'layout' => \App\Core\Dashboard\HomeLayout::for($request->user()),

            /*
             * ⭐ গোটা-ব্যবসার বোর্ড — ৮টা গ্রাফ আগে, তারপর ৮টা ঘর, তালিকা, সব প্রতিষ্ঠান, আজ যা করতে হবে (মালিকের অনুমোদিত নমুনা,
             * ১৯ নভেম্বর ২০২৬)। ⓘ কোর কোনো সংখ্যা গোনে না — উত্তর মডিউলের ([[\App\Core\Contracts\HomeBoard]]); বাছা সময় আর ছাঁকনি
             * ভিতরে চালু, যেমন মূল সূচকে।
             */
            'board' => $board ? $filter->during(fn () => \App\Core\Dashboard\HomePeriod::during($period,
                fn () => app(\App\Core\Contracts\HomeBoard::class)->for($request->user(), $period))) : null,
        ]);
    }

    /**
     * ⭐ "লেআউট সাজান" রাখা — ক্রম আর কোন অংশ দেখা যাবে; কেবল নিজের জন্য (মালিক, ৪ অক্টোবর ২০২৬)।
     * ⓘ "আগের মতো" চাপলে ঘরটা খালি — তখন সব দেখা, আগের ক্রমে।
     */
    public function saveLayout(Request $request): \Illuminate\Http\RedirectResponse
    {
        $data = $request->validate([
            'position' => ['nullable', 'array'],
            'position.*' => ['nullable', 'integer', 'min:1', 'max:9'],
            'show' => ['nullable', 'array'],
            'reset' => ['nullable', 'boolean'],
        ]);

        $user = $request->user();

        if ($request->boolean('reset')) {
            $user->forceFill(['home_layout' => null])->save();

            return redirect()->route('dashboard');
        }

        $positions = (array) ($data['position'] ?? []);
        $order = \App\Core\Dashboard\HomeLayout::UNITS;
        usort($order, fn (string $a, string $b) => [(int) ($positions[$a] ?? 9), array_search($a, \App\Core\Dashboard\HomeLayout::UNITS, true)]
            <=> [(int) ($positions[$b] ?? 9), array_search($b, \App\Core\Dashboard\HomeLayout::UNITS, true)]);

        $shown = array_keys(array_filter((array) ($data['show'] ?? [])));
        $hidden = array_values(array_diff(\App\Core\Dashboard\HomeLayout::PARTS, $shown));

        $user->forceFill(['home_layout' => \App\Core\Dashboard\HomeLayout::from($order, $hidden)->toArray()])->save();

        return redirect()->route('dashboard', array_filter(['period' => $request->input('period')]));
    }

    /**
     * ⭐ বাঁ রেলের নিজের সাজ রাখা — পিন করা মডিউল আর ক্রম; কেবল নিজের সারিতে (মালিক, ২৪ অক্টোবর ২০২৬; [[MenuBuilder::arranged()]])।
     * ⓘ "আগের মতো করুন" (`reset`) ঘরটা খালি করে — তখন খোলা পাতার অনুপাতে, সমান হলে আগের ক্রমে।
     * ⛔ নিজের মেনুতে নেই এমন কোড (চাবি নেই, বা বন্ধ মডিউল) ফেলে দেওয়া হয় — রাখা হলেও আঁকা হত না, কিন্তু সারিতে বাজে জিনিস জমত।
     */
    public function saveRail(Request $request): \Illuminate\Http\JsonResponse|\Illuminate\Http\RedirectResponse
    {
        $data = $request->validate([
            'pinned' => ['nullable', 'array', 'max:64'],
            'pinned.*' => ['string', 'max:64'],
            'order' => ['nullable', 'array', 'max:64'],
            'order.*' => ['string', 'max:64'],
            'reset' => ['nullable', 'boolean'],
        ]);

        $user = $request->user();

        if ($request->boolean('reset')) {
            $user->forceFill(['nav_layout' => null])->save();
        } else {
            $mine = array_column(app(\App\Core\Services\MenuBuilder::class)->forUser($user), 'code');
            $keep = fn (array $codes): array => array_values(array_unique(array_filter($codes, fn ($c) => in_array($c, $mine, true))));

            $user->forceFill(['nav_layout' => [
                'pinned' => $keep((array) ($data['pinned'] ?? [])),
                'order' => $keep((array) ($data['order'] ?? [])),
            ]])->save();
        }

        return $request->expectsJson()
            ? response()->json(['nav_layout' => $user->fresh()->nav_layout])
            : redirect()->back();
    }

    /**
     * এই ব্যবহারকারীর ভূমিকা কোন কোম্পানিগুলোতে আছে — চলতিটা ছাড়া।
     *
     * ⓘ অনুমতির ব্যবস্থায় `teams` চালু, আর দলটা হলো কোম্পানি —
     * তাই `model_has_roles`-এর সারিতেই লেখা আছে ভূমিকাটা কোথায় খাটে।
     *
     * ⚠️ কেবল সেই কোম্পানিগুলো, যেগুলোতে তিনি সত্যিই ঢুকতে পারেন।
     * ⛔ নাহলে পর্দা অমন একটা দরজা দেখাত যেটা তাঁর জন্য খোলেই না —
     * আগের মিথ্যার চেয়েও খারাপ।
     *
     * @return list<string>
     */
    private function whereTheirRolesAre(?User $user): array
    {
        if ($user === null) {
            return [];
        }

        return Company::query()
            ->whereIn('id', DB::table('model_has_roles')
                ->where('model_id', $user->id)
                ->where('model_type', $user->getMorphClass())
                ->whereNot('company_id', CompanyContext::id())
                ->pluck('company_id'))
            ->whereIn('id', $user->companies()->pluck('companies.id'))
            ->orderBy('name_en')
            ->get()
            ->map(fn (Company $company) => $company->name())
            ->all();
    }

    /**
     * কম্পোনেন্ট গ্যালারি — সেকশন ১৫.২৭।
     *
     * নতুন স্ক্রিন লেখার আগে কী কী আছে দেখে নেওয়ার জায়গা, আর কোনো
     * কম্পোনেন্ট বদলালে চার প্রস্থে চোখে দেখে নেওয়ার জায়গা।
     */
    public function components(Request $request): View
    {
        return view('workspace.components', [
            'menu' => $this->menu->forUser($request->user()),
            'sampleRows' => [
                ['date' => '০৪/০৮/২০২৬', 'document' => 'INV-2026-2027-0001', 'party' => 'করিম স্টোর', 'debit' => '11,500.00', 'credit' => ''],
                ['date' => '০৪/০৮/২০২৬', 'document' => 'RCV-2026-2027-0001', 'party' => 'করিম স্টোর', 'debit' => '', 'credit' => '5,000.00'],
                ['date' => '০৫/০৮/২০২৬', 'document' => 'PUR-2026-2027-0001', 'party' => 'রহিম ট্রেডার্স', 'debit' => '8,250.50', 'credit' => ''],
            ],
        ]);
    }

    /**
     * কোম্পানি বদলানো।
     *
     * switchCompany() নিজেই যাচাই করে ব্যবহারকারীর ওই কোম্পানিতে ঢোকার
     * অধিকার আছে কি না — এখানে আবার করা হয় না, কারণ দুই জায়গায় একই
     * যাচাই মানে একদিন একটা বদলাবে আর অন্যটা থেকে যাবে।
     */
    public function switchCompany(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'company_id' => ['required', 'integer'],
            'branch_id' => ['nullable', 'integer'],
            // ⓘ কোন পাতায় ফিরবে — কেবল তালিকার নাম, বাইরের ঠিকানা নয়; ছাপার নিয়ন্ত্রণের "কার জন্য" (২০ ডিসেম্বর ২০২৬)
            'then' => ['nullable', 'string', 'in:print_control'],
        ]);

        $request->user()->switchCompany(
            (int) $validated['company_id'],
            isset($validated['branch_id']) ? (int) $validated['branch_id'] : null,
        );

        // রিডাইরেক্ট, রেন্ডার নয় — কোম্পানি বদলের পর আগের পাতার ডাটা
        // অন্য কোম্পানির, আর সেটা দেখানো মানে দুই কোম্পানি মিশে যাওয়া।
        // ⓘ ছাপার নিয়ন্ত্রণে কোনো কোম্পানির কাগজ নেই — কেবল সেটিং, যা নতুন কোম্পানির থেকেই পড়ে; তাই সেখানে ফেরা নিরাপদ
        if (($validated['then'] ?? null) === 'print_control') {
            return redirect()->route('system_admin.print_control');
        }

        return redirect()->route('dashboard');
    }

    /**
     * শাখা বদলানো — কোম্পানি একই, শুধু জায়গা আলাদা।
     *
     * আলাদা পদ্ধতি, কারণ প্রশ্ন দুইটা আলাদা: "আমি কোন প্রতিষ্ঠানের হয়ে
     * কাজ করছি" আর "আমি কোন শাখায় বসে আছি"। দ্বিতীয়টা দিনে কয়েকবার
     * বদলায় (গুদাম থেকে কাউন্টার), প্রথমটা মাসে একবারও নয়।
     *
     * switchCompany()-ই ডাকা হয় চলতি কোম্পানি দিয়ে — তাতে শাখাটা ওই
     * কোম্পানির কি না সেই যাচাইটা এক জায়গাতেই থাকে।
     */
    /**
     * ⭐ চলতি শাখার রং বদলানো — উপরের বারের শাখার খোপ (মালিক, ৬ ডিসেম্বর ২০২৬ রাত)।
     *
     * ⓘ কেবল চলতি কোম্পানির চলতি শাখা: অন্য কোম্পানির শাখার id পাঠালে ৪০৪ (শাখার কোম্পানি-ছাঁকনি)। রং কেবল তালিকার একটা।
     */
    public function colourBranch(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'colour' => ['required', 'string', Rule::in(\App\Models\Branch::COLOURS)],
        ]);

        $user = $request->user();
        $branch = \App\Models\Branch::query()
            ->where('company_id', (int) $user->current_company_id)
            ->whereKey((int) $user->current_branch_id)
            ->firstOrFail();

        $branch->update(['colour' => $validated['colour']]);

        return back();
    }

    /** ⭐ "লগইনে সব শাখা দিয়ে শুরু" টিক — নিজের জন্য, কেবল একাধিক শাখা দেখার অধিকার থাকলে চোখে পড়ে (২২ ডিসেম্বর ২০২৬) */
    public function startAllBranches(Request $request): RedirectResponse
    {
        $request->user()->forceFill(['start_all_branches' => $request->boolean('on')])->save();

        return back();
    }

    public function switchBranch(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            // ⭐ "all" = সব শাখা দেখা (২৯ সেপ্টেম্বর ২০২৬); কাজের শাখা তাতে বদলায় না
            'branch_id' => ['required', 'regex:/^(all|[0-9]+)$/'],
        ]);

        $user = $request->user();

        if ($validated['branch_id'] === 'all') {
            $user->forceFill(['view_all_branches' => true])->save();

            return back();
        }

        $user->switchCompany((int) $user->current_company_id, (int) $validated['branch_id']);

        // ⭐ একটা শাখা বাছা মানে দেখাও সেই শাখায় — [[DataScope::viewsOneBranch()]]
        $user->forceFill(['view_all_branches' => false])->save();

        /*
         * যেখানে ছিলেন সেখানেই ফেরা — কোম্পানি বদলের মতো ড্যাশবোর্ডে নয়।
         *
         * শাখা বদলালে ডাটা বদলায় কিন্তু পর্দাটা প্রাসঙ্গিকই থাকে: গুদামের
         * তালিকা দেখতে দেখতে শাখা বদলালে মানুষটা ওই তালিকাই দেখতে চান,
         * অন্য শাখার। ড্যাশবোর্ডে ফেরত পাঠালে তাকে আবার হেঁটে আসতে হত।
         */
        return back();
    }

    /**
     * চেহারা — রং, থিম, ভাষা। ব্যক্তির পছন্দ, কোম্পানির সেটিং নয়।
     */
    public function appearance(Request $request): View
    {
        $user = $request->user();

        return view('workspace.appearance', [
            'menu' => $this->menu->forUser($user),
            'accents' => Accent::all(),
            'uis' => Ui::offeredInAppearanceOrder(), // ⭐ মালিকের ক্রম (১৮ নভেম্বর ২০২৬ রাত) — ABOS Navy, Blue, Rose, তারপর বাকিরা

            /*
             * কোম্পানির নিজের রূপগুলো — কেবল প্রকাশিতগুলো।
             *
             * ── কেন এটা লাগল ────────────────────────────────────────
             * ধাপ ৩-এ Control Panel-এ রূপ বানানো যায়, কিন্তু বাছাইয়ের
             * পর্দায় ছিল কেবল দশটা কোড-রূপ। ফলে একটা কোম্পানি নিজের
             * রূপ বানাতে পারত আর **কেউ সেটা পরতে পারত না** —
             * ডাটাবেজে হাত না দিয়ে।
             *
             * যে ফিচার চালু করা যায় না, সেটা শেষ হয়নি।
             */
            'skins' => LookSkin::query()->published()->orderBy('name')->get(),
            'current' => [
                'accent' => $user->accent ?? Accent::DEFAULT,
                'theme' => $user->theme ?? 'light',
                'ui' => Ui::clean($user->ui),
                'locale' => $user->locale ?? config('app.locale'),
                'compact_rows' => (bool) $user->compact_rows,
            ],
        ]);
    }

    /**
     * ⭐ প্রোফাইল মেনুর "রূপ" সারি — শুধু রূপ বদলায়; রং, আলো/আঁধার, ভাষা যেমন আছে থাকে (মালিক, ১৬ ডিসেম্বর ২০২৬,
     *   NEXUS-এর মেনুর মতো)। রূপের নিজের রংটাও বসে, চেহারার পাতার ডিফল্ট টিকের মতো।
     */
    private function saveLook(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'ui' => ['required', 'string', Rule::in([
                ...Ui::offeredKeys(),
                ...LookSkin::query()->published()->pluck('public_id')->all(),
            ])],
        ]);

        $user = $request->user();
        if ($validated['ui'] !== $user->ui) {
            $user->forceFill([
                'ui' => $validated['ui'],
                'accent' => Ui::accent(LookRegistry::lookFor($validated['ui'])),
            ])->save();
        }

        return back();
    }

    public function saveAppearance(Request $request): RedirectResponse
    {
        // ⓘ প্রোফাইল মেনুর রূপ-সারি একই ঠিকানায় আসে (`look_only=1`) — আলাদা রুট নয়, তাই পাহারার নতুন ছাড়ও নয়
        if ($request->boolean('look_only')) {
            return $this->saveLook($request);
        }

        $validated = $request->validate([
            // মুক্ত পিকার নয় — যাচাই করা তালিকার বাইরের কোনো মান নেওয়া হয় না,
            // কারণ একটা অপঠনযোগ্য রঙে সেভ বোতামটাই হারিয়ে যায়।
            // ⭐ নিজের রং (#rrggbb)-ও — তার বোতামের লেখা পড়া যাবেই, ধাপগুলো সেভাবেই গড়া ([[AccentRamp]]; মালিক, ২০ ডিসেম্বর ২০২৬)
            'accent' => ['required', 'string', 'max:16', function (string $attribute, mixed $value, \Closure $fail): void {
                if (! Accent::choosable((string) $value)) {
                    $fail(__('validation.in', ['attribute' => $attribute]));
                }
            }],
            'theme' => ['required', 'string', 'in:light,dark'],
            /*
             * চেহারা — এলে যাচাই হয়, না এলে যা আছে তাই থাকে।
             *
             * ── কেন `sometimes`, `required` নয় ──────────────────────
             * প্রথমে `required` লেখা হয়েছিল, আর তাতে একটা পুরোনো
             * পরীক্ষা ভাঙল: সে রং-থিম-ভাষা পাঠায়, চেহারা পাঠায় না।
             * পরীক্ষাটা সহজেই বদলানো যেত, কিন্তু সে আসলে একটা
             * সত্যিকারের ভঙ্গুরতা ধরিয়ে দিচ্ছিল।
             *
             * `required` মানে **যে কেউ এই ঠিকানায় কিছু পাঠাতে গেলে
             * চারটাই পাঠাতে হবে**। ভাষার সুইচ আর আলো/আঁধারের সুইচ
             * ইতিমধ্যেই আলাদা ঠিকানায় বসে, আর কাল যদি টপবারে একটা
             * চেহারার সুইচ বসে, তাকেও রং ও ভাষা পাঠাতে হত — নাহলে
             * ব্যবহারকারীর রং নীরবে ফিরে যেত ডিফল্টে।
             *
             * `sometimes` তাই: এলে তালিকার বাইরের মান নেওয়া হয় না
             * (নাহলে বাছাইটা নীরবে হারাত), আর না এলে কলামটা অক্ষত
             * থাকে — কারণ "পাঠাইনি" মানে "বদলাতে চাই না", "মুছে
             * ফেলো" নয়।
             */
            /*
             * কোড-রূপের নাম, নয়তো কোম্পানির একটা **প্রকাশিত** রূপের
             * `public_id` — দুইটাই এই একটা ঘরে বসে।
             *
             * খসড়া তালিকায় নেই, তাই বাছা যায় না। কেউ হাতে একটা খসড়ার
             * id পাঠালে যাচাই ফেরায় — প্রকাশের গেটটা এভাবেই একমাত্র
             * দরজা থাকে।
             */
            'ui' => ['sometimes', 'string', Rule::in([
                ...Ui::offeredKeys(),
                ...LookSkin::query()->published()->pluck('public_id')->all(),
            ])],
            /*
             * রূপের সাথে রং — বাক্সে টিক থাকলে।
             *
             * ── কেন এটা চেকবক্স, চুপচাপ নয় ───────────────────────────
             * প্রতিটা রূপের একটা মানানসই রং আছে (Odoo-র বেগুনি,
             * ক্লাসিকের অ্যাম্বার)। চুপচাপ বসিয়ে দিলে যিনি ইচ্ছে করে
             * সবুজ বেছে রেখেছিলেন, রূপ বদলানোর পর তাঁর সবুজ হারিয়ে
             * যেত — আর কেন, তা কোথাও লেখা থাকত না।
             *
             * তাই বাছাইটা দৃশ্যমান: বাক্সে টিক থাকলে রূপের নিজের রং
             * বসে, টিক তুললে আপনার রংই থাকে।
             */
            'match_accent' => ['sometimes', 'boolean'],
            'locale' => ['required', 'string', 'in:bn,en'],
            // ⭐ ঘন সারি — সব তালিকায় একবারে (পরিকল্পনা §৩.১)
            'compact_rows' => ['sometimes', 'boolean'],
        ]);

        /*
         * রূপের রং বসানোর কাজটা যাচাইয়ের পরে, সেভের আগে।
         *
         * `match_accent` নিজে কোনো কলাম নয় — ওটা একটা নির্দেশ, তাই
         * বাদ দিয়ে তার ফলটা `accent`-এ লেখা হয়। নাহলে Eloquent
         * অস্তিত্বহীন একটা কলামে লিখতে গিয়ে ভাঙত।
         */
        $matchAccent = (bool) ($validated['match_accent'] ?? false);
        unset($validated['match_accent']);

        /*
         * ⛔ টিকটা কেবল **রূপ বদলালে** খাটে — নাহলে রং বাছাই যায় না।
         *
         * ── কী ঘটছিল, ৫ সেপ্টেম্বর ২০২৬ ─────────────────────────────
         * মালিক: *"রং বাছলে রং পরিবর্তন হয় না।"* ⓘ আর তিনি ঠিক
         * বলেছেন — **প্রতিবার, সবার জন্য**।
         *
         * রঙের রেডিওতে `onchange="this.form.requestSubmit()"` আছে,
         * অর্থাৎ রং বাছলেই **পুরো ফর্মটা** জমা হয় — উপরের
         * `match_accent` টিকসহ। ⚠️ আর ঐ টিকটা ব্লেডে **হার্ডকোড
         * `checked`**, প্রতিবার পাতা খুললেই ফিরে আসে। ⛔ ফলে জমা পড়ত
         * "গোলাপি চাই" + "রূপের রংটাও বসুক", আর দ্বিতীয়টা প্রথমটাকে
         * চাপা দিয়ে navy-র নিজের রং (abos) বসিয়ে দিত।
         *
         * ⓘ কিছুই ভাঙত না, কোনো বার্তা আসত না — সেভ সফল হত, শুধু
         * অন্য মান নিয়ে। **নীরব ভুল**, আর তাই মাসখানেক টিকে ছিল।
         *
         * ── কেন শর্তটা "রূপ বদলেছে" ────────────────────────────────
         * টিকটার মানে ছিল *"আমি যখন একটা রূপ বাছি, তার রংটাও নিও"* —
         * অর্থাৎ ওটা **রূপ বাছার সাথে জড়িত**, রং বাছার সাথে নয়।
         * ⭐ তাই এখন সে কেবল তখনই কথা বলে যখন `ui` সত্যিই বদলাচ্ছে।
         *
         * ⚠️ ফলাফল দুইটাই ঠিক থাকে: Odoo বাছলে অবার্জিন বসে (টিক
         * থাকলে), আর তারপর গোলাপি বাছলে গোলাপিই থাকে — কারণ ঐ জমায়
         * রূপ বদলায়নি।
         */
        $lookChanged = isset($validated['ui'])
            && $validated['ui'] !== $request->user()->ui;

        if ($matchAccent && $lookChanged) {
            /*
             * রূপের নিজের রং — স্কিন হলে তার গোড়ার কোড-রূপের রং।
             *
             * `Ui::accent()`-কে সরাসরি একটা `public_id` দিলে সে
             * ডিফল্ট নীলে নামত। ফলে Odoo-র উপর দাঁড়ানো একটা রূপ
             * বেছে "রূপের রংটাও বসুক" টিক দিলে অবার্জিনের বদলে নীল
             * বসত — টিকটা ভুল কাজ করত, চুপচাপ।
             */
            $validated['accent'] = Ui::accent(LookRegistry::lookFor($validated['ui']));
        }

        $request->user()->forceFill($validated)->save();

        return back()->with('saved', true);
    }

    public function switchLocale(Request $request): RedirectResponse
    {
        $validated = $request->validate(UserLocale::rules());

        // ব্যবহারকারীর রেকর্ডে, সেশনে নয় — অন্য ডিভাইসেও একই ভাষা (নিয়ম ৯); ফোনের দরজার একই নিয়ম ([[UserLocale]])
        UserLocale::save($request->user(), $validated['locale']);

        return back();
    }

    /**
     * আলো আর অন্ধকারের মাঝে অদলবদল — টপবারের এক চাপে।
     *
     * চেহারা পাতায় এটা আগেই ছিল, কিন্তু একটা পাতা খুলে, রেডিও বেছে, সেভ
     * চেপে তবে থিম বদলানো — যে জিনিস দিনে দুবার বদলায় তার জন্য বেশি।
     * সন্ধ্যায় ডিপোর আলো কমে, আর তখনই লোকে অন্ধকার থিম চায়।
     *
     * ভাষার সুইচের মতোই ব্যবহারকারীর রেকর্ডে সেভ হয়, সেশনে নয় — বাড়ির
     * ফোনে খুললেও একই থিম (নিয়ম ৯)।
     */
    public function switchTheme(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            // ⭐ `system` — ফোনের মতো (যন্ত্রের আলো/অন্ধকার মানে), অ্যাপের একই তিনটা (ওয়েবের মান ধাপ ২, ২০ অক্টোবর ২০২৬; [[followTheDevice]])
            'theme' => ['required', 'string', 'in:light,dark,system'],
        ]);

        $request->user()->forceFill(['theme' => $validated['theme']])->save();

        return back();
    }
}
