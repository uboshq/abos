<?php

declare(strict_types=1);

namespace App\Core\Services;

use App\Core\Licence\LicensedModules;
use App\Core\Module\ModuleDefinition;
use App\Core\Module\ModuleRegistry;
use App\Core\Support\CompanyContext;
use App\Models\BranchModule;

/**
 * প্রতিটা মডিউল, প্রতিটা গ্রুপ, প্রতিটা মেনু সারির নিজের সুইচ।
 *
 * ── কেন এটা লাগল, ৩০ আগস্ট ২০২৬ ──────────────────────────────────────
 * মালিকের কথা: *"সব কটা মডিউল অন-অফ করা যাবে, মডিউলের ভিতরে সাবমডিউল,
 * সব মেনু অন-অফ করা যাবে, সাব মেনুও।"*
 *
 * আগে সুইচ পেত কেবল সেই সারিগুলো যারা `module.php`-তে নিজে একটা
 * `setting` ঘোষণা করেছিল — একশোর বেশি সারির মধ্যে হাতেগোনা কয়েকটা।
 * বাকিগুলো বন্ধ করার কোনো উপায় ছিল না।
 *
 * ── কেন প্রতিটা সারির জন্য module.php-তে সুইচ লেখা হয়নি ──────────────
 * তাহলে একশোর বেশি ঘোষণা হাতে লিখতে হত, আর ১০১তম পর্দাটার দিন কেউ
 * ভুলত — আর ভুলটা কিছুই দেখাত না, সারিটা শুধু চিরকাল চালু থেকে যেত।
 *
 * সারিগুলো ইতিমধ্যেই ঘোষিত (রুট, লেবেল, গ্রুপ)। কী-টা তাই **নিয়ম ধরে
 * বানানো হয়**, ঘোষণা ধরে নয়:
 *
 *   মডিউল      `<code>.enabled`
 *   গ্রুপ       `menu.<code>.<group>`
 *   সারি        `menu.<route>` — প্যারামিটার থাকলে `menu.<route>:k=v`
 *
 * ── কেন মডিউল নিজের ঘোষণাও রয়ে গেল ──────────────────────────────────
 * কিছু সারিতে ঘোষিত সুইচ আছে যেটা অন্য কিছুও নিয়ন্ত্রণ করে (এক মুদ্রার
 * প্রতিষ্ঠানে "বিনিময় হার")। ঘোষিতটা পেলে সেটাই মানা হয়; নাহলে নিয়মের
 * কী। দুইটা থাকলে একটা সারির দুইটা সুইচ হত, আর কোনটা আসল তা বলা যেত না।
 *
 * কোরে কোনো মডিউলের নাম নেই (§১৯.৭) — সবটাই রেজিস্ট্রি থেকে।
 */
final class MenuSwitches
{
    public function __construct(private readonly ModuleRegistry $registry) {}

    /** মডিউলটা চালু কি না, তার সুইচের কী। */
    public function forModule(string $code): string
    {
        return $code.'.enabled';
    }

    /** একটা মেনু গ্রুপের (সাবমডিউল) সুইচের কী। */
    public function forGroup(string $moduleCode, string $group): string
    {
        return 'menu.'.$moduleCode.'.'.$group;
    }

    /**
     * একটা মেনু সারির সুইচের কী।
     *
     * ── কেন প্যারামিটার কী-তে ঢোকে ──────────────────────────────────
     * পাঁচ ধরনের ভাউচার একই রুটের পাঁচটা সারি
     * (`accounts.voucher.index` + `type`)। প্যারামিটার বাদ দিলে একটা
     * বন্ধ করলে পাঁচটাই বন্ধ হত।
     *
     * @param  array<string, mixed>  $item  module.php-এর মেনু সারি
     */
    public function forItem(array $item): string
    {
        /*
         * মডিউল নিজে সুইচ ঘোষণা করে থাকলে সেটাই — নিয়মের কী নয়।
         *
         * ঘোষিত সুইচ প্রায়ই একটা সারির চেয়ে বড় কিছু নিয়ন্ত্রণ করে,
         * আর দুইটা কী থাকলে ব্যবহারকারী একটা বন্ধ করে অবাক হতেন যে
         * পর্দাটা তবু খোলে।
         */
        if (isset($item['setting'])) {
            return (string) $item['setting'];
        }

        $key = 'menu.'.$item['route'];

        foreach ($item['route_params'] ?? [] as $name => $value) {
            $key .= ':'.$name.'='.$value;
        }

        return $key;
    }

    /** ⓘ ধার দেওয়া মডিউল নিজের মেনুতে এই রুটটা রাখে কি না (নিজের সারি, ধার করা নয়) */
    private function listedByItsOwner(string $owner, string $route): bool
    {
        foreach ($this->registry->get($owner)?->menu ?? [] as $items) {
            foreach ($items as $item) {
                if (! isset($item['from']) && (string) ($item['route'] ?? '') === $route) {
                    return true;
                }
            }
        }

        return false;
    }

    /**
     * ছকের জন্য পুরো গাছটা — মডিউল › গ্রুপ › সারি, প্রতিটার কী সহ।
     *
     * ── কেন কোরে, নিয়ন্ত্রকে নয় ─────────────────────────────────────
     * তিন জায়গায় একই গাছ লাগে: কন্ট্রোল প্যানেলের ছক, মেনু আঁকা, আর
     * বন্ধ পর্দায় ৪০৪। তিনবার লিখলে একদিন একটা বদলাত অন্য দুইটা নয়,
     * আর তখন মেনুতে লুকানো একটা পর্দা ঠিকানা দিয়ে খুলে যেত — ঠিক যে
     * ভুলটা ১৩ আগস্ট HP ধরেছিল।
     *
     * @return list<array{
     *   code: string, label: string, key: string,
     *   groups: list<array{name: string, key: string, items: list<array{label: string, route: string, key: string}>}>
     * }>
     */
    public function tree(): array
    {
        $out = [];

        foreach ($this->registry->all() as $module) {
            // ⓘ প্ল্যাটফর্ম ম্যানেজমেন্ট দোকানের সুইচ নয় ([[app/Modules/Platform/module.php]])
            if ($module->code === 'platform') {
                continue;
            }

            $groups = [];

            foreach ($module->menu as $group => $items) {
                $rows = [];

                foreach ($items as $item) {
                    /*
                     * এখনো বানানো হয়নি এমন সারির সুইচ দেখানো হয় না।
                     *
                     * ── আগের কারণটা আর সত্যি নয় ─────────────────────
                     * এখানে লেখা ছিল "ওগুলো মেনুতেও আসে না"। ৩ সেপ্টেম্বর
                     * ২০২৬-এ [[MenuBuilder]] বদলেছে — planned সারি এখন
                     * মেনুতে আসে, নিভে, পাশে ঘড়ি ("শীঘ্রই")।
                     *
                     * ── তবু সুইচ নেই, আর সেটাই ঠিক ───────────────────
                     * সুইচটা বলে "এই পর্দাটা আমার কোম্পানিতে লাগবে না"।
                     * যে পর্দা এখনো নেই, তার জন্য ওই প্রশ্নটাই ওঠে না —
                     * কন্ট্রোল প্যানেলে ১৮টা অর্থহীন সুইচ বসত, আর
                     * আসলগুলো তার ভিড়ে হারাত। মডিউলটাই দরকার না হলে
                     * পুরো মডিউলের সুইচ আছে।
                     */
                    if ($item['planned'] ?? false) {
                        continue;
                    }
                    // ⓘ abos-64 (fc20) — ধার করা সারি (`from`), যার রুট ধার দেওয়া মডিউলের নিজের মেনুতেও আছে: সুইচ একটাই, ওখানে
                    //   (একই চাবি — একটা বন্ধ করলে দরজাই বন্ধ, দুই জায়গায় দুই সুইচ দেখালে একটা অন্যটাকে উল্টে দিত)
                    if (isset($item['from']) && $this->listedByItsOwner((string) $item['from'], (string) $item['route'])) {
                        continue;
                    }

                    $rows[] = [
                        'label' => (string) $item['label'],
                        'route' => (string) $item['route'],
                        'key' => $this->forItem($item),
                    ];
                }

                if ($rows === []) {
                    continue;
                }

                $groups[] = [
                    'name' => (string) $group,
                    'key' => $this->forGroup($module->code, (string) $group),
                    'items' => $rows,
                ];
            }

            if ($groups === []) {
                continue;
            }

            $out[] = [
                'code' => $module->code,
                'label' => $module->label(),
                'key' => $this->forModule($module->code),

                /*
                 * ⭐ কিছু মডিউল বন্ধ করা যায় না — ২৪ সেপ্টেম্বর ২০২৬।
                 *
                 * ⓘ মডিউলটা নিজে বলে ([[ModuleDefinition::$essential]]),
                 * তাই কোরে কোনো মডিউলের নাম লেখা নেই (§১৯.৭)।
                 *
                 * ⚠️ সারিটা তবু তালিকায় **থাকে**: ভিতরের পর্দাগুলোর
                 * সুইচ ওখান থেকেই আসে। ⛔ গোটা সারিটা বাদ দিলে
                 * প্রশাসনের একটা পর্দাও আর বন্ধ করা যেত না।
                 */
                'essential' => $module->essential,
                'groups' => $groups,
            ];
        }

        return $out;
    }

    /**
     * মডিউলটা এই কোম্পানিতে আর এই শাখায় চালু কি না — কোম্পানির সুইচ আগে, তারপর শাখার সারি।
     *
     * ── ⛔ কেন এখানে, এক জায়গায় (ec, Core লাইন-নিরীক্ষা, ১৫ অক্টোবর ২০২৬) ──
     * নিয়মটা ছিল কেবল [[MenuBuilder]]-এর ভিতরে। হোমের ঘর আর "সাম্প্রতিক
     * ঘটনা" ([[DashboardRegistry]], [[ActivityRegistry]]) মডিউলের সুইচ
     * দেখতই না: HR বন্ধ করা কোম্পানির হোমে "আজ উপস্থিত ০ / ৫", আর ক্লিকে
     * ৪০৪। একই প্রশ্নের দুই উত্তর হলে একদিন আবার আলাদা হত, তাই উত্তরটা এখানে।
     *
     * @param  list<string>|null  $switchedOff  এই শাখায় বন্ধ মডিউলগুলো — null হলে এখনই পড়া হয়
     */
    public function moduleIsOn(SettingsService $settings, ModuleDefinition $module, ?array $switchedOff = null): bool
    {
        /*
         * ⭐ অপরিহার্য মডিউল সবসময় চালু — দরজার নিয়মটাই ([[RefuseSwitchedOffScreens]]), ec, Core লাইন-নিরীক্ষা, ১৫ অক্টোবর ২০২৬।
         *
         * ⛔ আগে মেনু কোম্পানির সুইচ আর শাখার সারি দুইটাই পড়ত, দরজা কোনোটাই নয়: ডাটাবেসে বসে থাকা একটা পুরনো
         * `system_admin.enabled = 0` গোটা প্রশাসনের মেনু লুকিয়ে দিত, অথচ দরজা খোলা — আর কন্ট্রোল প্যানেলে ফেরার পথ মেনুতে নেই।
         */
        if ($module->essential) {
            return true;
        }

        // ⭐ লাইসেন্সে না থাকলে কোম্পানির সুইচ যাই বলুক বন্ধ — "শুধু সেলস ইন্টেলিজেন্স" সংস্করণ ([[LicensedModules]], ৫ ডিসেম্বর ২০২৬)
        if (! app(LicensedModules::class)->covers($module->code)) {
            return false;
        }

        if (! (bool) $settings->get($this->forModule($module->code), true)) {
            return false;
        }

        $switchedOff ??= BranchModule::switchedOffIn(CompanyContext::branchId());

        return ! in_array($module->code, $switchedOff, true);
    }

    /**
     * এই মডিউলের এই সারিটা কি চালু — তিনটা স্তরই দেখে।
     *
     * ── কেন উপরের স্তর নিচেরটাকে হারায় ──────────────────────────────
     * মডিউল বন্ধ থাকলে তার ভেতরের সারি চালু থাকার কোনো মানে নেই। উল্টো
     * নিয়ম করলে "মডিউলটা বন্ধ করেছি, তবু পর্দাটা খোলে" — আর তখন
     * মডিউলের সুইচটাই মিথ্যা।
     *
     * @param  array<string, mixed>  $item
     */
    public function itemIsOn(SettingsService $settings, ModuleDefinition $module, string $group, array $item): bool
    {
        // ⓘ অপরিহার্য মডিউলের সুইচ পড়াই হয় না — দরজার নিয়মটাই ([[moduleIsOn()]]; ec, Core লাইন-নিরীক্ষা, ১৫ অক্টোবর ২০২৬)
        if (! $module->essential && (! $settings->get($this->forModule($module->code), true) || ! app(LicensedModules::class)->covers($module->code))) {
            return false;
        }

        if (! $settings->get($this->forGroup($module->code, $group), true)) {
            return false;
        }

        /*
         * ⭐ সারিটা অন্য মডিউলের পর্দায় নিয়ে গেলে **ঐ** মডিউলের সুইচও — ২৪ সেপ্টেম্বর ২০২৬।
         *
         * ── ⛔ দুইটা উত্তর আলাদা হয়ে যাচ্ছিল ─────────────────────────
         * মেনু আঁকার সময় দেখা হত **যে মডিউলের তালিকায় সারিটা আছে**
         * তার সুইচ, আর দরজায় ([[RefuseSwitchedOffScreens::switchFor()]])
         * দেখা হয় **রুটের নাম যে মডিউলের** তার সুইচ।
         *
         * ⚠️ একই মডিউলের সারিতে দুইটা এক, তাই ফাঁকটা এতদিন দেখা যায়নি।
         * ⛔ কিন্তু মজুদের তালিকায় ক্রয়ের একটা পর্দার সারি বসানোর দিন
         * (মালিকের সীমানার টেবিল — গ্রহণ Inventory-র) দুইটা আলাদা হয়ে
         * যেত: ক্রয় বন্ধ করলে সারিটা **দেখা যেত**, আর ক্লিকে ৪০৪।
         *
         * ⓘ এটাই সেই পুরনো রোগের উল্টো রূপ — *"সুইচটা ছিল আড়াল, বাধা
         * নয়"*। এবার আড়াল নয়, কেবল বাধা; দুইটাই একই ভুল।
         *
         * ⚠️ অপরিহার্য মডিউলের সুইচ পড়াই হয় না — দরজার নিয়মটাই এখানেও,
         * নাহলে ডাটাবেজে বসে থাকা একটা পুরনো `false` সারিটা লুকিয়ে দিত
         * আর খোলার কোনো পথ থাকত না।
         */
        $host = $this->moduleOfRoute((string) ($item['route'] ?? ''));

        /*
         * ⭐ ধার দেওয়া সারি (`'from'`) ঘর-মালিকের সুইচে নেভে না — মডিউল একে অপরের উপর নির্ভর নয় (মালিক, ২২ ডিসেম্বর ২০২৬,
         *   সিদ্ধান্ত ৩: "ভিতরের সব ইঞ্জিন সবসময় চালু")। ⓘ কোম্পানি সেলস বন্ধ রাখলেও রিটেইলের "কাউন্টার খুলুন", সেলুন কাউন্টার,
         *   রেস্টুরেন্টের ধার করা সারি চলে — সেলসের **নিজের** মেনু আর পর্দা বন্ধ। দরজাও একই কথা বলে
         *   ([[RefuseSwitchedOffScreens::switchFor()]] → `lentByAModuleThatIsOn()`)। লাইসেন্সের ধার আগে থেকেই এভাবে (নিচে)।
         */
        // ⓘ কেবল যে ধার-সারি নিজের দরজা খোলে ('opens') — অন্য ধার-সারির ঠিকানা দরজায় ৪০৪, তাই মেনুতেও নয় (rt22g: Managio-র QC)
        if ($host !== null && $host !== $module->code && ! (isset($item['from']) && isset($item['opens']))
            && ! $settings->get($this->forModule($host), true)) {
            return false;
        }

        /*
         * ⓘ একই কথা লাইসেন্সেও (fc20, abos-64): সংস্করণে নেই এমন মডিউলের পর্দা অন্যের মেনুতে বসলে দরজা ৪০৪ দেয়
         * (শুধু SI সংস্করণে সিস্টেম অ্যাডমিনের "নম্বর সিরিজ" → master_data) — তাই সারিটাও তখন দেখায় না। ⚠️ ধার দেওয়া
         * অতিথি সারি দরজা খোলা রাখে ([[RefuseSwitchedOffScreens::refuses()]]), তাই শেষ কথা দরজার নিজের উত্তর।
         */
        if ($host !== null && $host !== $module->code
            && ! app(\App\Core\Licence\LicensedModules::class)->covers($host)
            && app(\App\Http\Middleware\RefuseSwitchedOffScreens::class)->refuses((string) $item['route'], (array) ($item['route_params'] ?? []))) {
            return false;
        }

        /*
         * ⭐ উল্টো সুইচ — `hidden_when`: সুইচ **চালু** হলে সারিটা মেনু থেকে সরে (৪ অক্টোবর ২০২৬, DO বিক্রয় আদেশে মেশানো)।
         *
         * ⓘ `setting` বলে "চালু হলে দেখাও", আর দরজাও সেটা মানে ([[RefuseSwitchedOffScreens]]) — বন্ধ সারির ঠিকানা ৪০৪।
         * ⚠️ এটা কেবল মেনুর, দরজার নয়: নতুন ধারা চালু হলে DO-র ভাঁজ সরে, অথচ খোলা DO নিজের নম্বরে শেষ হয় আর তাদের পুরনো
         * লিংক খুলতেই হবে। তাই পাতা খোলা থাকে, কেবল নতুন কেউ মেনু থেকে সেখানে যায় না।
         */
        if (isset($item['hidden_when']) && (bool) $settings->get((string) $item['hidden_when'], false)) {
            return false;
        }

        /*
         * ⭐ `needs_module` — সারিটা অন্য মডিউলের তথ্যে চলে (যেমন বিউটির "রোস্টার বনাম হাজিরা" HR-এর হাজিরা পড়ে), অথচ রুট নিজের
         *   মডিউলের: ঐ মডিউল বন্ধ, লাইসেন্সে নেই বা এই শাখায় বন্ধ হলে সারিটা মেনু থেকে সরে (CO, ১৯ ডিসেম্বর ২০২৬)।
         * ⓘ কেবল মেনুর — দরজা নিজে নিজের মডিউল দেখে (পাতা নিজেই ৪০৪ দেয়)। না দিলে আচরণ আগের মতোই; অচেনা কোড মানে মডিউলটা নেই।
         */
        if (isset($item['needs_module'])) {
            $needed = $this->registry->get((string) $item['needs_module']);
            if ($needed === null || ! $this->moduleIsOn($settings, $needed)) {
                return false;
            }
        }

        // ⭐ সারির পাশের শর্ত — দরজাও একই কথা বলে ([[RefuseSwitchedOffScreens::offKeyUnlessOneIsOn()]])
        if (isset($item['needs_setting']) && ! (bool) $settings->get((string) $item['needs_setting'], true)) {
            return false;
        }

        return (bool) $settings->get($this->forItem($item), true);
    }

    /**
     * রুটের নামটা কোন মডিউলের — কোরে কোনো মডিউলের নাম নেই (§১৯.৭)।
     *
     * ⓘ কোরের ভাগ করা রুটে (`module.dashboard` — বারোটা মডিউলের একটাই
     * কন্ট্রোলার) উপসর্গটা `module.`, যা কোনো মডিউলেরই নয়। ⚠️ তখন
     * `null` ফেরে, আর উপরের শর্তটা চুপ করে থাকে — অর্থাৎ আচরণটা
     * ২৪ সেপ্টেম্বরের আগের মতোই।
     */
    private function moduleOfRoute(string $route): ?string
    {
        foreach ($this->registry->all() as $module) {
            if ($module->essential) {
                continue;
            }

            if (str_starts_with($route, $module->code.'.')) {
                return $module->code;
            }
        }

        return null;
    }
}
