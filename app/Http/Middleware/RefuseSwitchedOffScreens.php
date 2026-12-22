<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Core\Licence\LicensedModules;
use App\Core\Module\ModuleRegistry;
use App\Core\Services\MenuSwitches;
use App\Core\Services\SettingsService;
use App\Core\Support\CompanyContext;
use App\Core\Support\Tenancy;
use App\Models\BranchModule;
use App\Models\Company;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Response;

/**
 * Control Panel-এ বন্ধ করা পর্দা সত্যিই বন্ধ — মেনু থেকে সরানো নয়।
 *
 * ── কী ভেঙেছিল ──────────────────────────────────────────────────────
 * সুইচটা দেখা হত কেবল `MenuBuilder`-এ। ফলে বন্ধ করলে সারিটা মেনু থেকে
 * সরত ঠিকই, কিন্তু রুটটা খোলাই থাকত — লিংক জানা থাকলে (বুকমার্ক, আগের
 * ট্যাব, কারও পাঠানো ঠিকানা) যে কেউ ঢুকে কাজ করে ফেলতে পারতেন।
 *
 * অর্থাৎ সুইচটা ছিল আড়াল, বাধা নয়। HP-র পরীক্ষক ১৩ আগস্ট ধরেন: Direct
 * Purchase Invoice বন্ধ করার পরেও সরাসরি ঠিকানা দিয়ে পর্দাটা খুলছিল।
 *
 * ── কেন মানচিত্রটা মডিউলের ঘোষণা থেকেই তৈরি ─────────────────────────
 * প্রতিটা রুট ফাইলে আলাদা করে মিডলওয়্যার বসানো যেত। কিন্তু তাহলে
 * উনিশতম পর্দাটা লেখার দিনে কেউ ভুলত, আর ভুলটা কোনো ভুল দেখাত না —
 * পর্দাটা শুধু চুপচাপ খোলা থেকে যেত।
 *
 * `module.php`-এর মেনু সারিতে `route` আর `setting` দুইটাই আগে থেকেই
 * লেখা। তাই কোর ওই ঘোষণা পড়েই মানচিত্রটা বানায়, আর কোনো মডিউলকে
 * দ্বিতীয়বার কিছু বলতে হয় না। কোর তখনো কোনো মডিউলের নাম জানে না
 * (সেকশন ১৯.৭) — সে কেবল যা ঘোষিত তা মানে।
 *
 * ── কেন উপসর্গ ধরে, শুধু ঐ রুটটা নয় ─────────────────────────────────
 * মেনুতে থাকে `purchase.direct.create`, কিন্তু ওই পর্দার সাথে আসে
 * `purchase.direct.store`, `...preview` — এগুলো মেনুতে নেই। শুধু
 * মেনুর রুটটা আটকালে পর্দাটা খুলত না, অথচ ফর্মটা POST করলে কাজ হয়ে
 * যেত। তাই `purchase.direct.` উপসর্গের সবগুলোই আটকায়।
 *
 * প্যারামিটারসহ সারি (`inventory.report.show` + `slug=expiring`) এর
 * ব্যতিক্রম: ওখানে উপসর্গ ধরলে একই রুটের বাকি রিপোর্টগুলোও বন্ধ হয়ে
 * যেত। ওগুলো হুবহু রুট ও প্যারামিটার মিলিয়ে দেখা হয়।
 */
final class RefuseSwitchedOffScreens
{
    /** ⓘ রুট-গোষ্ঠীর চাবি: লগইন ছাড়া পাতা, কোম্পানি ঠিকানা থেকে — সুইচ দেখে নিয়ন্ত্রক ([[handle()]]) */
    public const PICKS_ITS_COMPANY = 'picks_its_company';

    /**
     * কোরের নিজের রুট, কোনো মডিউলের নয়।
     *
     * বারোটা মডিউলের ড্যাশবোর্ড একই কন্ট্রোলার আঁকে, আর কোন মডিউলের
     * তা বলে ঠিকানার `{module}` অংশ। নামটা এখানে লেখা §১৯.৭ ভাঙে না —
     * এটা কোরের নিজের রুটের নাম, কোনো মডিউলের নাম নয়।
     */
    private const CORE_MODULE_DASHBOARD = 'module.dashboard';

    /** @var array<string, string>|null উপসর্গ => সুইচের কী — কেবল যে উপসর্গ একটাই সারি দাবি করে */
    private ?array $prefixes = null;

    /** @var list<array{route: string, params: array<string, mixed>, setting: string, group: string}>|null */
    private ?array $exact = null;

    /** @var array<string, list<array{setting: string, group: string}>> হুবহু রুটের নাম => যে সারিগুলো ঐ নামেই (প্যারামিটার ছাড়া) */
    private array $plain = [];

    /** @var array<string, string> উপসর্গ => গ্রুপের সুইচের কী — কেবল যে উপসর্গ একটাই গ্রুপ দাবি করে */
    private array $groupOf = [];

    /** @var array<string, string> উপসর্গ => সারির পাশের শর্তের কী (`needs_setting`) — কেবল যে উপসর্গের সব দাবিদার একই শর্ত বলে */
    private array $needsOf = [];

    public function __construct(
        private readonly ModuleRegistry $registry,
        private readonly SettingsService $settings,
        private readonly MenuSwitches $switches,
    ) {}

    public function handle(Request $request, Closure $next): Response
    {
        $route = $request->route();
        $name = $route?->getName();

        if ($name === null) {
            return $next($request);
        }

        /*
         * ⭐ লগইন ছাড়া খোলা পাতা, যে নিজের কোম্পানি ঠিকানা থেকে বের করে (সার্ভিসের অনলাইন অনুরোধ আর অবস্থা পাতা; ১৮ ডিসেম্বর ২০২৬)।
         *
         * ⛔ অতিথির কোনো কোম্পানি-প্রসঙ্গ নেই ([[ResolveCompanyContext]] মুছে দেয়), তাই এখানে কোম্পানির সুইচ পড়লে পড়া হত
         *   পণ্য-স্তরের ডিফল্ট (বন্ধ) — পাতাগুলো সব দোকানেই চিরকাল ৪০৪ দিত (ম্যাক রান tg18c)। ⓘ এমন রুট নিজের গোষ্ঠীতে
         *   `picks_its_company` বলে; কোম্পানি চেনার পরে সুইচ (মডিউল আর পাতার নিজের) নিয়ন্ত্রক নিজেই দেখে, ৪০৪ দিয়ে।
         *   ⛔ লাইসেন্সের দেয়াল তবুও এখানেই — সেটা কোম্পানির নয়, পুরো স্থাপনার।
         */
        if (CompanyContext::id() === null && $route->getAction(self::PICKS_ITS_COMPANY) === true) {
            return $this->openGuestDoor($request, $next);
        }

        /*
         * ⭐ শাখার সুইচ — ২২ সেপ্টেম্বর ২০২৬।
         *
         * ⛔ শাখা-প্রতি মডিউল বসানোর দিন ([[BranchModule]]) কেবল মেনুটাই
         * শেখানো হয়েছিল। ⚠️ অর্থাৎ ঠিক **এই ফাইলটা যে ভুলের জন্য লেখা
         * হয়েছিল** সেটাই আবার ফিরে এসেছিল, নতুন স্তরে: সারিটা মেনু থেকে
         * সরত, কিন্তু ঠিকানা জানা থাকলে পর্দাটা দিব্যি খুলত।
         *
         * ⓘ উপরের মন্তব্যেই কথাটা লেখা — *"সুইচটা ছিল আড়াল, বাধা নয়"*।
         * ⭐ তাই একই দরজায় দুইটা স্তরই দেখা হয়, একই উত্তর নিয়ে (৪০৪)।
         */
        /*
         * ৪০৪, ৪০৩ নয় — বন্ধ পর্দা এই কোম্পানির জন্য সত্যিই নেই।
         *
         * `MasterListController::spec()` আগে থেকেই ঠিক এই কাজটা এই
         * কোডেই করত, কেবল নিজের পর্দাগুলোর জন্য। দুই জায়গায় দুই কোড
         * দিলে একই ঘটনার দুই রকম উত্তর যেত, আর কোনটা সত্যি তা বলার
         * উপায় থাকত না।
         */
        // ⓘ এক শাখার কোম্পানি — নিজের কথায়: কেন নেই, আর কোথায় বাড়ানো যায়
        if (Tenancy::hides($name, $route->parameters())) {
            abort(404, __('core.single_branch.closed'));
        }

        if ($this->refuses($name, $route->parameters())) {
            abort(404, __('core.message.screen_switched_off'));
        }

        return $next($request);
    }

    /**
     * ⭐ অতিথির দরজা (`picks_its_company`) — ওয়েব ([[handle()]]) আর api ([[GuardsGuestApiRoutes]]) দুই পথের একটাই পাহারা
     *   (১৯ ডিসেম্বর ২০২৬, CO-র রিভিউ: api-র অতিথি পথে আগে কোনো পাহারাই বসত না — স্থগিত বা বন্ধ কোম্পানির দোকানের JSON,
     *   CRM-এর ফর্ম আর চ্যাট খোলা থাকত)। ⛔ লাইসেন্সের দেয়ালও এখানে — সেটা কোম্পানির নয়, পুরো স্থাপনার।
     */
    public function openGuestDoor(Request $request, Closure $next): Response
    {
        $route = $request->route();
        $name = $route?->getName();
        $module = $name === null ? null : $this->moduleFor($name, $route->parameters());
        abort_if($module !== null && ! app(LicensedModules::class)->covers($module), 404, __('core.message.screen_switched_off'));

        /*
         * ⭐ প্ল্যাটফর্মে স্থগিত বা বন্ধ কোম্পানির অতিথি পাতা নেই (৪০৪) — অবস্থা, অনুরোধ, দামের তালিকা, CRM-এর ফর্ম/ল্যান্ডিং/
         *   ইভেন্ট/জরিপ, দোকান: সব পাতা। ⓘ কোম্পানি চেনা হয় কন্ট্রোলারে, তাই পাহারা বসে [[CompanyContext::set()]]-এ, এই
         *   অনুরোধের জন্যই; শেষে তোলা হয় (পরের অনুরোধে বা কিউতে লেগে থাকে না)।
         */
        CompanyContext::gateGuestCompany(static function (int $companyId): void {
            abort_unless(self::companyIsOpen($companyId), 404);
        });

        try {
            return $next($request);
        } finally {
            CompanyContext::gateGuestCompany(null);
        }
    }

    /**
     * ⓘ কোম্পানি বাইরের মানুষের জন্য খোলা কি না — মোছা নয়, `is_active`, আর প্ল্যাটফর্মের অবস্থা স্থগিত/বন্ধ নয়
     *   ([[\App\Core\Platform\PlatformDesk::move()]] দুটোই একসাথে বসায়; যেকোনো একটা বন্ধ বললেই বন্ধ)।
     */
    public static function companyIsOpen(int $companyId): bool
    {
        $company = Company::query()->whereKey($companyId)->first(['id', 'is_active', 'platform_status']);

        return $company !== null && (bool) $company->is_active
            && ! in_array((string) $company->platform_status, ['suspended', 'closed'], true);
    }

    /**
     * এই দরজাটা এখানে বন্ধ কি না — শাখার সুইচ বা কোম্পানির সুইচ।
     *
     * ⭐ প্রকাশ্য, কারণ দরজায় লিংক দেখায় এমন জায়গাগুলোও (হোমের "গোটা ব্যবসা" সারি) **এই একই প্রশ্ন**
     * করে — ২ অক্টোবর ২০২৬। ⛔ আগে সারিটা বন্ধ মডিউলের ঘরও দেখাত, আর চাপলে ৪০৪; দুই জায়গায় দুই
     * নিয়ম থাকলে একদিন আবার আলাদা হত, তাই উত্তরটা কেবল এখানে।
     *
     * @param  array<string, mixed>  $params
     */
    public function refuses(string $name, array $params = []): bool
    {
        // ⭐ এক কোম্পানি + এক শাখা — শাখার পর্দা নেই ([[\App\Core\Support\Tenancy::hides()]]; মালিক, ২০ ডিসেম্বর ২০২৬)
        if (Tenancy::hides($name, $params)) {
            return true;
        }

        $module = $this->moduleFor($name, $params);

        // ⭐ ধার দেওয়া দরজা চালু মডিউলের মেনুতে থাকলে খোলা — মডিউল একে অপরের উপর নির্ভর নয় (মালিক, ২২ ডিসেম্বর ২০২৬, সিদ্ধান্ত ৩)
        if ($module !== null && $this->switchedOffInThisBranch($module) && ! $this->lentByAModuleThatIsOn($module, $name, true)) {
            return true;
        }

        // ⭐ লাইসেন্সে নেই এমন মডিউলের পর্দা — মেনুর একই উত্তর ([[LicensedModules]], ৫ ডিসেম্বর ২০২৬)
        if ($module !== null && ! app(LicensedModules::class)->covers($module) && ! $this->lentByAModuleThatIsOn($module, $name)) {
            return true;
        }

        $setting = $this->switchFor($name, $params);

        return $setting !== null && ! $this->settings->get($setting, true);
    }

    /**
     * ⭐ ধার দেওয়া দরজা — শুধু কমার্স বা শুধু CRM সংস্করণ (মালিক, ১৬ ডিসেম্বর ২০২৬)।
     *
     * ⓘ কমার্স কিনলে পণ্য, মজুদ, অর্ডার আর গ্রাহকের পর্দা কমার্সের মেনুতে অতিথি সারি হয়ে আসে (`'from' => …`),
     * অথচ সেই মডিউলগুলো লাইসেন্সে থাকে না। ⛔ আগে মেনু সারিটা দেখাত ([[MenuSwitches::itemIsOn()]] অতিথি-মডিউলের
     * লাইসেন্স দেখে না), আর দরজা ৪০৪ দিত। একই প্রশ্নের দুই উত্তর।
     *
     * ⭐ এখন দরজা খোলে শুধু সেই রুটে, যেটা চালু আর লাইসেন্স-পাওয়া কোনো মডিউলের মেনুতে অতিথি সারি হিসেবে আছে।
     * সেই মডিউলের বাকি পর্দা বন্ধই থাকে। অনুমতি আগের মতোই রুটের নিজের চাবিতে, এখানে কিছু ঢিলা হয় না।
     * ⓘ ধার-নেওয়া মডিউলটা নিজে কোম্পানির সুইচে বা এই শাখায় বন্ধ থাকলে ধারও বন্ধ।
     *
     * ⭐ $byASwitch — ঘর-মালিক কোম্পানির বা শাখার সুইচে বন্ধ (লাইসেন্সে নয়): তখন কেবল যে ধার-সারি `opens` ঘোষণা করেছে
     *   সে-ই দরজা খোলা রাখে, মেনুর একই নিয়মে ([[MenuSwitches]]: `'from'` + `'opens'`, d66a4a7fa)। ⛔ আগে `opens` ছাড়া
     *   ধার-সারির রুটও খুলত — Retail-এর "সরাসরি ক্রয়" (purchase.bill.index, শুধু Managio-তে দেখায়) ক্রয় বন্ধেও ক্রয়ের
     *   বিলের তালিকা খুলে রাখত, অথচ মেনু সারিটা লুকাত (nL1: ARowBorrowedFromAnotherModuleObeysItsOwnerTest)।
     */
    private function lentByAModuleThatIsOn(string $host, string $route, bool $byASwitch = false): bool
    {
        $licence = app(LicensedModules::class);
        $switchedOff = BranchModule::switchedOffIn(CompanyContext::branchId());

        foreach ($this->registry->all() as $borrower) {
            if ($borrower->code === $host || ! $licence->covers($borrower->code, $borrower->essential)
                || ! $this->switches->moduleIsOn($this->settings, $borrower, $switchedOff)) {
                continue;
            }

            foreach ($borrower->menu as $rows) {
                foreach ($rows as $row) {
                    if (($row['from'] ?? null) !== $host || ($byASwitch && ! isset($row['opens']))) {
                        continue;
                    }

                    // ⓘ সারির নিজের রুট, নয়তো সারি যে ভেতরের পাতাগুলো খোলে বলে ঘোষণা করেছে (`opens`, ModuleDefinition যাচাই করে)
                    if (($row['route'] ?? null) === $route || Str::is((array) ($row['opens'] ?? []), $route)) {
                        return true;
                    }
                }
            }
        }

        return false;
    }

    /**
     * ⭐ অন্য মডিউলের মেনুতে বসানো পর্দা — যেমন হিসাবের "দিন বন্ধ" (`executive.dayclose`, BoundariesTest-এর কারণে ঠিকানা
     *   Executive-এর ঘরে)। ⛔ MRG-তে Executive বন্ধ, হিসাব চালু: মেনু সারিটা দেখাত, চাপলে ৪০৪ (মালিক, ১৯ ডিসেম্বর ২০২৬)।
     *   একই প্রশ্নের দুই উত্তর — তাই চালু কোনো মডিউলের মেনুর নিজের সারি (অতিথি `'from'` নয়) এই রুট বা তার নিচের
     *   ঠিকানা (`…dayclose.close`) দেখালে মডিউলের সুইচ দরজা বন্ধ করে না। ⓘ সারির নিজের গ্রুপ/সুইচ আর রুটের অনুমতি
     *   আগের মতোই — কেবল ঘর-মালিকের মডিউল-সুইচটা এখানে প্রশ্ন নয়।
     */
    private function hostedByAModuleThatIsOn(string $owner, string $route): bool
    {
        $switchedOff = BranchModule::switchedOffIn(CompanyContext::branchId());

        foreach ($this->registry->all() as $host) {
            if ($host->code === $owner || ! $this->switches->moduleIsOn($this->settings, $host, $switchedOff)) {
                continue;
            }

            foreach ($host->menu as $rows) {
                foreach ($rows as $row) {
                    $own = (string) ($row['route'] ?? '');
                    if ($own !== '' && ! isset($row['from']) && ($route === $own || str_starts_with($route, $own.'.'))) {
                        return true;
                    }
                }
            }
        }

        return false;
    }

    /**
     * ⓘ রুটের নামটা যে মডিউলের, সেই উপসর্গসহ নাম।
     *
     * ── কোরের শেয়ার করা রুট কোন মডিউলের, তা ঠিকানা বলে ────────────
     * `module.dashboard` বারোটা মডিউলের ড্যাশবোর্ড একই কন্ট্রোলারে
     * আঁকে, তাই নামটা কোনো মডিউলের উপসর্গ বহন করে না। ⚠️ উপসর্গ ধরে
     * খোঁজা তখন কোনোদিন মিলত না, আর **বন্ধ মডিউলের ড্যাশবোর্ডও ঠিকানা
     * দিলে খুলে যেত** (৩ সেপ্টেম্বর ২০২৬)।
     *
     * ⓘ মডিউলের নামটা ঠিকানার `{module}` অংশ থেকেই আসে, তাই কোরে কোনো
     * মডিউলের নাম লেখা থাকে না (§১৯.৭)।
     *
     * @param  array<string, mixed>  $params
     */
    private function scopedName(string $name, array $params): string
    {
        return $name === self::CORE_MODULE_DASHBOARD && is_string($params['module'] ?? null)
            ? $params['module'].'.dashboard'
            : $name;
    }

    /**
     * এই রুটটা কোন মডিউলের — না বলা গেলে null।
     *
     * ⓘ [[switchFor()]]-র প্রথম লুপটাই, কেবল সুইচের কী-র বদলে মডিউলের
     * কোড ফেরায়। ⚠️ ঐ লুপটা কোম্পানির সুইচ **বন্ধ** থাকলেই কেবল উত্তর
     * দেয়, আর শাখার প্রশ্নটা তার আগেই করতে হয়।
     *
     * @param  array<string, mixed>  $params
     */
    private function moduleFor(string $name, array $params): ?string
    {
        $scoped = $this->scopedName($name, $params);

        foreach ($this->registry->all() as $module) {
            if (str_starts_with($scoped, $module->code.'.')) {
                /*
                 * ⭐ অপরিহার্য মডিউল শাখার সুইচেও বন্ধ হয় না —
                 * ২৪ সেপ্টেম্বর ২০২৬।
                 *
                 * ⓘ শাখা-প্রতি মডিউল বসানোর টেবিলে
                 * ([[BranchModule]]) যেকোনো মডিউলের কোড বসতে পারে।
                 * ⚠️ প্রশাসনের মডিউলটা ওখানে বসলে ঐ শাখার কেউ আর
                 * কন্ট্রোল প্যানেলে ঢুকতেই পারতেন না — অর্থাৎ যে
                 * তালাটা কোম্পানির সুইচে বসানো হলো, সে এখান দিয়ে
                 * পাশ কাটিয়ে যেত।
                 */
                return $module->essential ? null : $module->code;
            }
        }

        return null;
    }

    /**
     * ⛔ এই শাখায় মডিউলটা ইচ্ছা করে বন্ধ করা আছে কি।
     *
     * ── ⚠️ কেন উত্তরটা মনে রাখা হয় না ───────────────────────────────
     * মিডলওয়্যার প্রতি অনুরোধে নতুন করে তৈরি হয় বলে মনে রাখা নিরাপদ
     * *মনে হয়*। ⓘ কিন্তু ২২ সেপ্টেম্বরেই [[MenuBuilder]]-এ ঠিক ঐ
     * অনুমানটা ভুল প্রমাণ হয়েছে (Laravel-এর `Route` কন্ট্রোলার মনে
     * রাখে), আর তার দাম ছিল একটা **নীরব ভুল মেনু**।
     *
     * ⭐ একটা ছোট, ইনডেক্স করা টেবিলে একটা কোয়েরির চেয়ে বাসি উত্তরের
     * ঝুঁকিটা বড়। ⓘ শাখা বাছা না থাকলে কোয়েরিই হয় না
     * ([[BranchModule::switchedOffIn()]])।
     */
    private function switchedOffInThisBranch(string $module): bool
    {
        return in_array(
            $module,
            BranchModule::switchedOffIn(CompanyContext::branchId()),
            true
        );
    }

    /**
     * এই রুটটা কোন সুইচের পেছনে — না থাকলে null।
     *
     * @param  array<string, mixed>  $params
     */
    private function switchFor(string $name, array $params): ?string
    {
        $this->build();

        /*
         * ⓘ কারণটা [[scopedName()]]-এ একবারই লেখা — দুই কপি রাখলে একদিন
         * একটা বদলাত আর অন্যটা পুরনো কথাটাই বলে যেত।
         *
         * ⚠️ নামটা কেবল **এই দুইটা লুপের জন্য** বদলানো হয়; নিচের `exact`
         * তালিকা ঘোষিত নামেই খোঁজে, কারণ সেখানে প্যারামিটারও মেলানো হয়।
         */
        $scoped = $this->scopedName($name, $params);

        // মডিউলের নিজের সুইচ আগে: পুরো মডিউল বন্ধ থাকলে ভেতরের সারির
        // সুইচ কী বলছে তা অবান্তর (সেকশন ১৯.৫)।
        foreach ($this->registry->all() as $module) {
            /*
             * ⭐ অপরিহার্য মডিউলের সুইচটা পড়াই হয় না — ২৪ সেপ্টেম্বর ২০২৬।
             *
             * ⚠️ কন্ট্রোল প্যানেল এখন ঐ চাবিটা আর লিখতেই দেয় না, কিন্তু
             * সেটা **আজকের পর্দার** পাহারা। ⛔ যে ডাটাবেসে চাবিটা আগে
             * থেকেই `false` বসে আছে (বা কেউ সরাসরি বসিয়ে দিয়েছেন),
             * সেখানে দরজাটা বন্ধই থাকত — আর ওটাই ঠিক সেই অবস্থা যেখানে
             * খোলার কোনো পথ নেই।
             *
             * ⓘ তাই তালাটা **দুই জায়গায়**: লেখার দরজায়, আর পড়ার দরজায়।
             */
            if ($module->essential) {
                continue;
            }

            if (str_starts_with($scoped, $module->code.'.')
                && ! $this->settings->get($module->code.'.enabled', true)
                && ! $this->hostedByAModuleThatIsOn($module->code, $scoped)
                // ⭐ ধার দেওয়া দরজা (`'from'` + `opens`) চালু মডিউলের মেনুতে — মডিউল একে অপরের উপর নির্ভর নয় (মালিক, ২২ ডিসেম্বর ২০২৬, সিদ্ধান্ত ৩)
                && ! $this->lentByAModuleThatIsOn($module->code, $name, true)) {
                return $module->code.'.enabled';
            }
        }

        /*
         * ⭐ তারপর হুবহু রুটটা — মেনুর সারি নিজে, তার নিজের গ্রুপ আর নিজের সুইচ নিয়ে।
         *
         * ── ⛔ কী ভেঙেছিল (ec, Core লাইন-নিরীক্ষা, ১৫ অক্টোবর ২০২৬) ──
         * গ্রুপ আর সারি দুইটাই কেবল **উপসর্গ** ধরে দেখা হত, আর একই উপসর্গ
         * দুইটা গ্রুপ বা দুইটা সারি দাবি করলে **শেষজন জিতত**।
         * `accounts.settings`-এর উপসর্গ `accounts.` — অর্থাৎ গোটা মডিউল:
         * হিসাবের "সেটিংস" গ্রুপ বন্ধ করলে ভাউচার, লেজার, সব রিপোর্ট ৪০৪।
         * উল্টো দিকে `inventory.stock.` "রিপোর্ট" গ্রুপের নামে বসত, তাই
         * "লেনদেন" বন্ধ করলেও মজুদ সমন্বয় ঠিকানা দিয়ে খুলত; আর "জিম্মা"
         * সারি বন্ধ করলে দরজা দেখত `accounts.settings`-এর সুইচ।
         *
         * ⓘ এখন মেনুর রুটটা আগে হুবহু মেলানো হয়। একই রুট একাধিক সারিতে
         * থাকলে কোনো একটা চালু থাকলেই দরজা খোলা — মেনু তখন ওটা দেখায়,
         * আর দেখানো সারির ক্লিকে ৪০৪ হওয়া চলবে না। প্যারামিটারওয়ালা সারি
         * মিললে কেবল সেগুলোই, কারণ ওরা বেশি নির্দিষ্ট।
         */
        $matched = array_values(array_filter(
            $this->exact,
            fn (array $entry): bool => $entry['route'] === $name && $this->matches($entry['params'], $params),
        ));

        if ($matched === []) {
            $matched = $this->plain[$name] ?? [];
        }

        if ($matched !== []) {
            return $this->offKeyUnlessOneIsOn($matched);
        }

        /*
         * মেনুতে নেই এমন রুট (`...store`, `...preview`) — তার উপসর্গ ধরে।
         *
         * ── গ্রুপ আগে, সারির নিজের সুইচের **আগে** ──────────────────
         * স্তরগুলোর ক্রম মেনু আঁকার সময় যা ([[MenuSwitches::itemIsOn()]]),
         * এখানেও ঠিক তা-ই হতে হবে। উল্টো হলে গ্রুপ বন্ধ অথচ সারির নিজের
         * সুইচ চালু — এমন হলে পর্দাটা মেনু থেকে উধাও, কিন্তু ঠিকানা
         * দিলে দিব্যি খুলত। ওটাই "আড়াল, বাধা নয়" ভুলটা।
         *
         * সবচেয়ে লম্বা মিল জেতে: একটা মডিউলে `sales.order.` আর
         * `sales.order.line.` দুইটাই থাকলে ছোটটা আগে মিলে গিয়ে ভুল সুইচ
         * ফেরত দিত। ⓘ মানচিত্রে কেবল সেই উপসর্গ আছে যা একজনই দাবি করে
         * ([[build()]]), তাই "শেষজন জেতে" আর হয় না।
         */
        $groupKey = $this->longest($this->groupOf, $scoped);

        if ($groupKey !== null && ! $this->settings->get($groupKey, true)) {
            return $groupKey;
        }

        // ⭐ সারির পাশের শর্ত (`needs_setting`) — মেনুর বাইরের রুটও (`…store`) সেই সারির সাথে বন্ধ
        $needs = $this->longest($this->needsOf, $scoped);
        if ($needs !== null && ! $this->settings->get($needs, true)) {
            return $needs;
        }

        return $this->longest($this->prefixes, $scoped);
    }

    /**
     * সারিগুলোর একটাও পুরো চালু থাকলে null; নাহলে প্রথমটার বন্ধ সুইচের কী।
     *
     * "পুরো চালু" = তার গ্রুপ চালু **এবং** সারির নিজের সুইচ চালু —
     * [[MenuSwitches::itemIsOn()]]-এর ক্রমেই (ec, Core লাইন-নিরীক্ষা, ১৫ অক্টোবর ২০২৬)।
     *
     * @param  list<array{setting: string, group: string, needs?: string|null}>  $entries
     */
    private function offKeyUnlessOneIsOn(array $entries): ?string
    {
        $first = null;

        foreach ($entries as $entry) {
            $off = match (true) {
                ! $this->settings->get($entry['group'], true) => $entry['group'],
                ! $this->settings->get($entry['setting'], true) => $entry['setting'],
                // ⭐ সারির পাশের শর্ত ([[MenuSwitches::itemIsOn()]]-এর একই ক্রম)
                ($entry['needs'] ?? null) !== null && ! $this->settings->get((string) $entry['needs'], true) => (string) $entry['needs'],
                default => null,
            };

            if ($off === null) {
                return null;
            }

            $first ??= $off;
        }

        return $first;
    }

    /**
     * নামটা যে উপসর্গগুলোয় শুরু, তাদের সবচেয়ে লম্বাটার কী — না মিললে null।
     *
     * @param  array<string, string>  $map
     */
    private function longest(array $map, string $name): ?string
    {
        $best = null;

        foreach ($map as $prefix => $key) {
            if (str_starts_with($name, $prefix)
                && ($best === null || strlen($prefix) > strlen($best[0]))) {
                $best = [$prefix, $key];
            }
        }

        return $best[1] ?? null;
    }

    /**
     * মেনুর প্যারামিটারগুলো অনুরোধেরটার সাথে মেলে কি না।
     *
     * অনুরোধে বাড়তি প্যারামিটার থাকতে পারে; ঘোষিতগুলো মিললেই যথেষ্ট।
     *
     * @param  array<string, mixed>  $declared
     * @param  array<string, mixed>  $actual
     */
    private function matches(array $declared, array $actual): bool
    {
        foreach ($declared as $key => $value) {
            if (! array_key_exists($key, $actual) || (string) $actual[$key] !== (string) $value) {
                return false;
            }
        }

        return true;
    }

    private function build(): void
    {
        if ($this->prefixes !== null) {
            return;
        }

        $this->exact = [];
        $this->plain = [];

        /** @var array<string, array<string, true>> উপসর্গ => যে গ্রুপগুলো দাবি করে */
        $groupClaims = [];

        /** @var array<string, array<string, true>> উপসর্গ => যে সারির সুইচগুলো দাবি করে */
        $itemClaims = [];
        $needClaims = [];

        /*
         * ⓘ মালিকের নিজের সারি — অন্য মডিউলের অতিথি সারি (`'from'`) একই পর্দা দেখালে সুইচ মালিকেরটাই (fc20, abos-64)।
         *    মাস্টার ডেটার "গ্রাহক" লিংক (99c25ee9a) চালু থাকায় গ্রাহক মডিউলের "মাস্টার" দল বন্ধ করলেও তালিকা খুলে যাচ্ছিল
         *    ([[OneMenuGroupClosedTheWholeModuleTest]])। ⚠️ মালিক মডিউলটা নিজে সারিটা না রাখলে অতিথির সুইচই চলে, আগের মতো —
         *    আর লাইসেন্সের ধার আলাদা পথে ([[lentByAModuleThatIsOn()]])।
         */
        $owned = [];

        foreach ($this->registry->all() as $module) {
            foreach ($module->menu as $items) {
                foreach ($items as $item) {
                    if (! isset($item['from'])) {
                        $owned[$module->code][(string) $item['route']] = true;
                    }
                }
            }
        }

        foreach ($this->registry->all() as $module) {
            foreach ($module->menu as $group => $items) {
                foreach ($items as $item) {
                    // ⓘ route সবসময় আছে — ModuleDefinition লোডের সময়ই না থাকলে থামে ("every menu item needs 'route'")
                    if (isset($item['from']) && isset($owned[(string) $item['from']][(string) $item['route']])) {
                        continue;
                    }

                    /*
                     * ── কেন প্রতিটা সারির কী এখন নিয়ম ধরে, ৩০ আগস্ট ২০২৬ ──
                     * আগে কেবল যারা `setting` ঘোষণা করেছিল তারাই এই
                     * মানচিত্রে আসত — একশোর বেশি সারির মধ্যে কয়েকটা।
                     * বাকিগুলোর সুইচই ছিল না, তাই বন্ধ করার প্রশ্নও ছিল না।
                     *
                     * এখন কী-টা [[MenuSwitches]] বানায়, তাই কন্ট্রোল
                     * প্যানেলে বন্ধ করা যেকোনো সারির ঠিকানাও ৪০৪ দেয় —
                     * নাহলে সুইচটা আড়াল হত, বাধা নয়, ঠিক যে ভুলটা
                     * ১৩ আগস্ট ধরা পড়েছিল।
                     */
                    $setting = $this->switches->forItem($item);
                    $groupKey = $this->switches->forGroup($module->code, (string) $group);
                    $params = $item['route_params'] ?? [];

                    /*
                     * গ্রুপের মানচিত্রটা **প্যারামিটার দেখার আগে** —
                     * নাহলে যে গ্রুপে কেবল প্যারামিটারওয়ালা সারি আছে
                     * (পাঁচ ধরনের ভাউচার) সেটা এখানে কখনো নথিভুক্তই হত
                     * না, আর তার সুইচ বন্ধ করলে ঠিকানাগুলো খোলাই থাকত।
                     */
                    $dot = strrpos($item['route'], '.');

                    /*
                     * ── গ্রুপের উপসর্গ কেবল নিজের মডিউলের হলে ──────────
                     * উপসর্গটা রুটের নাম থেকে কাটা হয়, আর কোরের শেয়ার
                     * করা রুটে (`module.dashboard` — বারোটা মডিউলের
                     * একটাই কন্ট্রোলার) সেটা দাঁড়ায় `module.`, যা কোনো
                     * মডিউলেরই নয়।
                     *
                     * ফলে তেরোটা মডিউল একই চাবিতে লিখত আর **শেষজন
                     * জিতত**: কোনো এক কোম্পানি যদি ওই একটা মডিউলের
                     * ড্যাশবোর্ড-গ্রুপ বন্ধ করত, **সব মডিউলের**
                     * ড্যাশবোর্ড ৪০৪ দিত (৩ সেপ্টেম্বর ২০২৬)।
                     *
                     * শর্তটা সাধারণ, `module.dashboard`-এর জন্য বিশেষ
                     * নয়: যে উপসর্গ মডিউলের নিজের নামে শুরু হয় না,
                     * সেটা তার গ্রুপের চাবি হতে পারে না।
                     */
                    /*
                     * ⭐ দুইটা উপসর্গ দাবি করা হয় — মা (`inventory.stock.`)
                     * আর নিজের (`inventory.stock.adjust.`, যেখানে বসে
                     * `...adjust.store`)। ⚠️ নিজেরটা না থাকলে মা-উপসর্গ
                     * কয়েকজন ভাগ করলে POST-টা কারো সুইচেই পড়ত না
                     * (ec, Core লাইন-নিরীক্ষা, ১৫ অক্টোবর ২০২৬)।
                     */
                    $claims = [$item['route'].'.'];

                    if ($dot !== false) {
                        $claims[] = substr($item['route'], 0, $dot + 1);
                    }

                    foreach ($claims as $prefix) {
                        if (str_starts_with($prefix, $module->code.'.')) {
                            $groupClaims[$prefix][$groupKey] = true;
                        }
                    }

                    /*
                     * ⓘ `also_closes` — সারিটা অন্য ঠিকানায় গেলেও যে পুরনো পর্দাগুলো তার সুইচেই বন্ধ হয় (রুটের নামের শুরু,
                     *    শেষে বিন্দু)। "সরাসরি মাল গ্রহণ" এখন তালিকা খোলে (purchase.bill.index?channel=direct), অথচ কাউন্টারটা
                     *    purchase.direct.* — সুইচ বন্ধ করলে কাউন্টার ঠিকানা লিখে খুলে যাচ্ছিল (fc20, SwitchedOffScreensTest)।
                     */
                    $needs = isset($item['needs_setting']) ? (string) $item['needs_setting'] : null;

                    foreach ((array) ($item['also_closes'] ?? []) as $prefix) {
                        $itemClaims[(string) $prefix][$setting] = true;
                        $needClaims[(string) $prefix][$needs ?? ''] = true;
                    }

                    if ($params !== []) {
                        $this->exact[] = [
                            'route' => $item['route'],
                            'params' => $params,
                            'setting' => $setting,
                            'group' => $groupKey,
                            'needs' => $needs,
                        ];

                        continue;
                    }

                    $this->plain[$item['route']][] = ['setting' => $setting, 'group' => $groupKey, 'needs' => $needs];

                    foreach ($claims as $prefix) {
                        $itemClaims[$prefix][$setting] = true;
                        // ⓘ শর্তহীন সারিও দাবি করে ('') — একই উপসর্গে শর্তহীন সারি থাকলে উপসর্গটা কারো শর্তে বন্ধ হয় না
                        $needClaims[$prefix][$needs ?? ''] = true;
                    }
                }
            }
        }

        /*
         * ⛔ যে উপসর্গ দুইজন দাবি করে, সেটা কারো নয় — ec, Core লাইন-নিরীক্ষা, ১৫ অক্টোবর ২০২৬।
         *
         * ⓘ আগে এখানে "শেষজন জেতে" ছিল: `inventory.stock.` রিপোর্ট গ্রুপের
         * নামে বসত (লেনদেন বন্ধ করলেও সমন্বয় খুলত), আর `accounts.` বসত
         * সেটিংস গ্রুপের নামে (সেটিংস বন্ধ করলে গোটা হিসাব ৪০৪)। মেনুর
         * নিজের রুটগুলো উপরে হুবহু মেলে; এই মানচিত্র কেবল মেনুর বাইরের
         * রুটের (`...store`) জন্য, আর সেখানে ভুল মালিকের চেয়ে মালিক না
         * থাকা ভালো।
         *
         * ⭐ মডিউলের গোড়ার উপসর্গও (`customer.`) এই নিয়মেই — একজনই দাবি
         * করলে তারই, দুইজন করলে কারো নয়। ⛔ গোড়াটা পুরো বাদ দিলে গ্রাহকের
         * "মাস্টার" গ্রুপ বন্ধ করার পরেও `customer.create` আর `customer.store`
         * ঠিকানা দিয়ে খুলত — সেই পুরনো "আড়াল, বাধা নয়" (সমন্বয়কের পর্যালোচনা,
         * ec, Core লাইন-নিরীক্ষা, ১৫ অক্টোবর ২০২৬)। `accounts.`-এর মতো যে
         * গোড়া কয়েকটা গ্রুপ ভাগ করে, সেটা আগের মতোই কারো নয়।
         */
        $this->groupOf = $this->onlyOneClaimer($groupClaims);
        $this->prefixes = $this->onlyOneClaimer($itemClaims);
        $this->needsOf = array_filter($this->onlyOneClaimer($needClaims), fn (string $key): bool => $key !== '');
    }

    /**
     * @param  array<string, array<string, true>>  $claims
     * @return array<string, string>
     */
    private function onlyOneClaimer(array $claims): array
    {
        $out = [];

        foreach ($claims as $prefix => $keys) {
            if (count($keys) === 1) {
                $out[$prefix] = (string) array_key_first($keys);
            }
        }

        return $out;
    }
}
