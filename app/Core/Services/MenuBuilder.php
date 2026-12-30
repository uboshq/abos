<?php

declare(strict_types=1);

namespace App\Core\Services;

use App\Core\Module\ModuleDefinition;
use App\Core\Module\ModuleRegistry;
use App\Core\Platform\PlatformRole;
use App\Core\Support\Actor;
use App\Core\Support\CompanyContext;
use App\Core\Support\LookPreview;
use App\Core\Support\LookRegistry;
use App\Core\Support\Tenancy;
use App\Core\Support\Ui;
use App\Models\BranchModule;
use App\Models\User;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;

/**
 * সাইডবারের মেনু — module.php থেকে, হাতে লেখা তালিকা থেকে নয়।
 *
 * সেকশন ১৫.২: প্রতিটা মডিউলে একই ছয়-ভাগ প্যাটার্ন। ব্যবহারকারী একটা মডিউল
 * শিখলে বাকি দশটা চেনা লাগবে — সেটা তখনই সম্ভব যখন ক্রমটা সব জায়গায় এক,
 * আর সেটা নিশ্চিত করার একমাত্র উপায় হলো মেনুটা একটাই কোড থেকে তৈরি হওয়া।
 *
 * সেকশন ১৯.৭ অনুযায়ী কোর ফাইলে মেনু হাতে লেখা নিষিদ্ধ।
 */
final class MenuBuilder
{
    public function __construct(
        private readonly ModuleRegistry $registry,
        private readonly SettingsService $settings,
        private readonly MenuSwitches $switches,
    ) {}

    /**
     * এই ব্যবহারকারী যা দেখতে পাবে।
     *
     * অনুমতি নেই এমন আইটেম তালিকাতেই আসে না — নিষ্ক্রিয় করে দেখানো হয় না।
     * একটা ধূসর মেনু আইটেম ব্যবহারকারীকে শুধু জানায় সে কী পারে না, আর
     * প্রতিবার ক্লিক করে সেটা আবিষ্কার করে।
     *
     * ⛔ `$merged` — তিনটা এক করা মডিউল (হিসাব ও অর্থ, বিক্রয়, ক্রয়) এক টাইলে বসবে কি না। না বললে মানুষটির রূপ ধরে: SAP আর
     *   Dynamic-এ **না** — মালিক, ২০ নভেম্বর ২০২৬: "সাপ এবং ডাইনামিকের রূপ 100% মানে 100% অরিজিনাল" ([[Ui::keepsModulesApart()]])।
     *   ফোন সবসময় এক করা মেনু পায় ([[MeController]]) — ফোনের নিজের রূপ, ওয়েবের SAP/Dynamic নয়।
     *
     * @return list<array{code: string, label: string, icon: string, section: string, order: int, under: ?string, codes: list<string>, groups: array<string, list<array{label: string, route: string, url: ?string, active: bool}>>}>
     */
    public function forUser(?User $user, ?bool $merged = null): array
    {
        $merged ??= ! Ui::keepsModulesApart(LookRegistry::lookFor(LookPreview::orChosen($user?->ui)));
        $menu = [];
        /** @var list<array<string, mixed>> $lists `master_list` লেখা সারি — [[collectTheLists()]] */
        $lists = [];

        /*
         * এই অনুরোধের রুটটা কি নিজেই কোনো মেনু সারি?
         *
         * উত্তরটা একবারই বের করা হয়, কারণ পরিবারের নিয়মটা
         * ([[MenuBuilder::onThisScreen()]]) কেবল তখনই খাটে যখন কোনো
         * সারি হুবহু মেলেনি।
         */
        $exact = $this->aRowOwnsThisRoute();

        /*
         * ⓘ এই শাখায় বন্ধ থাকা মডিউলগুলো — এক মেনু আঁকায় একবার।
         *
         * ⚠️ প্রতিটা মডিউলের জন্য আলাদা কোয়েরি করলে সাইডবার আঁকতে চৌদ্দটা
         * কোয়েরি লাগত, আর সাইডবার **প্রতিটা পাতায়** আঁকা হয়।
         *
         * ── ⛔ কেন উত্তরটা বস্তুর গায়ে রাখা হয় না ──────────────────────
         * প্রথম খসড়ায় `$this->branchOff ??= …` লেখা ছিল, ধরে নিয়ে যে একটা
         * [[MenuBuilder]] একটাই অনুরোধ সামলায়। ⚠️ **ধরে নেওয়াটা ভুল**:
         * Laravel-এর `Route` নিজের কন্ট্রোলারটা মনে রেখে দেয়
         * (`Route::getController()`), তাই একই বস্তু পরের অনুরোধেও ফিরে
         * আসে — আর সাথে **আগের উত্তরটাও**।
         *
         * ⛔ ফোনের `/me` পরীক্ষায় ধরা পড়েছে: শাখায় মডিউল বন্ধ করার পরেও
         * ফোন সেটা পেত। ⓘ ওয়েবে সবুজ ছিল, কারণ ওখানে প্রতিবার নতুন বস্তু
         * বানানো হত — অর্থাৎ ভুলটা কেবল তখনই দেখা যেত যখন **একই
         * প্রক্রিয়ায় দুইবার** মেনু আঁকা হয়।
         *
         * ⭐ তাই আয়ুটা এখন ঠিক যতটা হওয়া উচিত: এক মেনু আঁকা।
         */
        $switchedOff = BranchModule::switchedOffIn(CompanyContext::branchId());

        foreach ($this->registry->all() as $module) {
            if (! $this->moduleEnabled($module, $switchedOff)) {
                continue;
            }

            // ⭐ মেনু থেকে কেবল আড়াল, দরজা খোলা (মালিক, ১৮ ডিসেম্বর ২০২৬: MRG-তে Sales-এর মেনু বন্ধ, কিন্তু POS কাউন্টার
            //   Sales-এর রুটেই চলে) — `<code>.menu_hidden` কোম্পানির সেটিং (মডিউলের module.php-তে ঘোষিত); গ্রুপের সুইচ দরজাও বন্ধ করে, তাই ওটা নয়
            if (! $module->essential && (bool) $this->settings->get($module->code.'.menu_hidden', false)) {
                continue;
            }

            // ⛔ কেবল আশ্রয়দাতার ভিতরে বসা মডিউল ([[ModuleDefinition::validateNav()]] `merged_only`) — SAP আর Dynamic-এ মেনুতে নেই,
            //   ওই দুই রূপ ১০০% আগের মতো (মালিক, ২৩ নভেম্বর ২০২৬: বার্তা ও কল "যোগাযোগ"-এর ভিতরে)
            if (! $merged && ($module->nav['merged_only'] ?? false) === true) {
                continue;
            }

            // ⭐ এই সংস্করণে মেনু ছাড়া চলা মডিউল (`nav.headless_in`) — টাইল নেই, সারি নেই; দরজা আর অতিথি সারি আগের মতো
            if ($module->isHeadless()) {
                continue;
            }

            $groups = [];
            // ⭐ শুধু রিপোর্ট সেন্টারের সারি — বাঁয়ের মেনুতে নয়, তবু রিপোর্ট সেন্টার পায় (মালিকের মেনু ছাঁটাই, নিয়ম ক, ২২ ডিসেম্বর ২০২৬)
            $center = [];
            // ⓘ রেলের শুরুর ক্রমের জন্য — মডিউলের কতগুলো পাতা এই মানুষ খুলতে পারেন ([[arranged()]])
            $offered = 0;
            $open = 0;

            foreach ($module->menu as $group => $items) {
                $visible = [];
                $centerRows = [];

                foreach ($items as $item) {
                    $planned = (bool) ($item['planned'] ?? false);

                    /*
                     * ── এখনো তৈরি হয়নি এমন স্ক্রিন: দেখা যায়, কিন্তু নিভে ──
                     *
                     * ২৮ আগস্ট ২০২৬-এ এগুলো মেনু থেকে **সরিয়ে** দেওয়া
                     * হয়েছিল, আর কারণটা ভালো ছিল: এক মডিউলের ২৯টা সারির
                     * ২৯টাই নিষ্ক্রিয় হলে মেনুটা আর মেনু থাকে না,
                     * প্রতিশ্রুতির তালিকা হয়ে যায়। মানুষ ক্লিক করেন, কিছু
                     * হয় না, আর ভাবেন ব্যবস্থাটা নষ্ট।
                     *
                     * ── কেন ৩ সেপ্টেম্বরে আবার ফিরল ──────────────────────
                     * মালিক রেস্টুরেন্ট মডিউলের জন্য সরাসরি বলেছেন:
                     * *"eigulo shudu fontend menute rako Coming soon diye,
                     * Backend e pore kaj korbo"* — অর্থাৎ সারিগুলো দেখাই
                     * উদ্দেশ্য, কী কী আসছে তা জানানোর জন্য।
                     *
                     * আর পুরনো আশঙ্কাটা এখন খাটে না, সেটা মেপে দেখা
                     * হয়েছে: **পুরো রিপোতে planned সারি ১৮টা, সবগুলোই
                     * রেস্টুরেন্টে** — যে মডিউলটা নিজেই এখনো খোলস।
                     * বাকি বারোটা মডিউলে একটাও নেই, তাই কোনো ভরা মেনু
                     * প্রতিশ্রুতির তালিকা হয়ে যাচ্ছে না।
                     *
                     * `url` থাকে `null`, তাই সারিটা ক্লিক করা যায় না
                     * (`aria-disabled`), আর পাশে "শীঘ্রই" লেখা বসে।
                     * `ModuleMenuTest` `url === null` সারি এড়িয়ে যায়,
                     * আর দুই দিক থেকেই পাহারা দেয়: planned নয় অথচ রুট
                     * নেই — ভাঙে; planned অথচ রুট আছে — সেটাও ভাঙে,
                     * যাতে পতাকাটা নামাতে ভুল না হয়।
                     */
                    if (! $planned && $this->switches->itemIsOn($this->settings, $module, (string) $group, $item)) {
                        $offered++;
                    }

                    if (! $this->allowed($user, $item['permission'] ?? null) && ! $this->pageLets($user, $item['policy'] ?? null)) {
                        continue;
                    }

                    // ⭐ সারির নিজের শর্ত (১৬ ডিসেম্বর ২০২৬) — `shown_when` = [ক্লাস, মেথড, যুক্তি]; মডিউল নিজে বলে কখন দেখাবে (যেমন বন্ধ
                    //   গ্রাহক-ধরনের তালিকা নেই), কোরে কোনো মডিউলের নাম ছাড়াই
                    if (isset($item['shown_when']) && ! $this->shownWhen($item['shown_when'])) {
                        continue;
                    }

                    // ⭐ এক কোম্পানি + এক শাখা — শাখার সারি নেই; দ্বিতীয় শাখা খুললে নিজে ফেরে ([[\App\Core\Support\Tenancy::hides()]])
                    if (Tenancy::hides((string) ($item['route'] ?? ''), (array) ($item['route_params'] ?? []))) {
                        continue;
                    }

                    // ⭐ ভাড়ার ইনস্টলে (প্ল্যাটফর্ম চালু) কোম্পানি আর মডিউল-কেনা সিস্টেম অ্যাডমিন থেকে প্ল্যাটফর্মে যায় (পরিকল্পনা ১৫ ডিসেম্বর ২০২৬);
                    // Adi-র মতো নিজের ইনস্টলে যেমন আছে তেমন
                    if (($item['platform_moves'] ?? false) === true && PlatformRole::enabled()
                        && PlatformRole::of($user) === null) {
                        continue;
                    }

                    /*
                     * তিনটা স্তরের সুইচ — মডিউল, গ্রুপ, সারি।
                     *
                     * ── কেন তিনটা, ৩০ আগস্ট ২০২৬ ─────────────────────
                     * আগে সুইচ পেত কেবল সেই সারিগুলো যারা `module.php`-তে
                     * নিজে একটা `setting` ঘোষণা করেছিল — একশোর বেশি
                     * সারির মধ্যে হাতেগোনা কয়েকটা। মালিক বললেন সবগুলোই
                     * বন্ধ করা যেতে হবে, আর গ্রুপগুলোও।
                     *
                     * কী-গুলো এখন নিয়ম ধরে বানানো হয়
                     * ([[MenuSwitches]]), তাই ১০১তম পর্দাটাও প্রথম দিন
                     * থেকেই সুইচ পায় — কাউকে কিছু ঘোষণা করতে হয় না।
                     *
                     * কোরে কোনো মডিউলের নাম নেই: কী-টা রেজিস্ট্রির
                     * ঘোষণা থেকেই তৈরি (১৯.৭)।
                     */
                    if (! $this->switches->itemIsOn($this->settings, $module, (string) $group, $item)) {
                        continue;
                    }

                    /*
                     * প্যারামিটারসহ রুট — যেমন পাঁচ ধরনের ভাউচার একই
                     * রুটের পাঁচটা ঠিকানা।
                     *
                     * সক্রিয় কি না তা তখন শুধু রুটের নাম দেখে বলা যায় না:
                     * পাঁচটা সারিরই নাম accounts.voucher.index, তাই একটায়
                     * থাকলে পাঁচটাই সক্রিয় দেখাত। প্যারামিটারগুলোও
                     * মেলাতে হয়।
                     */
                    $params = $item['route_params'] ?? [];

                    /*
                     * রুটটা সত্যিই নিবন্ধিত কি না — ⛔ আর এটা `planned`-এর
                     * বিকল্প নয়, তার বাইরের একটা অবস্থা।
                     *
                     * ── কী ঘটেছিল, ১৩ সেপ্টেম্বর ২০২৬ ────────────────────
                     * একটা মডিউলে মেনুর সারিটা বসেছে, কিন্তু রুটগুলো তখনো
                     * নিবন্ধিত হয়নি। ফল: `route()` ছুঁড়ে দিয়েছে, মেনু
                     * নেমে গেছে, আর **যে পর্দাই মেনু আঁকে সেটাই ৫০০** —
                     * পুরো সুইটের ৮০টা ব্যর্থতার ৬৫টা, একটা সারি থেকে।
                     *
                     * ⚠️ `planned` পতাকাটা এই অবস্থাটা ঢাকে না, কারণ ওটা
                     * **হাতে রাখা**: ওটা বলে "ইচ্ছাকৃতভাবে এখনো বানানো
                     * হয়নি"। কিন্তু রুট থাকার **কথা** অথচ নেই — বাসি
                     * রুট-ক্যাশ, নামের টাইপো, অর্ধেক যোগ করা তালিকা — এই
                     * অবস্থায় কেউ পতাকাটা তোলে না, আর তোলার কথাও নয়।
                     *
                     * ⭐ প্যাটার্নটা রিপোতে আগে থেকেই আছে —
                     * [[FinanceDashboard]] লেখে `Route::has(...) ? route(...) : null`।
                     * ড্যাশবোর্ড নিজেকে রক্ষা করত, মেনু করত না; অথচ মেনু
                     * প্রতিটা পর্দায় আঁকা হয়, তাই সেখানে দামটা ৬৫ গুণ।
                     *
                     * ⓘ সারিটা তখন তালিকায় থাকে কিন্তু নিষ্ক্রিয় দেখায় —
                     * নীরবে উধাও হয় না, কারণ উধাও হলে কেউ খুঁজতই না।
                     */
                    $reachable = Route::has($item['route']);

                    $row = [
                        'label' => __($item['label']),
                        // ⓘ অনুবাদের আগের চাবি — রঙিন মেনুর দল আর নিজের আইকন এটা ধরেই ([[MenuLook]]; মালিক, ৮ নভেম্বর ২০২৬)
                        'key' => (string) $item['label'],

                        /*
                         * সারির নিজের আইকন — মালিকের নির্দেশ, ১৩ সেপ্টেম্বর।
                         *
                         * ⓘ আগে এখানে আইকনটা আসতই না, তাই পর্দা বাধ্য হয়ে
                         * **গ্রুপের** আইকন বসাত — আর তাতে একটা গ্রুপের সব
                         * সারি একই চিহ্ন পেত ("লেনদেন"-এর আটটাই ⇄)।
                         *
                         * ⚠️ নামটা এখানে অনুবাদ করা হয় না, কারণ এটা লেখা
                         * নয় — একটা চাবি, আর `x-ui.icon` ওটা দিয়েই আঁকে।
                         * অচেনা নাম দিলে সে চুপ করে কিছুই আঁকে না।
                         */
                        'icon' => $item['icon'] ?? null,

                        /*
                         * ⓘ দলের ভেতরের ভাঁজ — ১৯ সেপ্টেম্বর ২০২৬, মালিক: ভাউচার
                         * তালিকা, আদায়, পরিশোধ, খরচ, জাবেদা, কন্ট্রা *"eigulo mile
                         * ekta group korlei hoy"*। একই `cluster` নামের সারিগুলো
                         * উপরের সারিতে এক ড্রপডাউনে বসে ([[shell.modulebar]])।
                         */
                        'cluster' => $item['cluster'] ?? null,

                        // ⭐ বাঁয়ের মেনুর কোন ভাগে — মডিউলের nav.panel_sections-এর একটা নাম ([[ModuleDefinition::validateNav()]])
                        'section' => $item['section'] ?? null,

                        // ⭐ মডিউলের রিপোর্ট-তালিকার কোন ভাগে (মালিক, ২৪ ডিসেম্বর ২০২৬: "রিপোর্টে ক্লিক করলে … ভাগ করে … সার্চ করে বাছা
                        //   যায়") — `report_center.groups.<নাম>`; না দিলে মডিউলের নামের এক ভাগ ([[ReportCenterController]])
                        'report_group' => $item['report_group'] ?? null,
                        // ⭐ মেনুর ভাঁজ করা "রিপোর্ট"-এ আসে কি না, আর অন্য মডিউলের রিপোর্ট সাজানো তালিকা ([[ReportFold]]; মালিক, ৩০ ডিসেম্বর ২০২৬)
                        'report_fold' => $item['report_fold'] ?? null,
                        'report_catalogue' => $item['report_catalogue'] ?? null,

                        /*
                         * ⭐ সারিটা বারে বসবে, ভাঁজের ভিতরে নয় — ২৪ সেপ্টেম্বর ২০২৬।
                         *
                         * ── ⓘ মালিকের কথা ──────────────────────────────────
                         * *"Control Panel setings er baire thakbe bare"*, আর
                         * *"master group bad diye direct bare menu bosaw"*।
                         *
                         * ── ⚠️ কেন সারি-প্রতি, দল-প্রতি নয় ─────────────────
                         * ⓘ [[shell.modulebar]]-এ `$neverGrouped` আগে থেকেই আছে,
                         * কিন্তু ওটা **গোটা দলটাকে** খোলে। ⛔ সিস্টেম প্রশাসনের
                         * সেটিংস দলে দশটা সারি — কন্ট্রোল প্যানেল বারে আনতে গিয়ে
                         * বাকি নয়টাও বারে উঠে যেত, আর বারটা পড়াই যেত না।
                         *
                         * ⚠️ আর ওটা সব মডিউলের জন্য এক তালিকা: `master` ঢোকালে
                         * হিসাব মডিউলের ঊনত্রিশটা সারিও খুলে যেত।
                         */
                        'loose' => ($item['loose'] ?? false) === true,
                        // ⭐ সারিটা কোন মডিউলের — এক করা মডিউলে অতিথির সারি আশ্রয়দাতার ঘরে বসে, তবু ফোনের সুইচ আর পরীক্ষা জানে কার (২০ নভেম্বর ২০২৬)
                        'module' => $module->code,
                        'route' => $item['route'],
                        /* এখনো তৈরি হয়নি মানে রুটটাও নেই — `route()` ডাকলে
                           ব্যতিক্রম, আর সেটা গোটা মেনু নামিয়ে দিত */
                        'url' => $planned || ! $reachable ? null : route($item['route'], $params),
                        'planned' => $planned,
                        // ⭐ ঢোকার বোতাম — ভরাট রঙে, নতুন ট্যাবে (মালিক, ১৬ ডিসেম্বর ২০২৬: "POS কাউন্টার খুলুন")
                        'cta' => ($item['cta'] ?? false) === true,
                        'active' => ! $planned && $reachable
                            && $this->onThisScreen($item['route'], $exact)
                            && $this->paramsMatch($params),

                        /*
                         * ⭐ সারিটা কত কাজ পড়ে আছে তা বলতে পারে।
                         *
                         * ── মালিকের কথা, ৫ সেপ্টেম্বর ২০২৬ ──────────────
                         * সরাসরি ক্রয়ের পর্দায় একটা **স্থায়ী** নোটিশ
                         * বসানো ছিল — *"মাল ঢোকে বসানো হয়নি অবস্থায়…"*।
                         * তিনি ধরলেন: *"এটার জন্য Notice board আছে কেন?
                         * All time Notice চলছে কী জন্য?"*
                         *
                         * ⚠️ কথাটা ঠিক: যে লেখা রোজ ওঠে তা কেউ পড়ে না,
                         * আর তখন **একই জায়গার আসল সতর্কতাগুলোও** পড়া বন্ধ
                         * হয়ে যায়। ⓘ কাউন্টারের লোক দিনে পঞ্চাশবার ঐ
                         * পর্দা খোলেন।
                         *
                         * ⭐ **সংখ্যা তথ্য, বাক্য উপদেশ।** "৩" দেখলে মানুষ
                         * ক্লিক করেন; একটা উপদেশ পড়ে কেউ কিছু করেন না।
                         *
                         * ── ⚠️ কোরে কোনো মডিউলের নাম নেই ────────────────
                         * সারিটা নিজেই বলে সংখ্যাটা কে গোনে
                         * (`'count' => SomeService::class`), আর কোর কেবল
                         * ডাকে। ⛔ নাহলে §১৯.৭ ভাঙত, আর অনুমোদন-অপেক্ষা বা
                         * চেকের মেয়াদ যোগ করতে এই ফাইলটা আবার খুলতে হত।
                         *
                         * ⓘ শূন্য হলে ব্যাজ নেই — একটা "০" ব্যাজ প্রতিদিন
                         * চোখে পড়ে আর কিছুই বলে না, অর্থাৎ ঐ স্থায়ী
                         * নোটিশেরই আরেক রূপ।
                         */
                        'badge' => $planned ? null : $this->badge($item),
                    ];

                    // ⓘ `center_only` — সারিটা মেনুতে আঁকা হয় না, কেবল রিপোর্ট সেন্টার আর রিটেইল রিপোর্টের তালিকা পড়ে ([[ReportCenterController]])
                    if (($item['center_only'] ?? false) === true) {
                        $centerRows[] = $row;
                        if (! $planned) {
                            $open++;
                        }

                        continue;
                    }

                    if (($item['master_list'] ?? false) === true) {
                        $lists[] = $row;
                    }

                    $visible[] = $row;

                    if (! $planned) {
                        $open++;
                    }
                }

                if ($visible !== []) {
                    $groups[$group] = $visible;
                }

                if ($centerRows !== []) {
                    $center[$group] = $centerRows;
                }
            }

            if ($groups === []) {
                continue;
            }

            $listed = $this->listedReports($user, $module, $exact);
            if ($listed !== []) {
                $center['reports'] = [...($center['reports'] ?? []), ...$listed];
            }

            $menu[] = [
                'center' => $center,
                'code' => $module->code,
                'label' => $module->label(),
                'icon' => $module->code,
                'section' => $module->nav['section'],
                'order' => $module->nav['order'],
                // ⓘ খোলা পাতার অনুপাত, দশ-হাজার ভাগে পূর্ণসংখ্যা (০–১০০০০) — রেলের শুরুর ক্রম ([[arranged()]]); মালিক সব খোলেন, তাই
                //   সবার ১০০০০, ক্রম আগের মতোই। ⓘ কিছুই দেওয়া নেই (কেবল "শীঘ্রই" পাতা) মানে কিছুই আটকানো নয় — তাই ১০০০০।
                // ⛔ ভগ্নাংশ (float) নয় — টাকার পাহারা যেকোনো float ধরে ([[MoneyIsNeverAFloatTest]], cb-ma-5, ২৫ অক্টোবর ২০২৬); intdiv-এ
                //   ক্রম একই থাকে, আর সমান অনুপাত সমানই থাকে
                'reach' => $offered > 0 ? intdiv($open * 10000, $offered) : 10000,

                /* কার ভেতরে বসবে — [[MenuBuilder::settleGuestsIntoTheirHosts()]]
                   এটা দেখে সিদ্ধান্ত নেয়, তারপর কী-টা আর থাকে না। */
                // ⛔ SAP আর Dynamic রূপে কেউ কারও ভেতরে বসে না — এক করার আগের মতো আলাদা টাইল ([[Ui::keepsModulesApart()]])
                'under' => $merged ? ($module->nav['under'] ?? null) : null,

                // ⭐ অতিথিরা ভিতরে বসলে টাইলের নাম ("হিসাব ও অর্থ"), আর এক করা ড্যাশবোর্ডের ট্যাবে এই মডিউলের নাম (২০ নভেম্বর ২০২৬)
                'merged_label' => isset($module->nav['merged_label']) ? __($module->nav['merged_label']) : null,
                'tab' => isset($module->nav['tab']) ? __($module->nav['tab']) : $module->label(),
                // ⓘ অতিথি হয়ে বসলে তার ড্যাশবোর্ড-সারির নাম ("অর্থ / ট্রেজারি ড্যাশবোর্ড") — দুইটা "ড্যাশবোর্ড" পাশাপাশি না বসে; একা থাকলে আগের নাম
                'dashboard_label' => isset($module->nav['dashboard_label']) ? __($module->nav['dashboard_label']) : null,

                // ⭐ বাঁয়ের মেনুর ভাগ, এই ক্রমে — খালি মানে ভাগ নেই, আগের মতো এক তালিকা
                'panel_sections' => $module->nav['panel_sections'] ?? [],
                // ⭐ একা সারির ভাগ মাথা ছাড়া (Managio-র রিটেইল ম্যানেজমেন্ট, [[ModuleDefinition::editionNav()]])
                'lone_rows_plain' => $module->nav['lone_rows_plain'] ?? false,

                /*
                 * এই টাইলটা যে যে মডিউলের রুট ঢেকে রাখে — নিজেরটা, আর
                 * ভেতরে বসা অতিথিদেরগুলো।
                 *
                 * শেলের আটটা চেহারা "আমি কোথায়" প্রশ্নের শেষ ভরসা হিসেবে
                 * রুটের উপসর্গ দেখে। অতিথির টাইল রেলে নেই, তাই তার কোড
                 * এখানে না থাকলে `customer.portal`-এর মতো পাতায় কোনো
                 * টাইলেই দাগ পড়ত না।
                 */
                'codes' => [$module->code],

                'groups' => $this->inFixedOrder($groups),
            ];
        }

        return $this->keepTheHost($this->inNavOrder($this->settleGuestsIntoTheirHosts($this->collectTheLists($menu, $lists))));
    }

    /**
     * ⭐ প্রতিটা মডিউলের মাস্টার তালিকা (`master_list` লেখা সারি) মাস্টার ডাটার মেনুতেও — মালিক, ৩০ ডিসেম্বর ২০২৬: "100% লিস্ট মাস্টার
     *   ডাটায় থাকবে, মানে দুই জায়গাতেই কাজ করা যাবে"।
     *
     * ⓘ সারি আগেই ছাঁকা (চাবি, সুইচ, ব্যবসার ধরন), তাই যা নিজের মডিউলে দেখা যায় না, এখানেও না। ⓘ একই ঠিকানা দুবার নয় — মাস্টার ডাটার
     *   নিজের লেখা সারি (গ্রাহক, পণ্য, হিসাবের খাত …) আগে।
     *
     * @param  list<array<string, mixed>>  $menu
     * @param  list<array<string, mixed>>  $lists
     * @return list<array<string, mixed>>
     */
    private function collectTheLists(array $menu, array $lists): array
    {
        foreach ($menu as $i => $entry) {
            if (! ($this->registry->get($entry['code'])?->nav['collects_lists'] ?? false)) {
                continue;
            }

            $have = [];
            foreach ($entry['groups'] as $rows) {
                foreach ($rows as $row) {
                    $have[(string) $row['url']] = true;
                }
            }

            foreach ($lists as $row) {
                if ($row['url'] === null || isset($have[$row['url']])) {
                    continue;
                }

                $have[$row['url']] = true;
                $menu[$i]['groups']['master'][] = ['cluster' => null, 'section' => null, 'loose' => false, 'badge' => null, 'collected' => true] + $row;
            }

            $menu[$i]['groups'] = $this->inFixedOrder($menu[$i]['groups']);
        }

        return $menu;
    }

    /**
     * ⭐ যে মডিউল থেকে ঢুকলেন, ঘর সেটাই থাকে — মালিক, ১৬ ডিসেম্বর ২০২৬: "লিঙ্ক এখানে আসবে, বাট পর্দা, মেনু বার সব কিছু এই
     *   জায়গাতেই থাকবে … এক পর্দা সাইডে আরেক জায়গায় চলে যাওয়াটা বিশৃঙ্খলা" (Dynamics 365 / Odoo-র নিয়ম)।
     *
     * ⓘ একই পাতা দুই মডিউলের মেনুতে থাকলে (মাস্টার ডাটার "গুদাম" আর মজুদের "গুদাম") দুই সারির ঠিকানায় `_via=<মডিউল>` বসে;
     *   চাপলে সেটা সেশনে মনে থাকে, আর পরের পাতাগুলোতেও (খোলা, সম্পাদনা, সংরক্ষণ) সেই মডিউলের সারিই "এখানে আছেন" — অন্যটার দাগ
     *   ওঠে। ⓘ যে পাতা কেবল এক মডিউলে, সেখানে কিছুই বদলায় না; মনে রাখা মডিউলের সারি না মিললে আগের নিয়ম (প্রথমটা)।
     *
     * @param  list<array<string, mixed>>  $menu
     * @return list<array<string, mixed>>
     */
    private function keepTheHost(array $menu): array
    {
        $via = request()->query('_via');
        if (is_string($via) && preg_match('/^[a-z_]{2,40}$/', $via) === 1 && request()->hasSession()) {
            request()->session()->put('menu.host', $via);
        }

        // একই রুট কোন কোন টাইলে — একাধিকে থাকলে ঠিকানায় টাইলের নাম
        $routeHomes = [];
        foreach ($menu as $entry) {
            foreach ($entry['groups'] as $rows) {
                foreach ($rows as $row) {
                    if (($row['url'] ?? null) !== null) {
                        $routeHomes[$row['route']][$entry['code']] = true;
                    }
                }
            }
        }

        $activeIn = [];
        foreach ($menu as $i => $entry) {
            foreach ($entry['groups'] as $group => $rows) {
                foreach ($rows as $j => $row) {
                    if (($row['url'] ?? null) !== null && count($routeHomes[$row['route']] ?? []) > 1) {
                        $menu[$i]['groups'][$group][$j]['url'] = $row['url'].(str_contains($row['url'], '?') ? '&' : '?').'_via='.$entry['code'];
                    }
                    if ($row['active'] ?? false) {
                        $activeIn[$entry['code']] = true;
                    }
                }
            }
        }

        $host = request()->hasSession() ? request()->session()->get('menu.host') : null;

        // ⓘ মনে রাখা মডিউলের কোনো সারি এই পাতায় নেই মানে মানুষটা অন্য ঘরে চলে গেছেন — ভুলে যাই, যাতে পরে বিক্রয় থেকে গ্রাহক খুললে
        //   পুরনো "মাস্টার ডাটা" ফিরে না আসে
        if (is_string($host) && $activeIn !== [] && ! isset($activeIn[$host])) {
            request()->session()->forget('menu.host');
            $host = null;
        }

        /*
         * ⭐ কেবল ধার-নেওয়া সারি জ্বলছে, অথচ পাতার নিজের মডিউলের ঘরে একই রুটের নিজের সারি আছে — সেগুলো জ্বলেনি কেবল রুটের
         *   প্রশ্ন-চিহ্নের জন্য (যেমন সরবরাহকারীর ধরনের সারি `supplier.index?kind=VENDOR`; /suppliers/create-এ ধরন নেই)। তখনও নিজের
         *   ঘরই জ্বলে, নিচের একই নিয়মে (fc22) — ⛔ আগে মাস্টার ডাটার "সরবরাহকারী" সারি একাই জ্বলত, তাই সরবরাহকারীর পাতায় মাস্টার
         *   ডাটার মেনু আসত (nL1: APrincipalIsTheFactoryAndASupplierIsAServiceTest)। ⓘ মাস্টার ডাটা থেকে এলে (`_via`) সেটাই থাকে।
         */
        if (count($activeIn) === 1 && ! is_string($host)) {
            $menu = $this->litInItsOwnHome($menu);
        }

        if (count($activeIn) < 2) {
            return $menu;
        }

        /*
         * ⭐ কোন ঘর থেকে আসা মনে নেই, অথচ একই পাতা কয়েক ঘরে জ্বলছে (ধার-নেওয়া সারি, `'from'`: মাস্টার ডাটা আর ডিজিটাল কমার্সে
         *   "পণ্য", ১৬ ডিসেম্বর ২০২৬) — তখন পাতার নিজের মডিউলের সারিটাই জ্বলে, ধার-নেওয়া কপিগুলো নয় (fc22 লাল, ১৮ ডিসেম্বর ২০২৬:
         *   /inventory/products-এ তিনটা সারি একসাথে)। ⓘ নিজের সারি = যে সারির রুট তার ঘোষণাকারী মডিউলের নামে শুরু।
         *   নিজের সারি কোথাও না জ্বললে আগের মতোই সব থাকে।
         */
        if (! is_string($host) || ! isset($activeIn[$host])) {
            $host = $this->ownHomeOfTheLitRow($menu);

            if ($host === null) {
                return $menu;
            }
        }

        foreach ($menu as $i => $entry) {
            if ($entry['code'] === $host) {
                continue;
            }
            foreach ($entry['groups'] as $group => $rows) {
                foreach ($rows as $j => $row) {
                    $menu[$i]['groups'][$group][$j]['active'] = false;
                }
            }
        }

        return $menu;
    }

    /**
     * অতিথি মডিউলের সারিগুলো আশ্রয়দাতার টাইলে বসায়, আর তার নিজের টাইল তুলে নেয়।
     *
     * ⭐ ২০ নভেম্বর ২০২৬ থেকে চালু — মালিকের তিনটা এক করা মডিউল (SAP S/4 · D365 · Oracle · NetSuite-এর মতো এক মডিউলে কয়েক ভাগ):
     *   হিসাব ও অর্থ = হিসাব + অর্থ + স্থায়ী সম্পদ · বিক্রয় = বিক্রয় + গ্রাহক + বাকি নিয়ন্ত্রণ + অফার ও প্রণোদনা · ক্রয় = ক্রয় + সরবরাহকারী।
     *   ⓘ অতিথিরা নিজেদের `module.php`-তে `nav.under` বলে; আশ্রয়দাতা `nav.merged_label` দিলে টাইলের নাম বদলায়, আর ড্যাশবোর্ড ট্যাবে
     *   সদস্যরা ([[membersOf()]], [[shell.merged-tabs]])। মেনুর দল ও ক্রম `resources/menu-look.php`-এ ([[MenuLook::arrange()]])।
     *   ⛔ রুট, চাবি, ঠিকানা, ডাটা — কিছুই বদলায়নি; অতিথি বন্ধ হলে তার সারি আসে না, আশ্রয়দাতা বন্ধ হলে অতিথি নিজের টাইলে।
     * ⭐ ২৩ নভেম্বর ২০২৬ — চতুর্থটা: সিস্টেম ও প্রশাসন = সিস্টেম প্রশাসন + নিয়ন্ত্রণ ও নিরীক্ষা + ব্যাকআপ (D365 System administration,
     *   SAP Basis)। আশ্রয়দাতার মেনু ভাগে ভাগে (`panel_sections`), তাই অতিথিরা নিজের নিজের ভাগে, শেষে।
     *
     * ⓘ (৪ সেপ্টেম্বরের লেখা, ইতিহাস) তখন কোনো মডিউল `nav.under` ঘোষণা করত না:
     *
     * ── তাহলে রাখা কেন, ৪ সেপ্টেম্বর ২০২৬ ────────────────────────────
     * সকালে গ্রাহক বিক্রয়ের ভেতরে আর সরবরাহকারী ক্রয়ের ভেতরে বসানো
     * হয়েছিল, মালিকের নির্দেশে; বিকেলে তিনি সিদ্ধান্ত ফিরিয়ে নিয়েছেন।
     *
     * যন্ত্রটা রয়ে গেল দুইটা কারণে। এক, সিদ্ধান্তটা রুচির — কাল আবার
     * বদলাতে পারে, আর তখন এটা এক লাইনের কাজ। দুই, এর সাথে আসা `codes`
     * কী-টা **সত্যিকারের একটা বাগ সারিয়েছে**: শেলের আটটা চেহারা "আমি
     * কোথায় আছি" বের করত রুটের উপসর্গ দেখে, আর সেই নিয়মটা আটবার কপি
     * করা ছিল। ⓘ `codes` না থাকলে নবম চেহারাটা আবার নিজের কপি লিখত।
     *
     * ⛔ তাই এটা মৃত কোড নয়, **অব্যবহৃত পথ** — আর পার্থক্যটা এখানে
     * লেখা থাকল, যাতে কেউ ছয় মাস পরে "কেউ ডাকে না" দেখে মুছে ফেলার
     * আগে জানে কী সাথে যাবে।
     *
     * ── কেন সারি সরে, ঘোষণা নয় ───────────────────────────────────────
     * মালিকের শর্ত ছিল *"ব্যাকএন্ড যেমন আছে তেমন থাকবে"*। তাই
     * `module.php`-র `menu` অ্যারে, অনুমতি, রুট, ড্যাশবোর্ড — কিছুই
     * ছোঁয়া হয় না; কেবল **তৈরি হয়ে যাওয়া** সারিগুলো অন্য টাইলে জোড়া হয়।
     *
     * ফলে অনুমতিও মেশে না: প্রতিটা সারি আগেই তার নিজের `permission`
     * দিয়ে ছাঁকা হয়ে এসেছে। যাঁর বিক্রয় আছে অথচ গ্রাহক নেই, তিনি
     * বিক্রয়ের টাইলে গ্রাহকের একটা সারিও দেখবেন না।
     *
     * ── আশ্রয়দাতাকে না পেলে ──────────────────────────────────────────
     * অতিথি **নিজের টাইলেই** থেকে যায়। আশ্রয়দাতা অনুপস্থিত থাকতে পারে
     * তিনভাবে: কোডটা ভুল, মডিউলটা এই কোম্পানিতে বন্ধ, বা এই
     * ব্যবহারকারীর সেখানে একটাও দৃশ্যমান সারি নেই। তিনটার কোনোটাই
     * "গ্রাহকের পর্দাগুলো আর কোথাও থেকে খোলা যায় না" হওয়ার যোগ্য কারণ নয়।
     *
     * @param  list<array<string, mixed>>  $menu
     * @return list<array<string, mixed>>
     */
    private function settleGuestsIntoTheirHosts(array $menu): array
    {
        $at = [];

        foreach ($menu as $i => $entry) {
            $at[$entry['code']] = $i;
        }

        $absorbed = [];

        /*
         * ⓘ অতিথিরা মেনুর ক্রমে (দল, তারপর নম্বর) বসে — বুটের ক্রমে নয়: সিস্টেম ও প্রশাসনে নিয়ন্ত্রণ ও নিরীক্ষা আগে, ব্যাকআপ পরে
         *   (মালিক, ২৩ নভেম্বর ২০২৬), অথচ বুটে ব্যাকআপ আগে (হিসাব তার উপর দাঁড়ায়)। আগের তিনটা এক করা মডিউলে দুই ক্রম একই।
         */
        $sections = array_flip(ModuleDefinition::NAV_SECTIONS);
        $visit = array_keys($menu);
        usort($visit, fn (int $a, int $b): int => [$sections[$menu[$a]['section']] ?? PHP_INT_MAX, $menu[$a]['order'], $menu[$a]['code']]
            <=> [$sections[$menu[$b]['section']] ?? PHP_INT_MAX, $menu[$b]['order'], $menu[$b]['code']]);

        foreach ($visit as $i) {
            $entry = $menu[$i];

            if ($entry['under'] === null || ! isset($at[$entry['under']])) {
                continue;
            }

            /*
             * অতিথির আশ্রয়দাতা নিজেও অতিথি হতে পারে। তখন সারিগুলো
             * সবচেয়ে বাইরের টাইলে যাওয়া উচিত, নাহলে ওরা এমন একটা
             * টাইলে বসত যেটা নিজেই তুলে নেওয়া হচ্ছে — অর্থাৎ চুপচাপ
             * হারিয়ে যেত। বৃত্ত হলে (ক ভেতরে খ, খ ভেতরে ক) লুপটা
             * থামে আর দুইজনেই নিজের টাইলে থাকে।
             */
            $host = $at[$entry['under']];
            $seen = [$i => true];

            while ($menu[$host]['under'] !== null && isset($at[$menu[$host]['under']])) {
                if (isset($seen[$host])) {
                    continue 2;
                }

                $seen[$host] = true;
                $host = $at[$menu[$host]['under']];
            }

            if ($host === $i) {
                continue;
            }

            /*
             * আশ্রয়দাতার নিজের সারির **পরে** — মালিকের সিদ্ধান্ত,
             * ৪ সেপ্টেম্বর ২০২৬। রোজকার কাজ কাউন্টারে, তাই ওটাই আগে।
             *
             * কী-তে অতিথির কোড জুড়ে দেওয়া হয় যাতে দুইজনের `master`
             * একে অপরকে চাপা না দেয়। নামটা পর্দায় আসে না — শেল
             * `groups` সমতল করে পড়ে — এটা কেবল ক্রমের বালতি।
             */
            foreach ($entry['groups'] as $group => $rows) {
                if ($group === 'dashboard' && ($entry['dashboard_label'] ?? null) !== null) {
                    $rows = array_map(fn (array $row): array => ['label' => $entry['dashboard_label']] + $row, $rows);
                }

                /*
                 * ⭐ আশ্রয়দাতার বাঁয়ের মেনু ভাগে ভাগে (`panel_sections`, সিস্টেম প্রশাসন) — অতিথির সারিগুলো তার নিজের ভাগে, নাম অতিথির
                 *   কোড ধরে (`<host>::menu.section_<guest>`), আশ্রয়দাতার ভাগগুলোর পরে (মালিক, ২৩ নভেম্বর ২০২৬: সিস্টেম ও প্রশাসন)।
                 *   ⓘ নইলে ভাগ-না-বলা সারি শেষ ভাগের ("নিরীক্ষা") নিচে মাথা ছাড়া বসত। ভাগ নেই এমন আশ্রয়দাতায় কিছুই বদলায় না।
                 */
                if (($menu[$host]['panel_sections'] ?? []) !== []) {
                    $rows = array_map(fn (array $row): array => ['section' => $entry['code']] + $row, $rows);
                }

                /*
                 * ⓘ মেনু ছাঁটাই, নিয়ম ক (মালিক, ২২ ডিসেম্বর ২০২৬): প্রতিটা মডিউলের এক "রিপোর্ট" সারি রিপোর্ট সেন্টারে যায়। এক করা টাইলে
                 *   সেন্টার একটাই — আশ্রয়দাতার (বা আগের অতিথির) সারি থাকলে অতিথিরটা দ্বিতীয়বার বসে না; কেউ না থাকলে প্রথমটা থাকে।
                 */
                $rows = array_values(array_filter($rows, fn (array $row): bool => ($row['route'] ?? null) !== 'reports.center'
                    || ! $this->hasReportCenterRow($menu[$host]['groups'])));

                if ($rows === []) {
                    continue;
                }

                $menu[$host]['groups'][$entry['code'].':'.$group] = $rows;
                // ⓘ ড্রপডাউনের দলের নাম (Dynamic, উপরের মেনু) — "অর্থ · লেনদেন"; আশ্রয়দাতার নিজের দলগুলো আগের মতোই
                $menu[$host]['group_titles'][$entry['code'].':'.$group] = $entry['label'].' · '.__('core.menu.'.$group);
            }

            foreach ($entry['center'] ?? [] as $group => $rows) {
                $menu[$host]['center'][$entry['code'].':'.$group] = $rows;
            }

            $menu[$host]['codes'][] = $entry['code'];
            if (($menu[$host]['panel_sections'] ?? []) !== []) {
                $menu[$host]['panel_sections'][] = $entry['code'];
            }
            $menu[$host]['guest_labels'][$entry['code']] = $entry['label'];
            $menu[$host]['guests'][] = $entry;
            $absorbed[$i] = true;
        }

        foreach ($menu as $i => $entry) {
            $menu[$i]['group_titles'] ??= [];
            $menu[$i]['members'] = $this->membersOf($entry);

            /* ⭐ অতিথি সত্যিই বসলে তবেই নতুন নাম — অর্থ বন্ধ থাকলে টাইলটা আগের "হিসাব"ই */
            if (($entry['guests'] ?? []) !== [] && ($entry['merged_label'] ?? null) !== null) {
                $menu[$i]['label'] = $entry['merged_label'];
            }

            unset($menu[$i]['guests']);
        }

        return array_values(array_filter(
            $menu,
            static fn (int $i): bool => ! isset($absorbed[$i]),
            ARRAY_FILTER_USE_KEY,
        ));
    }

    /**
     * জ্বলা সারিগুলোর মধ্যে যেটা তার নিজের মডিউলের (রুট `<মডিউল>.`-এ শুরু) — সেই সারির ঘরের কোড; না থাকলে null।
     *
     * @param  list<array<string, mixed>>  $menu
     */
    /**
     * ⓘ [[keepTheHost()]]-এর এক ঘর জ্বলার ক্ষেত্র: জ্বলা সারিগুলো সব ধার-নেওয়া হলে, আর পাতার রুটের মডিউলের নিজের ঘরে সেই রুটের
     *   নিজের সারি থাকলে — আলো সেখানে সরে (প্রথম নিজের সারি), ধার-নেওয়া কপি নেভে। নইলে মেনু যেমন ছিল।
     *
     * @param  list<array<string, mixed>>  $menu
     * @return list<array<string, mixed>>
     */
    private function litInItsOwnHome(array $menu): array
    {
        $routeModule = Str::before((string) request()->route()?->getName(), '.');
        $litRoutes = [];
        foreach ($menu as $entry) {
            foreach ($entry['groups'] as $rows) {
                foreach ($rows as $row) {
                    if (! ($row['active'] ?? false)) {
                        continue;
                    }
                    if ((string) ($row['module'] ?? '') === $routeModule) {
                        return $menu;
                    }
                    $litRoutes[(string) $row['route']] = true;
                }
            }
        }

        foreach ($menu as $i => $entry) {
            foreach ($entry['groups'] as $group => $rows) {
                foreach ($rows as $j => $row) {
                    if (($row['url'] ?? null) !== null && ! ($row['collected'] ?? false) && (string) ($row['module'] ?? '') === $routeModule
                        && isset($litRoutes[(string) $row['route']])) {
                        foreach ($menu as $k => $other) {
                            foreach ($other['groups'] as $g => $otherRows) {
                                foreach ($otherRows as $r => $_) {
                                    $menu[$k]['groups'][$g][$r]['active'] = false;
                                }
                            }
                        }
                        $menu[$i]['groups'][$group][$j]['active'] = true;

                        return $menu;
                    }
                }
            }
        }

        return $menu;
    }

    private function ownHomeOfTheLitRow(array $menu): ?string
    {
        foreach ($menu as $entry) {
            foreach ($entry['groups'] as $rows) {
                foreach ($rows as $row) {
                    // ⛔ মাস্টার ডাটায় বসা কপিতেও মডিউলের নাম আসলটার — ওটা নিজের ঘর নয় (নইলে সিস্টেমের "ব্যবহারকারী" খুললে মাস্টার ডাটার মেনু আসত)
                    if (($row['active'] ?? false) && ! ($row['collected'] ?? false) && str_starts_with((string) $row['route'], ((string) ($row['module'] ?? '')).'.')) {
                        return (string) $entry['code'];
                    }
                }
            }
        }

        return null;
    }

    /**
     * ⭐ এক করা মডিউলের সদস্যরা, ট্যাবের ক্রমে — আশ্রয়দাতা আগে, তারপর অতিথিরা (মালিক, ২০ নভেম্বর ২০২৬: "ড্যাশবোর্ড ট্যাবে —
     * হিসাব · অর্থ / ট্রেজারি · স্থায়ী সম্পদ")। ⓘ প্রতিটার ড্যাশবোর্ডের সারি = তার নিজের `dashboard` দলের প্রথম খোলা সারি; সারি না
     * থাকলে (চাবি নেই, সুইচ বন্ধ) ট্যাবও নেই। অতিথি না থাকলে খালি — একা মডিউলে ট্যাব আঁকা হয় না ([[shell.merged-tabs]])।
     *
     * @param  array<string, mixed>  $entry
     * @return list<array{code: string, tab: string, url: string, active: bool}>
     */
    private function membersOf(array $entry): array
    {
        if (($entry['guests'] ?? []) === []) {
            return [];
        }

        $members = [];

        foreach ([$entry, ...$entry['guests']] as $member) {
            // ⓘ আশ্রয়দাতার `dashboard` দলে কেবল তার নিজের সারি — অতিথির ড্যাশবোর্ড `অতিথি:dashboard` দলে বসে
            $row = collect($member['groups']['dashboard'] ?? [])->first(fn (array $r): bool => ($r['url'] ?? null) !== null);

            if ($row === null) {
                continue;
            }

            $members[] = [
                'code' => (string) $member['code'],
                'tab' => (string) ($member['tab'] ?? $member['label']),
                'url' => (string) $row['url'],
                'active' => (bool) ($row['active'] ?? false),
            ];
        }

        return $members;
    }

    /**
     * মডিউলগুলো মালিকের দেওয়া ক্রমে — দল, তারপর দলের ভেতরের নম্বর।
     *
     * ── কেন এখানে সাজানো, রেজিস্ট্রিতে নয় ────────────────────────────
     * [[ModuleRegistry::all()]] নির্ভরতার ক্রমে দেয়, আর সেটা **ঠিকই
     * আছে** — মাইগ্রেশন, ইভেন্ট নিবন্ধন আর বুট ওই ক্রমেই চলতে হয়।
     * ওখানে হাত দিলে মেনু সুন্দর হত আর বুট ভাঙত।
     *
     * তাই সাজানোটা এখানে, একদম শেষে: রেজিস্ট্রি মেশিনের প্রশ্নের উত্তর
     * দেয়, MenuBuilder মানুষের।
     *
     * ── অসম্পূর্ণ দল নিয়ে চিন্তা নেই ─────────────────────────────────
     * অনুমতি বা সুইচের কারণে একটা গোটা দল খালি হয়ে যেতে পারে (যেমন
     * বিক্রয়কর্মী FINANCE-এর কিছুই দেখেন না)। তখন ওই দলের কোনো মডিউলই
     * `$menu`-তে আসে না, তাই শিরোনামটাও আঁকা হয় না — [[shell.sidebar]]
     * শিরোনাম বসায় **যা আছে তার উপর**, আগে থেকে ঠিক করা তালিকার উপর নয়।
     *
     * @param  list<array<string, mixed>>  $menu
     * @return list<array<string, mixed>>
     */
    private function inNavOrder(array $menu): array
    {
        $sections = array_flip(ModuleDefinition::NAV_SECTIONS);

        usort($menu, function (array $a, array $b) use ($sections): int {
            return [$sections[$a['section']], $a['order'], $a['code']]
                <=> [$sections[$b['section']], $b['order'], $b['code']];
        });

        return $menu;
    }

    /**
     * ⭐ বাঁ রেলের ক্রম এই মানুষের জন্য — পিন আর নিজের ক্রম, নইলে খোলা পাতার অনুপাতে (মালিক আর fe, ২৪ অক্টোবর ২০২৬)।
     *
     *   · নিজের সাজ (`users.nav_layout.order`) থাকলে সেটাই; তাতে নেই এমন মডিউল (নতুন চাবি, নতুন মডিউল) পরে, আগের ক্রমে।
     *   · না থাকলে খোলা পাতার অনুপাত (`reach`) বেশি আগে, সমান হলে আগের ক্রম — বিক্রয়কর্মীর বিক্রয় আর গ্রাহক উপরে; মালিক সব
     *     খোলেন, সবার অনুপাত ১, তাই তাঁর রেল আগের মতোই।
     *   · `pinned` — রেল জায়গা না পেলেও এগুলো বারে থাকে ([[rail-fit.js]]); `grouped` — ক্রম দলে দলে আগের মতো কি না, দলের
     *     সোনালি রেখা কেবল তখন ([[shell.sidebar]]), নিজের বা হিসাব-করা ক্রমে দল মিশে যায়, রেখার মানে থাকে না।
     * ⓘ রেল আর লঞ্চার ([[shell.launcher]]) ডাকে — ফোনের `/me` আর পাতার নিজের মেনু আগের মতোই। ⛔ চাবিহীন মডিউল এখানে আসেই না ([[forUser()]] আগেই ছাঁকে)।
     *
     * @param  list<array<string, mixed>>  $menu  [[forUser()]]-এর ফল
     * @return list<array<string, mixed>>
     */
    public function arranged(array $menu, ?User $user): array
    {
        $layout = is_array($user?->nav_layout) ? $user->nav_layout : [];
        $order = array_values(array_filter((array) ($layout['order'] ?? []), 'is_string'));
        $pinned = array_values(array_filter((array) ($layout['pinned'] ?? []), 'is_string'));
        $before = array_column($menu, 'code');
        $at = array_flip($before);

        if ($order !== []) {
            $rank = array_flip($order);
            usort($menu, fn (array $a, array $b): int => [$rank[$a['code']] ?? PHP_INT_MAX, $at[$a['code']]]
                <=> [$rank[$b['code']] ?? PHP_INT_MAX, $at[$b['code']]]);
        }
        /* ⓘ ১৬ ডিসেম্বর ২০২৬, মালিক: মডিউলের ক্রম আন্তর্জাতিক নিয়মে স্থির (ModuleDefinition::NAV_SECTIONS + nav.order) —
           খোলা পাতার অনুপাত (`reach`) দিয়ে আর ওলট-পালট নয়; "শীঘ্রই" সারি থাকা মডিউল নিচে নামত, তাই ক্রম ভাঙত। */

        $grouped = array_column($menu, 'code') === $before;

        return array_map(fn (array $m): array => [
            ...$m,
            'pinned' => in_array($m['code'], $pinned, true),
            'grouped' => $grouped,
        ], $menu);
    }

    /**
     * ⭐ ভূমিকা ধরে ফোনের চারটা — `config/abos.php`-এর `phone_four` (ভূমিকা → চারটা মডিউলের কোড; ক্রমটা অগ্রাধিকার)। ⓘ কনফিগে, এখানে
     * নয়: Core মডিউল বা পক্ষের নাম হাতে লেখে না ([[TheDealerPaidTheCompanyNotMeTest]], ৩১ অক্টোবর ২০২৬ Mac-এ ধরা)।
     *
     * @return array<string, list<string>>
     */
    public static function phoneFour(): array
    {
        return (array) config('abos.phone_four', []);
    }

    /**
     * ভূমিকার নাম → উপরের দল। নাম বড়-ছোট হাতের অক্ষর আর ফাঁকা/`_` ছাড়া মেলে — টেমপ্লেটের নাম ("Field Sales", "Accountant") আর
     * কোম্পানির নিজের দেওয়া নাম (লাইভে "WAREHOUSE_IN_CHARGE", "SR", "ACCOUNTS") দুটোই।
     */
    private const ROLE_KIND = [
        'superadmin' => 'owner', 'owner' => 'owner',
        'admin' => 'admin', 'useradmin' => 'admin',
        'manager' => 'manager', 'branchincharge' => 'manager',
        'accountant' => 'accounts', 'accounts' => 'accounts',
        'purchase' => 'purchase', 'purchaseofficer' => 'purchase',
        'warehouse' => 'warehouse', 'warehouseincharge' => 'warehouse',
        'hr' => 'hr',
        'sr' => 'sales', 'fieldsales' => 'sales', 'dsm' => 'sales', 'asm' => 'sales', 'rsm' => 'sales', 'salesman' => 'sales',
        'counter' => 'counter',
    ];

    /** এই মানুষের ভূমিকার দল — [[phoneFour()]]-এর ক্রমে প্রথমটা; চেনা কোনো ভূমিকা না থাকলে null */
    public function phoneKind(?User $user): ?string
    {
        $kinds = [];
        foreach ($user?->roles ?? [] as $role) {
            $key = (string) preg_replace('/[^a-z]/', '', strtolower((string) $role->name));
            if (isset(self::ROLE_KIND[$key])) {
                $kinds[self::ROLE_KIND[$key]] = true;
            }
        }

        foreach (array_keys(self::phoneFour()) as $kind) {
            if (isset($kinds[$kind])) {
                return $kind;
            }
        }

        return null;
    }

    /**
     * ⭐ ফোনের নিচের বারের চারটা মডিউল, এই মানুষের (মালিক, ৩০ অক্টোবর ২০২৬: "smart kajer kichu daw int standard onuzayi")।
     *
     *   · রেলে যা পিন করা ([[arranged()]]-এর ক্রমে) আগে — বড় পর্দায় পিন বদলালে ফোনের বারও বদলায়;
     *   · তারপর ভূমিকার চারটা ([[phoneFour()]], [[phoneKind()]]) — ⛔ আগে সবার বারে মেনুর প্রথম চারটা (হিসাব, অর্থ,
     *     সরবরাহকারী, ক্রয়), কারও কাজের সাথে মেলে না;
     *   · তারপর রেলের ক্রম (নিজের সাজ, নইলে খোলা পাতার অনুপাত)।
     * প্রতিটায় `count` — মডিউলের সারিগুলোর ব্যাজের যোগ (অপেক্ষার অনুমোদন, খসড়া …), শূন্য হলে null।
     *
     * @param  list<array<string, mixed>>  $menu  [[forUser()]]-এর ফল
     * @return array{four: list<array<string, mixed>>, more: bool}
     */
    public function phoneBar(array $menu, ?User $user): array
    {
        $arranged = $this->arranged($menu, $user);
        $byCode = array_column($arranged, null, 'code');
        $kind = $this->phoneKind($user);

        $codes = array_column(array_filter($arranged, fn (array $m): bool => (bool) ($m['pinned'] ?? false)), 'code');
        if ($kind !== null) {
            $codes = [...$codes, ...array_filter((self::phoneFour()[$kind] ?? []), fn (string $c): bool => isset($byCode[$c]))];
        }
        $codes = array_slice(array_values(array_unique([...$codes, ...array_column($arranged, 'code')])), 0, 4);

        $four = array_map(function (string $code) use ($byCode): array {
            $sum = 0;
            foreach ($byCode[$code]['groups'] ?? [] as $items) {
                foreach ($items as $item) {
                    $sum += (int) ($item['badge'] ?? 0);
                }
            }

            return [...$byCode[$code], 'count' => $sum > 0 ? $sum : null];
        }, $codes);

        return ['four' => $four, 'more' => count($arranged) > 4];
    }

    /**
     * ছয়টা ভাগ সবসময় একই ক্রমে — Dashboard, Master, Transactions,
     * Approval, Reports, Settings।
     *
     * module.php-তে যে ক্রমে লেখা হয়েছে সেটা মানা হয় না ইচ্ছাকৃতভাবে:
     * তাহলে এক মডিউলে Reports উপরে আর অন্যটায় নিচে থাকত, আর "একটা শিখলে
     * সব চেনা" কথাটা মিথ্যা হয়ে যেত।
     *
     * @param  array<string, list<array<string, mixed>>>  $groups
     * @return array<string, list<array<string, mixed>>>
     */
    private function inFixedOrder(array $groups): array
    {
        $ordered = [];

        foreach (ModuleDefinition::MENU_GROUPS as $group) {
            if (isset($groups[$group])) {
                $ordered[$group] = $groups[$group];
            }
        }

        return $ordered;
    }

    /**
     * সারিটা কি এই পর্দার — নাকি এই পর্দার **তালিকার** সারি।
     *
     * ── কী ভাঙা ছিল, ২৯ আগস্ট ২০২৬ ──────────────────────────────────
     * নিয়মটা ছিল কেবল `routeIs($item['route'])`। ফলে তালিকার পাতায় সারি
     * জ্বলত, কিন্তু একটা রেকর্ডে ঢুকলেই নিভে যেত — আর তার সাথে
     * breadcrumb-ও, কারণ পথটা এই `active` পতাকা থেকেই তৈরি হয়
     * ([[shell/crumbbar]])।
     *
     * ব্রাউজারে ধরা পড়ল: `/accounts/vouchers/1`-এ পথ ছিল কেবল
     * "ড্যাশবোর্ড" — মডিউলের নামটাও নেই। অর্থাৎ প্রতিটা রেকর্ড পাতায়
     * ব্যবহারকারী "আমি কোথায়" প্রশ্নের উত্তর হারাতেন, আর "উপরে ফেরা"র
     * লিংকটাও।
     *
     * ── নিয়মটা কেন এত সরু ───────────────────────────────────────────
     * শুধু "একই উপসর্গ" বললে এক পরিবারের দুইটা সারি একসাথে জ্বলত —
     * পণ্যের তালিকা আর লেবেল ছাপা, দুইটাই `inventory.product.*`।
     *
     * তাই দুইটা শর্ত: (১) সারিটা `.index`, অর্থাৎ ওটাই ওই পরিবারের
     * তালিকা, আর (২) এই রুটটা নিজে কোনো মেনু সারি নয় — কারণ তাহলে
     * ওটাই জ্বলা উচিত, তার তালিকা নয়।
     */
    private function onThisScreen(string $route, bool $exact): bool
    {
        if (request()->routeIs($route)) {
            return true;
        }

        /*
         * ⭐ যে পাতার নিজের মেনু-সারি নেই, সে রুটে বলে দিতে পারে কোন সারির নিচে সে বসে — `->defaults('_menu_row', '<সারির রুট>')`
         *   (মালিক, MRG, ২০ ডিসেম্বর ২০২৬: মজুদের তালিকার ⋮ থেকে "মজুদ ধরে রাখা" খুললে বাঁয়ে মজুদের মেনু আর পথ-রেখা থাকবে, বিক্রয়ে
         *   লাফ নয়)। ⓘ কোর কোনো মডিউলের নাম জানে না — রুটটাই বলে; সারিটা দেখার অনুমতি না থাকলে আগের নিয়ম।
         */
        $as = request()->route()?->defaults['_menu_row'] ?? null;
        if (is_string($as) && $as === $route) {
            return true;
        }

        if ($exact || ! str_ends_with($route, '.index')) {
            return false;
        }

        return request()->routeIs(Str::beforeLast($route, '.').'.*');
    }

    /**
     * এই অনুরোধের রুটটা কি হুবহু কোনো মেনু সারির রুট।
     *
     * অনুমতি বা সুইচ দেখা হয় না ইচ্ছাকৃতভাবে: প্রশ্নটা "এই পর্দার নিজের
     * সারি আছে কি না", "এই ব্যবহারকারী সেটা দেখতে পান কি না" নয়। নাহলে
     * যে ব্যবহারকারী তালিকা দেখতে পান না, তাঁর কাছে রেকর্ড পাতাটা
     * তালিকার সারি হিসেবে জ্বলত।
     */
    private function aRowOwnsThisRoute(): bool
    {
        foreach ($this->registry->all() as $module) {
            foreach ($module->menu as $items) {
                foreach ($items as $item) {
                    if (request()->routeIs($item['route'])) {
                        return true;
                    }
                }
            }
        }

        return false;
    }

    /**
     * এই অনুরোধের রুট প্যারামিটারগুলো মেনু সারির সাথে মেলে কি না।
     *
     * @param  array<string, string|int>  $params
     */
    private function paramsMatch(array $params): bool
    {
        foreach ($params as $key => $value) {
            /*
             * ⓘ রুটের নিজের অংশ না হলে ঠিকানার প্রশ্ন (`?kind=VENDOR`) — গ্রাহক আর সরবরাহকারীর ধরন ধরে
             *   সারি (মালিক, ১৬ ডিসেম্বর ২০২৬) প্রশ্নেই আসে; কেবল রুট দেখলে ঐ সারি কখনো জ্বলত না (fc22b)।
             */
            $actual = request()->route($key) ?? request()->query($key);
            // ⭐ null মানে "থাকবে না" — "সব গ্রাহক" সারি জ্বলে কেবল ধরনহীন তালিকায়, ধার-নেওয়া সারি পাতাটা কেড়ে নেয় না
            //   (abos-6a, ২২ ডিসেম্বর ২০২৬: f789d03bf থেকে সাদা /customers-এ গ্রাহকের কোনো সারি জ্বলত না, পাতা কমার্সে খুলত)
            if ($value === null) {
                if ($actual !== null && $actual !== '') {
                    return false;
                }

                continue;
            }
            if (! is_scalar($actual) || (string) $actual !== (string) $value) {
                return false;
            }
        }

        return true;
    }

    /**
     * ⭐ মেনুর সারি ছাড়া রিপোর্টগুলো — মডিউলের `report_lists` (মালিক, ৩০ ডিসেম্বর ২০২৬: "রিপোর্ট সেন্টারে সকল ধরনের রিপোর্টই থাকবে")।
     *
     * ⛔ আগে অর্থের ২৬টা, ডকুমেন্টের ১৪টা আর অনুমোদনের ৫টা রিপোর্ট কেবল নিজের পাতার ভিতরের ট্যাবে ছিল — রিপোর্ট সেন্টারেও না, মেনুতেও না।
     * ⓘ দলের সুইচ (`menu.<মডিউল>.reports`) এখানেও খাটে; চাবি রিপোর্টের নিজের।
     *
     * @return list<array<string, mixed>>
     */
    private function listedReports(?User $user, ModuleDefinition $module, bool $exact): array
    {
        $rows = [];

        foreach ($module->reportLists as $list) {
            if (! Route::has($list['route']) || ! $this->allowed($user, $list['permission'])
                || ! $this->switches->itemIsOn($this->settings, $module, 'reports', ['route' => $list['route']])) {
                continue;
            }

            $onIt = $this->onThisScreen($list['route'], $exact);

            foreach ($list['slugs'] as $slug => $label) {
                $rows[] = [
                    'label' => __($label),
                    'key' => $label,
                    'icon' => 'reports',
                    'report_group' => $list['report_group'] ?? null,
                    'module' => $module->code,
                    'route' => $list['route'],
                    'url' => route($list['route'], ['slug' => $slug]),
                    'planned' => false,
                    'active' => $onIt && $this->paramsMatch(['slug' => $slug]),
                    'badge' => null,
                ];
            }
        }

        return $rows;
    }

    /**
     * সারির ব্যাজের সংখ্যা — যে সেবাটা গোনে সে-ই দেয়।
     *
     * ── ⚠️ গোনা ব্যর্থ হলে মেনু পড়ে যাবে না ─────────────────────────
     * মেনু **প্রতিটা পাতায়** আঁকা হয়। ⛔ কোনো একটা গণনার সেবা ব্যতিক্রম
     * ছুড়লে গোটা অ্যাপটাই অচল হত — একটা সংখ্যার দামে। ⓘ তাই ব্যর্থ
     * হলে ব্যাজ থাকে না, বাকিটা আগের মতোই চলে।
     *
     * ⚠️ এটা "ভুল লুকানো" নয়: সংখ্যাটা সাজসজ্জা, আর তার জন্য দরজা বন্ধ
     * করা অসামঞ্জস্যপূর্ণ। যে সেবাটা ভাঙা তার নিজের পরীক্ষা তাকে ধরবে।
     *
     * @param  array<string, mixed>  $item
     */
    private function badge(array $item): ?int
    {
        $counter = $item['count'] ?? null;

        if ($counter === null) {
            return null;
        }

        /*
         * ⭐ পাঁচ মিনিট ধরে রাখা — মেনু প্রতিটা পাতায় আঁকা হয়, আর গোনাটা গোটা কোম্পানির চলাচল
         * দলবদ্ধ করে (১ অক্টোবর ২০২৬, নিরীক্ষার কাজ)। ⓘ চাবিতে কোম্পানি, মানুষ আর দেখার শাখা —
         * একজনের সংখ্যা আরেকজনের পর্দায় যায় না। ⚠️ সংখ্যাটা সাজসজ্জা; কাজ সারার পর পাঁচ মিনিট
         * পুরনো থাকতে পারে, পর্দা নিজে সবসময় তাজা গোনে।
         */
        $key = sprintf('menu-badge:%s:%s:%s:%s', $counter, CompanyContext::id() ?? '-', Actor::userId() ?? '-', CompanyContext::branchId() ?? '-');

        try {
            $count = (int) Cache::remember($key, 300, fn () => (int) app($counter)->pendingCount());
        } catch (\Throwable) {
            return null;
        }

        /* ⓘ শূন্য মানে বলার কিছু নেই — ব্যাজও নেই। */
        return $count > 0 ? $count : null;
    }

    /** @param  array{0: class-string, 1: string, 2?: list<mixed>}  $when */
    private function shownWhen(array $when): bool
    {
        $call = [$when[0], $when[1]];

        return is_callable($call) && (bool) call_user_func_array($call, $when[2] ?? []);
    }

    private function allowed(?User $user, ?string $permission): bool
    {
        if ($permission === null) {
            return true;
        }

        if ($user === null) {
            return false;
        }

        return $user->can($permission);
    }

    /**
     * ⭐ চাবি ছাড়াও পাতা যাঁকে খোলে — সারির `policy` = [ক্ষমতা, মডেলের ক্লাস], পাতার নিজের `authorize()`-এর হুবহু প্রশ্ন
     * (a6, ২১ অক্টোবর ২০২৬; fe: "মেনুর প্রশ্ন আর পাতার প্রশ্ন এক")। ⓘ যেমন দল থাকা ব্যবস্থাপক অধিকাল আর ছুটির তালিকা খোলেন হাজিরা/ছুটির
     * চাবি ছাড়া — সারিটা তখন চাবিতে নয়, নীতিতে দেখা যায়; পাতা ৪০৩ দিলে সারিও নেই। ⓘ কোর কোনো মডিউলের নাম জানে না — ক্লাসটা
     * মডিউলের ঘোষণা থেকে আসে।
     *
     * @param  array{0: string, 1: class-string}|null  $policy
     */
    private function pageLets(?User $user, ?array $policy): bool
    {
        if ($user === null || $policy === null || count($policy) !== 2) {
            return false;
        }

        return $user->can((string) $policy[0], (string) $policy[1]);
    }

    /**
     * মডিউল বন্ধ থাকলে মেনুতে নেই — সেকশন ১৯.৫।
     *
     * সেটিংটা ঐচ্ছিক: যে মডিউল সুইচ ঘোষণা করেনি সেটা সবসময় চালু ধরা হয়।
     */
    /**
     * মডিউলটা এই ব্যবহারকারীর পর্দায় আসবে কি না।
     *
     * ── ⓘ দুইটা সুইচ, দুইটা আলাদা প্রশ্ন (২৮ নভেম্বর ২০২৬) ────────────
     * **কোম্পানির** সুইচ বলে *"এই ব্যবসা রেস্তোরাঁ মডিউলটা নেয়ইনি"*।
     * **শাখার** সুইচ বলে *"এই ডিপোতে লাগে না, ঐ ডিপোতে লাগে"*।
     *
     * ⛔ ক্রমটা উল্টানো যায় না: শাখা এমন কিছু **চালু করতে পারে না** যা
     * কোম্পানি বন্ধ রেখেছে। ⓘ পারলে একটা শাখা এমন মডিউল খুলে ফেলত যা
     * প্রতিষ্ঠান কোনোদিন কেনেনি।
     *
     * ⚠️ শাখার সারি **না থাকা** মানে চালু — [[BranchModule]]-এ কারণ লেখা।
     *
     * @param  list<string>  $switchedOff  এই শাখায় ইচ্ছা করে বন্ধ করা মডিউলগুলো
     */
    private function moduleEnabled(ModuleDefinition $module, array $switchedOff): bool
    {
        // ⓘ নিয়মটা এখন এক জায়গায় — হোমের ঘরগুলোও একই উত্তর নেয় (ec, Core লাইন-নিরীক্ষা, ১৫ অক্টোবর ২০২৬)
        return $this->switches->moduleIsOn($this->settings, $module, $switchedOff);
    }

    /**
     * ⓘ টাইলের কোনো দলে রিপোর্ট সেন্টারের সারি আছে কি না — এক করা টাইলে "রিপোর্ট" একবারই ([[settleGuestsIntoTheirHosts()]])
     *
     * @param  array<string, list<array<string, mixed>>>  $groups
     */
    private function hasReportCenterRow(array $groups): bool
    {
        foreach ($groups as $rows) {
            foreach ($rows as $row) {
                if (($row['route'] ?? null) === 'reports.center') {
                    return true;
                }
            }
        }

        return false;
    }
}
