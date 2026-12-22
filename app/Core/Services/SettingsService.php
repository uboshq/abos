<?php

declare(strict_types=1);

namespace App\Core\Services;

use App\Core\Module\ModuleRegistry;
use App\Core\Support\CompanyContext;
use App\Models\Setting;
use App\Models\User;
use InvalidArgumentException;

/**
 * Control Panel-এর পড়া-লেখা — ক্রস-কাটিং নিয়ম ৭।
 *
 * প্রতিটা ঐচ্ছিক ফিল্ডের অন/অফ সুইচ এখানে থাকে, আর সুইচগুলোর *সংজ্ঞা* আসে
 * মডিউলের নিজের module.php থেকে। ফলে নতুন ফিল্ড যোগ করার একই কাজেই তার
 * সুইচটাও চলে আসে — আলাদা করে Control Panel-এ কিছু লিখতে হয় না, তাই
 * ভুলে যাওয়ারও সুযোগ থাকে না।
 *
 * দুই স্তর: কোম্পানির নিজের মান, না থাকলে module.php-র ডিফল্ট।
 */
final class SettingsService
{
    /** @var array<string, mixed> */
    private array $cache = [];

    /**
     * কোন কোম্পানির সব সারি একবারে তোলা হয়ে গেছে।
     *
     * ⓘ একই অনুরোধে কোম্পানি বদলাতে পারে (কনসোল, সিডার), তাই কোম্পানি
     * ধরে আলাদা — নইলে দ্বিতীয় কোম্পানি প্রথমটার সেটিং পড়ত।
     *
     * @var array<string, true>
     */
    private array $primed = [];

    /**
     * ঘোষিত সেটিংগুলো, একবার গুনে রাখা।
     *
     * ⚠️ আকারটা **খোলা** (`...`), আর সেটা ইচ্ছাকৃত: মডিউল নিজের সেটিংয়ে
     * যে চাবিই দিক সেটা এখানে পৌঁছায় ([[SettingsService::definitions()]])।
     * বন্ধ আকার লিখলে PHPStan ঘোষিত অথচ অতালিকাভুক্ত চাবিকে "নেই" বলত —
     * আর ঠিক সেটাই `tab`-এর বেলায় ঘটেছিল।
     *
     * @var array<string, array{type: string, default: mixed, module: string, group: string, label: string, holds: ?string, ...}>|null
     */
    private ?array $definitions = null;

    public function __construct(
        private readonly ModuleRegistry $registry,
        private readonly MenuSwitches $switches,
    ) {}

    /**
     * সব মডিউলের ঘোষিত সেটিং — Control Panel-এর স্ক্রিন এটা থেকেই তৈরি হয়।
     *
     * @return array<string, array{type: string, default: mixed, module: string, group: string, label: string, holds: ?string, ...}>
     */
    public function definitions(): array
    {
        if ($this->definitions !== null) {
            return $this->definitions;
        }

        $definitions = [];

        foreach ($this->registry->all() as $module) {
            foreach ($module->settings as $setting) {
                $key = $setting['key'];

                if (isset($definitions[$key])) {
                    throw new InvalidArgumentException(
                        "Two modules declare the setting '{$key}'. "
                        .'Prefix it with the module code so they cannot collide.'
                    );
                }

                /*
                 * মডিউল যা বলেছে তার সবটাই যায়, শুধু ফাঁকগুলো ভরে দেওয়া হয়।
                 *
                 * ── ⚠️ আগে এখানে চাবিগুলো হাতে লেখা ছিল ─────────────────
                 * আগের কোড একটা নতুন অ্যারে বানাত আর `$setting` থেকে নাম
                 * ধরে ধরে পাঁচ-ছয়টা চাবি তুলে আনত। ফল: **module.php-তে
                 * যোগ করা যেকোনো নতুন চাবি নীরবে হারিয়ে যেত** — ব্যতিক্রম
                 * নয়, সতর্কতা নয়, কেবল অনুপস্থিতি।
                 *
                 * ⓘ এটা দুইবার ঘটেছে, আর দ্বিতীয়বারটা প্রথমটার পাশে লেখা
                 * সতর্কবার্তা সত্ত্বেও:
                 *
                 *   ১. `holds` — পাহারাটা লেখা ছিল, কন্ট্রোলার সেটা কখনো
                 *      দেখতই না, আর কাগজভরা পর্দা দিব্যি বন্ধ হয়ে যাচ্ছিল।
                 *      তখন একটা লাইন যোগ করে সারানো হয়েছিল।
                 *
                 *   ২. `tab` — [[ControlPanelController::crossTabs()]] ঘোষণা
                 *      থেকে ট্যাব গোনে (`'tab' => 'counter'`), আর সেটাই
                 *      §১৯.৭ মানার উপায়: কোরে মডিউলের নাম না লিখে সেটিং
                 *      নিজেই বলে সে কোথায় বসতে চায়। ⛔ কিন্তু চাবিটা এই
                 *      তালিকায় ছিল না, তাই `$definition['tab']` চিরকাল
                 *      null — অর্থাৎ **ব্যবস্থাটা লেখা ছিল আর কোনোদিন
                 *      চলতে পারত না**। আজ কোনো মডিউল `tab` ঘোষণা করে না
                 *      বলে কেউ টের পায়নি; প্রথম যিনি করতেন, তিনি একটা
                 *      নীরব অ-ঘটনা পেতেন।
                 *
                 * ⭐ ১২ সেপ্টেম্বর ২০২৬-এ larastan বসানোর দিনে ধরা পড়ল —
                 * PHPStan বলছিল `Offset 'tab' … does not exist` আর
                 * `in_array() … always false`। সংকেতটা ঠিক ছিল।
                 *
                 * ── কেন এবার আর তালিকা নয় ──────────────────────────────
                 * তৃতীয়বার যাতে না ঘটে, তাই নাম ধরে তোলা বন্ধ: `$setting`
                 * পুরোটাই যায়, আর `+` কেবল **অনুপস্থিত** ঘরগুলো ভরে।
                 * এখন নতুন চাবি যোগ করতে এই ফাইলটা খুলতেই হয় না।
                 *
                 * `key` বাদ, কারণ সেটা অ্যারের চাবি হয়ে আগেই আছে; দুই
                 * জায়গায় থাকলে একদিন দুইটা আলাদা কথা বলত।
                 *
                 * `module` `+`-এর বাইরে বসে, কারণ ওটা কোরের হিসাব — মডিউল
                 * নিজের কোড ভুল করেও ঘোষণা করতে পারবে না।
                 */
                $definitions[$key] = array_diff_key($setting, ['key' => null]) + [
                    'type' => 'string',
                    'default' => null,
                    'group' => 'general',
                    'label' => $key,

                    /*
                     * এই সুইচটা বন্ধ করলে যে কাগজগুলোর দরজা বন্ধ হয়ে যেত।
                     *
                     * মডিউল একটা মডেলের নাম দেয়; কোর শুধু গুনে দেখে সারি
                     * আছে কি না, আর থাকলে সুইচটা বন্ধ হতে দেয় না। কোরে
                     * কোনো মডিউলের নাম নেই (১৯.৭)।
                     */
                    'holds' => null,
                ];

                $definitions[$key]['module'] = $module->code;

                // ⭐ প্ল্যাটফর্ম চালু থাকলে এই ঘর প্ল্যাটফর্ম অ্যাডমিনের হাতে (কোম্পানির পাতা) — কোম্পানির সেটিংসে আর নয়
                if (($setting['platform_moves'] ?? false) === true && \App\Core\Platform\PlatformRole::enabled()) {
                    $definitions[$key]['owned_by'] = 'platform';
                    $definitions[$key]['owned_where'] = 'platform.moved_to_platform';
                }
            }
        }

        /*
         * ⭐ ফোনের মডিউল-সুইচ — `mobile.modules.<code>`, নিয়ম ধরে তৈরি (১ অক্টোবর ২০২৬)।
         * ⓘ মেনুর সুইচের মতোই: কোনো মডিউল ঘোষণা করে না, তবু চেনা — নইলে `set()` অচেনা
         * বলে ফিরিয়ে দিত। `'tab' => 'mobile'` কন্ট্রোল প্যানেলে নিজের ট্যাব বানায় ([[PhoneModules]])।
         */
        return $this->definitions = $definitions
            + $this->menuSwitches($definitions)
            + PhoneModules::definitionsFor($this->registry)
            // ⭐ অ্যাপের ভিতরে ওয়েবের পর্দা — কোম্পানির সুইচ, চালু থাকে ([[WebInsideApp]], ১৩ অক্টোবর ২০২৬)
            + WebInsideApp::definitions();
    }

    /**
     * মেনুর সুইচগুলো — কোনো মডিউল ঘোষণা করে না, নিয়ম ধরে তৈরি।
     *
     * ── কেন এগুলোও এখানে আসে, ৩০ আগস্ট ২০২৬ ─────────────────────────
     * `set()` অচেনা কী ফিরিয়ে দেয়, আর সেটা ঠিক: অচেনা কী মানে প্রায়
     * সবসময় টাইপো, আর নীরবে বসে গেলে ব্যবস্থায় এমন সুইচ থাকত যা কোনো
     * কোড কোনোদিন পড়ে না।
     *
     * কিন্তু মেনুর একশোর বেশি কী নিয়ম ধরে তৈরি ([[MenuSwitches]])।
     * পাহারাটা পাশ কাটিয়ে গেলে টাইপো ধরার শক্তিটাই চলে যেত, তাই
     * উল্টোটা করা হলো — কী-গুলোকে **চেনানো** হলো।
     *
     * ── কেন `+`, আর `array_merge` নয় ─────────────────────────────────
     * কিছু সারি নিজের সুইচ ঘোষণা করে, আর সেটা একটা সারির চেয়ে বড় কিছু
     * নিয়ন্ত্রণ করে (এক ঘোষণায় গাড়ি আর গাড়ির ধরন দুইটাই)। `+` ঘোষিতটাকে
     * অক্ষত রাখে; `array_merge` ওটাকে চাপা দিত, আর তখন ঘোষণার
     * লেবেল-ডিফল্ট সব হারাত।
     *
     * @param  array<string, array<string, mixed>>  $declared
     * @return array<string, array{type: string, default: mixed, module: string, group: string, label: string, menu: bool}>
     */
    private function menuSwitches(array $declared): array
    {
        $out = [];

        foreach ($this->switches->tree() as $module) {
            $rows = [[
                'key' => $module['key'],
                'label' => $module['label'],
                'group' => 'module',
            ]];

            foreach ($module['groups'] as $group) {
                $rows[] = [
                    'key' => $group['key'],
                    'label' => $group['name'],
                    'group' => 'group',
                ];

                foreach ($group['items'] as $item) {
                    $rows[] = [
                        'key' => $item['key'],
                        'label' => $item['label'],
                        'group' => 'item',
                    ];
                }
            }

            foreach ($rows as $row) {
                if (isset($declared[$row['key']]) || isset($out[$row['key']])) {
                    continue;
                }

                $out[$row['key']] = [
                    'type' => 'boolean',

                    /*
                     * ডিফল্ট চালু — নতুন পর্দা নিজে থেকেই দেখা যায়।
                     *
                     * উল্টো হলে প্রতিটা নতুন পর্দা ডেলিভারির দিন
                     * অদৃশ্য থাকত, আর কেউ জানত না যে ওটা এসেছে।
                     */
                    'default' => true,
                    'module' => $module['code'],
                    'group' => $row['group'],
                    'label' => $row['label'],
                    'holds' => null,

                    /*
                     * এই চিহ্নটা কন্ট্রোল প্যানেলের জন্য: মেনুর সুইচ
                     * নিজের ছকে দেখানো হয়, মডিউলের সেটিংস কার্ডে নয়।
                     */
                    'menu' => true,
                ];
            }
        }

        return $out;
    }

    public function get(string $key, mixed $fallback = null): mixed
    {
        /*
         * ⭐ কিছু সুইচ গোটা ব্যবস্থার, একটা কোম্পানির নয় — ২২ সেপ্টেম্বর ২০২৬।
         *
         * ── ⛔ কেন এটা লাগল ─────────────────────────────────────────
         * মালিক চাইলেন HR গ্রুপ-ভিত্তিক করার সুইচ। ⚠️ কিন্তু সেটিং
         * কোম্পানি ধরে বসে, তাই TCL সুইচটা চালু করলে **TCL দেখত DEM-এর
         * কর্মী, আর DEM দেখত না TCL-এর**।
         *
         * ⛔ আর DEM কখনো রাজি হয়নি। ⓘ এক পাশ থেকে খোলা একটা দেয়াল
         * সুবিধা নয়, ফাঁস — আর সবচেয়ে খারাপ ধরনের ফাঁস, কারণ যিনি
         * দেখা যাচ্ছেন তিনি জানেনই না।
         *
         * ⭐ তাই `'scope' => 'product'` লেখা সুইচগুলো কোম্পানির সারি
         * পড়েই না — একটাই উত্তর, সবার জন্য এক।
         */
        $companyId = $this->isProductWide($key) ? null : CompanyContext::id();
        $cacheKey = $companyId.'|'.$key;

        if (array_key_exists($cacheKey, $this->cache)) {
            return $this->cache[$cacheKey];
        }

        $this->primeFor($companyId);

        if (array_key_exists($cacheKey, $this->cache)) {
            return $this->cache[$cacheKey];
        }

        $definition = $this->definitions()[$key] ?? null;

        if ($definition !== null) {
            return $this->cache[$cacheKey] = $definition['default'];
        }

        // অচেনা কী মানে সাধারণত টাইপো। চুপচাপ null ফেরালে সুইচটা "বন্ধ"
        // হিসেবে ধরা হত, আর একটা ফিচার নীরবে অদৃশ্য থাকত।
        if (func_num_args() < 2) {
            throw new InvalidArgumentException(
                "Unknown setting '{$key}'. Declare it in the owning module's module.php."
            );
        }

        return $this->cache[$cacheKey] = $fallback;
    }

    /**
     * ⭐ একটা কোম্পানির সব সেটিং একবারে — ২০ সেপ্টেম্বর ২০২৬, অডিটে ধরা।
     *
     * ── ⛔ কী ঘটত ──────────────────────────────────────────────────────
     * প্রতিটা `get()` একটা করে কোয়েরি করত। ⓘ মেনু আঁকতে গিয়ে
     * [[MenuSwitches::itemIsOn()]] প্রতি সারিতে **তিনটা** সেটিং দেখে
     * (মডিউল · দল · সারি), আর তাতে একটা পাতা খোলার আগেই ২৪৭টা কোয়েরি
     * হত। ⚠️ আর তার প্রায় সবগুলোই **কিছুই না পেয়ে** ফিরত: সারিটা
     * টেবিলে নেই, তাই ডিফল্টে গিয়ে পড়ত। অর্থাৎ ২৪৭ বার ডাটাবেসে গিয়ে
     * কিছু না জেনে ফেরা।
     *
     * ⭐ সেটিং অল্প কয়েকশো সারি, আর একটা পাতা এমনিতেই ডজনখানেক দেখে —
     * তাই সবগুলো একবারে তুলে নেওয়াই সস্তা। ১টা কোয়েরি, তারপর সব উত্তর
     * স্মৃতি থেকে।
     *
     * ⚠️ না-থাকা সারিও স্মৃতিতে বসে (ডিফল্ট হিসেবে), তাই একই অচেনা চাবি
     * বারবার জিজ্ঞেস করলেও দ্বিতীয়বার কোয়েরি হয় না।
     */
    private function primeFor(?int $companyId): void
    {
        if (isset($this->primed[(string) $companyId])) {
            return;
        }

        $this->primed[(string) $companyId] = true;

        foreach (Setting::query()->where('company_id', $companyId)->get() as $row) {
            $this->cache[$companyId.'|'.$row->key] = $row->typedValue();
        }
    }

    public function enabled(string $key): bool
    {
        return (bool) $this->get($key);
    }

    /**
     * এই সুইচটা কি গোটা ব্যবস্থার?
     *
     * ⚠️ অচেনা চাবি → না। ⓘ নিরাপদ দিকটা এখানে "কোম্পানির", কারণ ভুল
     * করে একটা সাধারণ সুইচ সবার জন্য এক করে দিলে এক কোম্পানির পছন্দ
     * নীরবে বাকিদের উপর বসে যেত।
     */
    public function isProductWide(string $key): bool
    {
        return ($this->definitions()[$key]['scope'] ?? 'company') === 'product';
    }

    /**
     * ⛔ এই মানুষ কি এই সুইচটা বদলাতে পারেন — ২৬ সেপ্টেম্বর ২০২৬।
     *
     * ── ⓘ কেন ──────────────────────────────────────────────────────────
     * মালিক বাকির সীমা পরম করেছেন, আর বিকল্প দিয়েছেন একটাই: কোম্পানি চাইলে
     * পুরো সীমা বন্ধ রাখবে। ⚠️ ঐ সুইচ এক চাপে **সব গ্রাহকের** সুরক্ষা তুলে
     * দেয় — তাই সেটা কেবল সুপার অ্যাডমিনের। ⓘ সংজ্ঞায় `super_admin_only`
     * লিখলেই চলে; নিয়মটা এক জায়গায়, আর দুইটা পর্দাই (Control Panel ও
     * সেটিংস) এখানেই জিজ্ঞেস করে।
     *
     * ⓘ বদলটা খাতায় ওঠে: [[Setting]] নিরীক্ষিত — কে, কবে, আগে কী, পরে কী।
     *
     * ⚠️ `set()` নিজে এটা দেখে না, ইচ্ছা করে: সিডার, কনসোল আর পরীক্ষায়
     * কোনো মানুষ থাকে না। ⓘ পাহারাটা **মানুষের দরজায়**।
     */
    public function mayChange(string $key, ?User $user): bool
    {
        /*
         * ⛔ গোটা ব্যবস্থার সুইচ (`scope => product`) কেবল সব কোম্পানির মালিকের — সিস্টেম-অ্যাডমিন লাইন-ধরে নিরীক্ষা, ১৪ অক্টোবর
         * ২০২৬ ([[WholeDatabaseAccess]], কোম্পানি বানানো আর ব্যাকআপ নামানোর একই নিয়ম)। ⓘ ভূমিকা কোম্পানি ধরে বসে, তাই আগে
         * কেবল TCL-এর সুপার অ্যাডমিনও `hr.shared_across_companies` চালু করে সব কোম্পানির HR-এর দেয়াল তুলে দিতে পারতেন —
         * ঠিক সেই ফাঁস যা উপরে [[get()]]-এর মন্তব্য বলে DEM কখনো মানেনি।
         */
        if ($this->isProductWide($key)) {
            return app(\App\Core\Security\WholeDatabaseAccess::class)->allows($user);
        }

        if (! ($this->definitions()[$key]['super_admin_only'] ?? false)) {
            return true;
        }

        return $user !== null
            && $user->roles->contains('name', PermissionSyncer::SUPER_ADMIN_ROLE);
    }

    public function set(string $key, mixed $value): void
    {
        $definition = $this->definitions()[$key] ?? null;

        if ($definition === null) {
            throw new InvalidArgumentException(
                "Unknown setting '{$key}'. Declare it in the owning module's module.php before setting it."
            );
        }

        /*
         * ⛔ বাছাইয়ের সেটিংয়ে তালিকার বাইরের মান বসে না — শেষ পাহারা, ৩ অক্টোবর ২০২৬।
         *
         * ── ⚠️ কী ঘটেছিল, লাইভে ────────────────────────────────────────
         * মালিক কন্ট্রোল প্যানেলের বিক্রয় ট্যাব দুইবার সংরক্ষণ করলেন — ১৩:৩২-এ
         * কোম্পানি ৪, ১৪:০৮-এ কোম্পানি ৫। ⓘ প্রতিবার প্রায় ১৮টা সারি বসল মান `"0"`
         * নিয়ে: `sales.print.paper.*`, `sales.print.design.*`, `sales.print.signature_count`,
         * `sales.margin.action` — অথচ কোনোটার তালিকায় `0` নেই। ⛔ অচেনা নকশা মানে পুরনো
         * চলতি কাগজ, তাই **মালিকের বাছা ছাপার নকশাগুলো নীরবে ছাপা বন্ধ হয়ে গেল**।
         *
         * ⓘ কারণ ছিল পর্দার `<select>`: তালিকাটা `['a4', 'a5', …]`, আর ঘরটা ওটাকে
         * `মান => নমুনা` ধরে **ক্রমিক নম্বর** (`0`, `1`…) পাঠাত; `selected` কখনো মিলত না,
         * তাই ব্রাউজার প্রথমটা — `0` — পাঠাত। কন্ট্রোলার `default => $raw` দিয়ে সেটাই বসাত।
         *
         * ⭐ দরজাগুলো এখন নিজেরাই ছাঁকে ([[SettingOptions::allows()]]), কিন্তু দরজা অনেক — কন্ট্রোল প্যানেল,
         * সেটিংস, হিসাবের সেটিংস, ছাপার নিয়ন্ত্রণ, সিডার, কনসোল। ⛔ একটা দরজা ভুলে গেলেই
         * আবার একই ঘটনা। তাই নিয়মটা লেখার একমাত্র জায়গাতেও: তালিকার বাইরের মান এলে
         * **ব্যতিক্রম**, নীরবে ফেলে দেওয়া নয় — নীরবতাই এবার দুই কোম্পানির কাগজ খেয়েছে।
         */
        if (! SettingOptions::allows($definition, $value)) {
            throw new InvalidArgumentException(sprintf(
                "Setting '%s' cannot be '%s': it offers only [%s].",
                $key,
                is_scalar($value) ? (string) $value : get_debug_type($value),
                implode(', ', SettingOptions::of($definition) ?? []),
            ));
        }

        /* ⓘ পড়ার নিয়মের সাথে মিল — নাহলে লেখা হত এক জায়গায়, পড়া হত অন্য জায়গায় */
        $companyId = $this->isProductWide($key) ? null : CompanyContext::id();

        // ⛔ কোম্পানির সেটিং অথচ কোনো কোম্পানি বাছা নেই — আগে চুপচাপ company_id NULL সারি লিখত, যা কোনো কোম্পানি পড়ে না (abos-6a, ২২ ডিসেম্বর ২০২৬)
        if ($companyId === null && ! $this->isProductWide($key)) {
            throw new \LogicException("Setting '{$key}' belongs to a company, but no company is in context — set a company first (CompanyContext::set, or forCompany for a job).");
        }

        $row = Setting::query()->updateOrCreate(
            ['company_id' => $companyId, 'key' => $key],
            [
                'module' => $definition['module'],
                'group' => $definition['group'],
                'type' => $definition['type'],
                'value' => $this->encode($value, $definition['type']),
            ],
        );

        /*
         * ⛔ লেখা মানটাই জমায় বসে — আগে কেবল মুছত, আর কোম্পানির সব সেটিং একবার পড়া হয়ে থাকলে (primed) পরের get() ডাটাবেস না দেখে
         *   সোজা ডিফল্টে পড়ত: একই অনুরোধে set('commerce.enabled', false)-এর পরে get() বলত true (abos-6a, ২২ ডিসেম্বর ২০২৬)।
         */
        $this->cache[$companyId.'|'.$key] = $row->typedValue();
    }

    /** কোম্পানির ওভাররাইড মুছে ডিফল্টে ফেরা। */
    public function reset(string $key): void
    {
        $companyId = CompanyContext::id();

        /*
         * সারিগুলো মডেল হয়ে মোছা হয়, কোয়েরি বিল্ডার দিয়ে নয়।
         *
         * ── কেন এই পার্থক্যটা গুরুত্বপূর্ণ ──────────────────────────
         * `Setting::query()->...->delete()` কোনো মডেল-ঘটনা ছোঁড়ে না,
         * তাই [[IsAudited]] কিছুই টের পেত না। ফল হত সবচেয়ে খারাপ
         * রকমের অর্ধেক-সত্য: **সেটিং বদলানো অডিটে থাকত, কিন্তু
         * ডিফল্টে ফিরিয়ে দেওয়া থাকত না** — অথচ ওটাও ঠিক একইভাবে
         * পর্দার আচরণ বদলে দেয়।
         *
         * `each()`, `first()` নয়: চাবি-জোড়াটা অনন্য হওয়ার কথা, কিন্তু
         * "হওয়ার কথা" ধরে নিয়ে একটা মুছে বাকিগুলো রেখে দিলে সেটিংটা
         * ফিরিয়েও ফেরত আসত না, আর কারণটা খুঁজে পাওয়া যেত না।
         */
        Setting::query()
            ->where('company_id', $companyId)
            ->where('key', $key)
            ->get()
            ->each(fn (Setting $row) => $row->delete());

        unset($this->cache[$companyId.'|'.$key]);
    }

    /**
     * Control Panel-এর একটা ভাগ — যেমন "সেলস এন্ট্রির ফিল্ড" বা "প্রিন্টের ফিল্ড"।
     *
     * @return array<string, array{value: mixed, definition: array<string, mixed>}>
     */
    public function group(string $module, string $group): array
    {
        $result = [];

        foreach ($this->definitions() as $key => $definition) {
            if ($definition['module'] === $module && $definition['group'] === $group) {
                $result[$key] = ['value' => $this->get($key), 'definition' => $definition];
            }
        }

        return $result;
    }

    public function flush(): void
    {
        $this->cache = [];
        $this->primed = [];
    }

    private function encode(mixed $value, string $type): string
    {
        return match ($type) {
            'boolean' => $value ? '1' : '0',
            'json' => json_encode($value, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR),
            default => (string) $value,
        };
    }
}
