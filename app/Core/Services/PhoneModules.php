<?php

declare(strict_types=1);

namespace App\Core\Services;

use App\Core\Licence\LicensedModules;
use App\Core\Module\ModuleDefinition;
use App\Core\Module\ModuleRegistry;
use App\Core\Support\CompanyContext;
use App\Models\BranchModule;
use Illuminate\Http\Exceptions\HttpResponseException;

/**
 * ⭐ কোন মডিউল ফোনে চলবে — কোম্পানি ধরে, মডিউল ধরে একটা করে সুইচ (১ অক্টোবর ২০২৬)।
 *
 * ── ⓘ মালিকের কথা ──────────────────────────────────────────────────────
 * অ্যাপে আপাতত কেবল হিসাব, মজুদ, বিক্রয়, ক্রয়, অনুমোদন আর প্রশাসন; বাকিগুলো
 * পরে চালু হবে — আর **প্রতিটা কোম্পানি নিজে বাছবে** (ABOS অনেক ব্যবসায় বিক্রি হয়)।
 * তাই সুইচটা সার্ভারে, সেটিংয়ের সারিতে (`mobile.modules.<code>`), আর কন্ট্রোল
 * প্যানেলের "মোবাইল অ্যাপ" ট্যাবে বদলায় — প্রতিটা বদল [[Setting]]-এর নিরীক্ষায়
 * (কে, কবে, আগে কী, পরে কী)।
 *
 * ── ⛔ মেনু লুকানো দেয়াল নয় ───────────────────────────────────────────────
 * `/me`-র মেনু থেকে সরানো কেবল সুবিধা; ফোনের হাতে টোকেন আছে, আর সে সরাসরি
 * দরজায় টোকা দিতে পারে। তাই বন্ধ মডিউলের দরজাগুলো (সিঙ্ক, রিপোর্ট, কাগজ,
 * অনুমোদন) **সার্ভারেই** ৪০৩ দেয় — [[refuseUnlessReachable()]]।
 *
 * ── ⓘ "দেখা" আর "পৌঁছানো" দুই আলাদা প্রশ্ন ───────────────────────────────
 * মেনুতে কেবল চালু মডিউল ([[isOn()]])। কিন্তু **তথ্য** আসে চালু মডিউলের
 * নির্ভরতা ধরে ([[isReachable()]]): বিক্রয় চালু থাকলে অর্ডার লিখতে গ্রাহকের
 * তালিকা লাগে, যদিও গ্রাহকের নিজের মেনু বন্ধ। ⛔ নির্ভরতা না মানলে বিক্রয়
 * চালু রেখেও ফোনে অর্ডার লেখা যেত না — সুইচটা যা চালু বলছে তা-ই ভাঙত।
 * নির্ভরতার তালিকা মডিউলের নিজের `depends_on`, এখানে হাতে লেখা নয়।
 *
 * ── কেন ৪০৩, ৪০৪ নয় ─────────────────────────────────────────────────────
 * ৪০৪ বলত "এমন দরজা নেই" — ফোন সেটাকে অ্যাপের ভুল ভাবত, আর মানুষ ভাবতেন
 * কিছু ভেঙেছে। ৪০৩ + `reason: module_off` বলে "আছে, কিন্তু আপনার কোম্পানি
 * এখন বন্ধ রেখেছে" — অ্যাপ তখন "এই অংশটা এখন বন্ধ" লেখে, আর সিঙ্ক ওটাকে
 * ব্যর্থতা ধরে বারবার চেষ্টা করে না।
 */
final class PhoneModules
{
    /** সুইচের চাবির গোড়া — `mobile.modules.sales`। */
    public const PREFIX = 'mobile.modules.';

    /** ফোন যে কারণ পড়ে "বন্ধ" লেখে — অ্যাপের `api_client.dart`-এ একই নাম। */
    public const REASON = 'module_off';

    /**
     * ⭐ নতুন কোম্পানিতে কোনগুলো চালু — মালিকের তালিকা, ১ অক্টোবর ২০২৬।
     *
     * ⓘ এটা কেবল **ডিফল্ট**: প্রতিটা কোম্পানি কন্ট্রোল প্যানেল থেকে যেকোনোটা
     * চালু বা বন্ধ করে, আর সেই সারিটাই জেতে।
     *
     * ⭐ গ্রাহক যোগ — মালিক, ২ অক্টোবর ২০২৬: *"ha calu thakbe"*। ⚠️ আগে বাদ ছিল: তথ্য আসত
     * (বিক্রয়ের নির্ভরতা ধরে), কিন্তু ফোনে গ্রাহক আর বকেয়ার টাইল লুকানো থাকত — মালিকের নিজের
     * ফোনে "গ্রাহক আসছে না"।
     */
    /**
     * ⭐ ফোনের পর্দা আড়াল — স্ক্রিনশট আর "সাম্প্রতিক অ্যাপ"-এর ছবি বন্ধ (Android FLAG_SECURE; সমন্বয়কের অ্যাপ-অডিট,
     * ৭ অক্টোবর ২০২৬: বকেয়া, নগদ আর অনুমোদনের পর্দা সাম্প্রতিক-অ্যাপের তালিকায় ছবি হয়ে থাকত)। ডিফল্ট চালু; মালিক চাইলে বন্ধ।
     */
    public const SECURE_SCREENS = 'mobile.secure_screens';

    /** ⭐ হোম-স্ক্রিনের উইজেটে টাকার অঙ্ক — ডিফল্ট বন্ধ ("•••"); অ্যাপ না খুলেই হাতের নগদ চোখে পড়ত (একই অডিট) */
    public const WIDGET_AMOUNTS = 'mobile.widget_amounts';

    /*
     * ⭐ মালিকের কেন্দ্র আর বাকি নিয়ন্ত্রণ — সমন্বয়কের সিদ্ধান্ত, ১৩ অক্টোবর ২০২৬ (মালিক: "app e baki module & menu")। ⓘ দরজা
     * এমনিতেই চাবিতে (`executive.view`, `credit_control.view`) — কেবল মালিক আর যাঁকে তিনি দেন; সুইচটা কোম্পানি ধরে বন্ধ করা যায়।
     */
    /*
     * ⭐ অর্থ, ডকুমেন্টস, প্রমোশন আর HR-ও ডিফল্টে চালু — মালিক, ১৩ অক্টোবর ২০২৬: *"ok tai koro"*। ⓘ চালু মানে কেবল "দেখানো যায়":
     * প্রতিটা টাইল আর দরজা ওয়েবের নিজের চাবিতে, চাবি ছাড়া মেনুতে কিছু নেই আর দরজায় ৪০৩ (TheRestOfTheModulesAreOnThePhoneByDefaultTest)।
     */
    public const ON_BY_DEFAULT = ['accounts', 'customer', 'inventory', 'sales', 'purchase', 'approval', 'system_admin', 'executive', 'credit_control',
        'finance', 'documents', 'promotion', 'hr',
        // ⭐ কোপাইলট — মালিক, ১১ নভেম্বর ২০২৬: "মোবাইল অ্যাপে একই বিল্ডে"; দরজা চাবিতে (`assistant.use`)
        'assistant',
        // ⭐ বার্তা ও কল — মালিক "ok", ২১ নভেম্বর ২০২৬; দরজা চাবিতে (`messaging.use`)
        'messaging',
        /*
         * ⭐ ERP-র বাকি সব মডিউল — মালিক, ২০ ডিসেম্বর ২০২৬: *"every module of the ERP in the app, 100%"* (CO-র কাজ fe/app-all, ধাপ ক)।
         *   রিটেইল কাউন্টার, রেস্তোরাঁ, সার্ভিস, বিউটি ও সেলুন, ডিজিটাল কমার্স, CRM, সরবরাহকারী, মাস্টার ডেটা, স্থায়ী সম্পদ, নিয়ন্ত্রণ,
         *   নোটিশ, সেলস ইন্টেলিজেন্স, মেইল, প্ল্যাটফর্ম, ব্যাকআপ। ⓘ চালু মানে কেবল "দেখানো যায়": ওয়েবে বন্ধ, লাইসেন্সে নেই বা শাখায় বন্ধ
         *   হলে ফোনেও নেই ([[isOn()]]); প্রতিটা সারি ওয়েবের নিজের চাবি আর সুইচে, অ্যাপের ভিতরের ওয়েব-জানালায় খোলে ([[WebInsideApp]])।
         */
        ...self::ON_BY_DEFAULT_SINCE_20_DEC, 'notification', 'sales_intel'];

    /**
     * ⓘ ২০ ডিসেম্বর ২০২৬-এ ডিফল্টে চালু হওয়া মডিউলের কোড — [[ON_BY_DEFAULT]] আর [[OWN_DOORS_ONLY]] দুটোতেই।
     * ⛔ এখানে 'supplier' মডিউলের নাম, পক্ষের ধরন নয় — তাই এক লাইনে, তালিকার নামসহ (TheDealerPaidTheCompanyNotMeTest লাইন ধরে চেনে)।
     */
    /*
     * ⓘ 'production' — উৎপাদন মডিউল এসেছে ২২ ডিসেম্বর ২০২৬ (Production Suite), এই তালিকার পরে; মালিকের ২০ ডিসেম্বরের নিয়মে ("every module
     *   of the ERP in the app") সেও ফোনে, বাকিদের মতো অ্যাপের ভিতরের ওয়েব-জানালায় (Tab 3, ২৪ ডিসেম্বর ২০২৬; ThePhoneShowedEveryModuleTest ধরেছে)।
     */
    private const ON_BY_DEFAULT_SINCE_20_DEC = ['pos', 'restaurant', 'service', 'beauty', 'commerce', 'crm', 'supplier', 'master_data', 'fixed_assets', 'governance', 'mail', 'platform', 'backup', 'production'];

    /**
     * ⭐ যে মডিউলের ফোনের পর্দা কেবল নিজের দরজা ডাকে — মালিকের কেন্দ্র আর বাকি নিয়ন্ত্রণ (১৩ অক্টোবর ২০২৬)।
     *
     * ⛔ এরা অন্য মডিউলের সংখ্যা সার্ভারের ভিতরেই পড়ে (নিজের সেবায়), ফোনকে বিক্রয় বা অনুমোদনের দরজায় পাঠায় না। তাই এরা চালু
     * থাকলেও নির্ভরতা ধরে বিক্রয়/অনুমোদন/মজুদের দরজা খোলা থাকে না — নইলে নিজে থেকে চালু এই দুইটার জন্য কোম্পানির বিক্রয় বা
     * অনুমোদনের সুইচ বন্ধ করা আর কিছুই বন্ধ করত না (ThePhoneShowedEveryModuleTest ধরেছে)।
     */
    /*
     * ⭐ অর্থ, ডকুমেন্টস, প্রমোশন, HR-এর ফোনের পর্দাও কেবল নিজের দরজা ডাকে (`/finance`, `/documents/library`, `/promotion`, `/hr`, আর
     * HR-এর হাজিরার সিঙ্ক) — ডিফল্টে চালু হওয়ায় এদের নির্ভরতা (হিসাব, মজুদ, গ্রাহক) ধরে কোম্পানির বন্ধ রাখা দরজা আবার খুলত।
     * ⓘ ডকুমেন্টের সই অনুমোদনের দরজায় যায় — সেটা অনুমোদনের নিজের সুইচে, এখানে খোলে না।
     */
    public const OWN_DOORS_ONLY = ['executive', 'credit_control', 'finance', 'documents', 'promotion', 'hr', 'assistant', 'messaging',
        /*
         * ⭐ ২০ ডিসেম্বর ২০২৬-এ ডিফল্টে চালু হওয়া মডিউল — ফোনে এদের পর্দা অ্যাপের ভিতরের ওয়েব-জানালা (ওয়েবের নিজের দরজা), তাই
         *   এরা চালু থাকায় কোম্পানির বন্ধ রাখা বিক্রয়/মজুদ/হিসাবের ফোন-দরজা খোলে না। ⓘ নোটিশ আর সেলস ইন্টেলিজেন্স এখানে নয় —
         *   তাদের নিজের ফোন-পর্দা আগের মতোই নির্ভরতা ধরে চলে (যে কোম্পানি আগে চালু করেছিল, তার আচরণ বদলায় না)।
         */
        ...self::ON_BY_DEFAULT_SINCE_20_DEC];

    public function __construct(
        private readonly ModuleRegistry $registry,
        private readonly SettingsService $settings,
        private readonly MenuSwitches $switches,
    ) {}

    public static function key(string $code): string
    {
        return self::PREFIX.$code;
    }

    /**
     * সেটিংয়ের ঘোষণা — [[SettingsService::definitions()]] এখান থেকে নেয়।
     *
     * ⚠️ static, কারণ SettingsService নিজেই এই ক্লাসের নির্ভরতা — উল্টো দিকে
     * ইনজেক্ট করলে চক্র হত।
     *
     * @return array<string, array<string, mixed>>
     */
    public static function definitionsFor(ModuleRegistry $registry): array
    {
        $out = [];

        foreach ($registry->all() as $module) {
            $out[self::key($module->code)] = [
                'type' => 'boolean',
                'default' => in_array($module->code, self::ON_BY_DEFAULT, true),
                'module' => $module->code,
                'group' => 'mobile',
                'tab' => 'mobile',
                'label' => 'mobile.show_in_app',
                'holds' => null,
            ];
        }

        // ⓘ নিরাপত্তার দুই সুইচ — কেবল সুপার অ্যাডমিন বদলান (টাকার সুইচের মতো, [[SettingsService::assertMayChange()]])
        foreach ([self::SECURE_SCREENS => true, self::WIDGET_AMOUNTS => false] as $key => $default) {
            $out[$key] = [
                'type' => 'boolean',
                'default' => $default,
                'module' => 'system_admin',
                'group' => 'mobile',
                'tab' => 'mobile',
                'label' => 'mobile.'.substr($key, strlen('mobile.')),
                'holds' => null,
                'super_admin_only' => true,
            ];
        }

        return $out;
    }

    /**
     * ⭐ যে দরজা শাখার সুইচ নিজেই বলে — ২০০ আর `enabled: false`, ৪০৩ নয়। ফোনের offers_api.dart (0.4.32, 0.4.33) `enabled`
     * পড়ে শান্ত "এই শাখায় প্রচার বন্ধ" দেখায়, ৪০৩-এ ভুলের পর্দা (fe, ১৫ অক্টোবর ২০২৬; [[ThePhoneShowsTheRunningOffersTest]])।
     * ⓘ কোম্পানির সুইচ বন্ধ হলে এদেরও ৪০৩ module_off।
     *
     * ⛔ fe-র রায়, ১৭ অক্টোবর ২০২৬ (মেলানোর সময় দুই রায়ের প্রশ্নে): ২০০ আর `enabled: false` থাকে। সব ফোনের অ্যাপ (0.4.32–0.4.35)
     * `enabled != false` পড়ে শান্ত বার্তা দেখায়, ৪০৩ পেলে ভুলের পর্দা — তাই লাইভের (main a99104b0) ৪০৩ একটা বাগ, এখানেই সারানো।
     *
     * @var list<string>
     */
    public const SAYS_ITS_BRANCH_SWITCH_ITSELF = ['promotion'];

    /**
     * এই কোম্পানির ফোনের মেনুতে মডিউলটা আছে কি না — ওয়েবে বন্ধ হলে ফোনেও বন্ধ।
     *
     * @param  bool  $branchToo  এই শাখার সুইচও গোনা হবে কি না ([[SAYS_ITS_BRANCH_SWITCH_ITSELF]] বাদে সবসময়)
     * @param  list<string>|null  $switchedOff  এই শাখায় বন্ধ মডিউলগুলো — null হলে এখনই পড়া হয়
     */
    public function isOn(string $code, bool $branchToo = true, ?array $switchedOff = null): bool
    {
        $module = $this->registry->get($code);

        if ($module === null) {
            return false;
        }

        if (! $module->essential && ! $this->settings->get($this->switches->forModule($code), true)) {
            return false;
        }

        // ⭐ লাইসেন্সে নেই — ফোনেও নেই (নমুনা v4: "শুধু সেলস ইন্টেলিজেন্স নিলে অ্যাপে শুধু এই অংশ"; [[LicensedModules]])
        if (! app(LicensedModules::class)->covers($code, $module->essential)) {
            return false;
        }

        /*
         * ⛔ এই শাখায় বন্ধ হলে ফোনেও বন্ধ — ওয়েবের একই নিয়ম ([[RefuseSwitchedOffScreens::refuses()]], [[BranchModule]])।
         *
         * ⓘ দুই নিরীক্ষা একই ফাঁক আলাদাভাবে ধরেছিল (Api/Sync, ১৪ অক্টোবর; ec-র Core, ১৫ অক্টোবর ২০২৬): ফোন কেবল কোম্পানির
         * সুইচ দেখত, তাই বিক্রি বন্ধ শাখার বিক্রয়কর্মী ফোন থেকে অর্ডার আর আদায় পাঠাতেন, ওয়েবে যা ৪০৪। অপরিহার্য মডিউল শাখাতেও
         * বন্ধ হয় না — দরজার নিয়মটাই। ⓘ মেলানো: a4, ১৭ অক্টোবর ২০২৬।
         */
        if ($branchToo && ! $module->essential
            && in_array($code, $switchedOff ?? BranchModule::switchedOffIn(CompanyContext::branchId()), true)) {
            return false;
        }

        return (bool) $this->settings->get(self::key($code), false);
    }

    /** @return list<string> চালু মডিউলের কোড, রেজিস্ট্রির ক্রমে */
    public function onCodes(bool $branchToo = true): array
    {
        // ⓘ শাখার বন্ধ তালিকা একবারই পড়া হয়, প্রতিটা মডিউলে নয়
        $switchedOff = $branchToo ? BranchModule::switchedOffIn(CompanyContext::branchId()) : [];

        return array_values(array_filter(
            array_keys($this->registry->all()),
            fn (string $code) => $this->isOn($code, $branchToo, $switchedOff),
        ));
    }

    /**
     * তথ্য পৌঁছাতে পারে কি না — নিজে চালু, নয়তো কোনো চালু মডিউল এর উপর দাঁড়ায়।
     *
     * @return list<string>
     */
    public function reachableCodes(bool $branchToo = true): array
    {
        $reach = [];
        $queue = $this->onCodes($branchToo);

        /*
         * ⛔ এই শাখায় বন্ধ মডিউল নির্ভরতা ধরেও পৌঁছায় না — Api/Sync নিরীক্ষার শেষ লাল (a4, ১৭ অক্টোবর ২০২৬)। ⓘ ক্রয় ফোনে ডিফল্টে
         * চালু আর বিক্রয়ের উপর দাঁড়ায়, তাই শাখায় বিক্রি বন্ধ থাকলেও ক্রয়ের ভরসায় বিক্রি "পৌঁছায়" — সিঙ্ক-পুশ ২০০, আর
         * [[ASwitchedOffModuleStillSyncedTest]] লাল। ⭐ শাখার সুইচ কোম্পানির সুইচের চেয়ে কড়া (মালিক: প্রতিটা শাখা পুরোপুরি আলাদা);
         * কোম্পানিতে বন্ধ মডিউলের তথ্য নির্ভরতা ধরে আগের মতোই খোলে।
         */
        $offHere = $branchToo ? BranchModule::switchedOffIn(CompanyContext::branchId()) : [];

        while ($queue !== []) {
            $code = array_shift($queue);

            // ⓘ অপরিহার্য মডিউল শাখাতেও বন্ধ হয় না — [[isOn()]]-এর একই নিয়ম
            if (isset($reach[$code]) || (in_array($code, $offHere, true) && ! $this->registry->get($code)?->essential)) {
                continue;
            }

            $reach[$code] = true;

            // ⛔ নিজের দরজাতেই সব — এদের নির্ভরতা ধরে অন্যের দরজা খোলে না ([[OWN_DOORS_ONLY]])
            if (in_array($code, self::OWN_DOORS_ONLY, true)) {
                continue;
            }

            foreach ($this->registry->get($code)?->dependsOn ?? [] as $dependency) {
                $queue[] = (string) $dependency;
            }
        }

        return array_values(array_filter(
            array_keys($this->registry->all()),
            fn (string $code) => isset($reach[$code]),
        ));
    }

    public function isReachable(?string $code, bool $branchToo = true): bool
    {
        return $code !== null && in_array($code, $this->reachableCodes($branchToo), true);
    }

    /** একটা ক্লাস কোন মডিউলের — নামস্থান ধরে (`App\Modules\Sales\…` → sales)। */
    public function moduleOfClass(string $class): ?ModuleDefinition
    {
        foreach ($this->registry->all() as $module) {
            if (str_starts_with(ltrim($class, '\\'), $module->namespace.'\\')) {
                return $module;
            }
        }

        return null;
    }

    /**
     * ⛔ বন্ধ মডিউলের দরজায় ৪০৩ — JSON, কারণসহ।
     *
     * ⓘ `null` মডিউল (কোনো মডিউলের নয়, যেমন কোরের জিনিস) আটকায় না — সুইচটা
     * মডিউলের, কোরের নয়।
     */
    public function refuseUnlessReachable(?string $code): void
    {
        /* ⓘ অচেনা কোড এখানে থামে না — দরজার নিজের ৪০৪ ("এমন মডিউল নেই") বলুক */
        if ($code === null || ! $this->registry->has($code)
            || $this->isReachable($code, ! in_array($code, self::SAYS_ITS_BRANCH_SWITCH_ITSELF, true))) {
            return;
        }

        throw new HttpResponseException(response()->json([
            'message' => __('mobile.module_off'),
            'reason' => self::REASON,
            'module' => $code,
        ], 403));
    }
}
