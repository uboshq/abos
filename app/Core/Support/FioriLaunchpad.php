<?php

declare(strict_types=1);

namespace App\Core\Support;

use App\Core\Navigation\MenuLook;

/**
 * ⭐ SAP রূপের লঞ্চপ্যাড — Fiori "Spaces and Pages" (Horizon): উপরের পটিতে স্পেস, স্পেস খুললে তার পাতা, পাতায় ভাগ, ভাগে টালি।
 *
 * ── কেন (মালিক, ২০ নভেম্বর ২০২৬) ─────────────────────────────────────────
 * *"SAP-এর ভেতরে Dynamic-এর চেহারা ঢুকে গেছে"* — SAP রূপে মডিউলের নাম চাপলে মেনুর সব সারির লম্বা ড্রপডাউন খুলত; ওটা Business
 * Central-এর ধরন, SAP-এর নয়। আসল Fiori-তে স্পেসের ট্যাব চাপলে **স্পেসের পাতা খোলে** (কোনো সারির তালিকা নয়), আর পাতাটা
 * টালির ভাগে সাজানো। ⓘ তাই এখানে: ট্যাবটা লিংক ([[spaceUrl()]]), পাতাটা মডিউলের ড্যাশবোর্ড — মাথায় মেনুর ভাগ আর টালি
 * ([[sections()]]), নিচে আগের ড্যাশবোর্ড হুবহু।
 *
 * ⛔ কেবল `tiles`-এ ([[on()]]) — অন্য রূপের একটা পিক্সেলও নড়ে না (মালিক, ১৯ নভেম্বর ২০২৬); Dynamic থাকে ১০০% Business Central।
 * ⓘ টালির উৎস বাঁয়ের মেনুর একই ডাটা ([[MenuBuilder]] — অনুমতি, "শীঘ্রই", খোলা যায় না সব সেখানেই ঠিক হয়) আর একই দলের নাম ও
 *   চিহ্ন ([[MenuLook]]) — তাই মেনু যা দেখায় না, টালিও দেখায় না।
 */
final class FioriLaunchpad
{
    public const KEY = 'tiles';

    /*
     * ⭐ S/4HANA-র স্পেস — মালিক, ১ ডিসেম্বর ২০২৬ (abos-20-এর মাধ্যমে): "মডিউল গুলা যেভাবে সাজানো … 100% সেই রকম"।
     * আসল Fiori launchpad-এ স্পেস = কাজের এলাকা (Sales, Sourcing and Procurement, Inventory Management, Finance …), প্রতিটা স্পেসে
     * এক বা একাধিক পাতা; একাধিক পাতা হলে স্পেসের ট্যাবে ⌄ আর পাতার তালিকা (SAP Help: "Spaces and Pages", Horizon)। ABOS-এর
     * প্রতিটা মডিউল একটা পাতা (আগের মতোই [[spaceUrl()]]), আর মডিউলগুলো তাদের কাজের এলাকার স্পেসে
     * (`NEXUS ERP/design-references/looks/sap-fiori-horizon/MODULES.md`)। ⓘ তালিকায় না থাকা মডিউল নিজেই একটা স্পেস।
     */

    /** @var array<string, string> ABOS মডিউল → S/4HANA স্পেস */
    public const SPACE_OF = [
        'sales' => 'sales', 'customer' => 'sales', 'promotion' => 'sales', 'sales_intel' => 'sales',
        'purchase' => 'procurement', 'supplier' => 'procurement', 'inventory' => 'inventory',
        'accounts' => 'finance', 'finance' => 'finance', 'fixed_assets' => 'finance', 'credit_control' => 'finance',
        'hr' => 'hr', 'executive' => 'analytics', 'approval' => 'inbox',
        'mail' => 'communication', 'notification' => 'communication', 'assistant' => 'communication', 'documents' => 'communication',
        'master_data' => 'master_data', 'system_admin' => 'administration', 'backup' => 'administration', 'governance' => 'administration',
    ];

    /** @var list<string> স্পেসের ক্রম — কাজের এলাকা আগে, প্রশাসন শেষে (S/4HANA-র ভূমিকার ক্রমে) */
    public const SPACE_ORDER = ['sales', 'procurement', 'inventory', 'finance', 'hr', 'analytics', 'inbox', 'communication', 'master_data', 'administration'];

    /**
     * শেল বারের নিচের স্পেসের ট্যাব — প্রতিটা স্পেস তার পাতাগুলো (ABOS মডিউল) সহ, মেনুর একই অনুমতিতে।
     *
     * @param  list<array<string, mixed>>  $menu
     * @return list<array{key: string, label: string, active: bool, pages: list<array{code: string, label: string, url: string, active: bool}>}>
     */
    public static function spaces(array $menu, ?string $activeCode = null): array
    {
        $byKey = [];

        foreach ($menu as $module) {
            $code = (string) ($module['code'] ?? '');
            $key = self::SPACE_OF[$code] ?? 'module:'.$code;
            $byKey[$key] ??= [
                'key' => $key,
                'label' => isset(self::SPACE_OF[$code]) ? __('sap.space_'.$key) : (string) $module['label'],
                'active' => false,
                'pages' => [],
            ];
            $here = $activeCode !== null && $code === $activeCode;
            $byKey[$key]['pages'][] = ['code' => $code, 'label' => (string) $module['label'], 'url' => self::spaceUrl($code), 'active' => $here];
            $byKey[$key]['active'] = $byKey[$key]['active'] || $here;
        }

        // ⓘ স্পেসের ভিতরে পাতার ক্রম SPACE_OF-এর ক্রমে (বিক্রয় আগে, তারপর গ্রাহক …) — ট্যাবটা প্রথম পাতায় যায়
        $rank = array_flip(array_keys(self::SPACE_OF));
        foreach ($byKey as &$space) {
            usort($space['pages'], fn (array $x, array $y): int => ($rank[$x['code']] ?? PHP_INT_MAX) <=> ($rank[$y['code']] ?? PHP_INT_MAX));
        }
        unset($space);

        // ⓘ এক পাতার স্পেসের নাম তার পাতারই নাম (Fiori-তে স্পেসের নাম গ্রাহক নিজে ঠিক করেন) — তাতে পটিতে প্রতিটা মডিউলের নাম থাকে
        //   ([[AClonePromisedAShapeAndDrewAnotherTest]]: `modules` রূপের পটিতে সব মডিউল); একাধিক পাতা হলে S/4HANA-র এলাকার নাম
        foreach ($byKey as &$space) {
            if (count($space['pages']) === 1) {
                $space['label'] = $space['pages'][0]['label'];
            }
        }
        unset($space);

        $out = [];
        foreach (self::SPACE_ORDER as $key) {
            if (isset($byKey[$key])) {
                $out[] = $byKey[$key];
                unset($byKey[$key]);
            }
        }

        return array_merge($out, array_values($byKey));
    }

    /**
     * হোমের স্পেস-টালির এক-রঙা চিহ্ন (Lucide) — আসল Fiori-র টালির চিহ্ন এক রঙের, টালির চিহ্নের রঙে (মালিক/সমন্বয়ক, ২০ নভেম্বর ২০২৬)।
     * ⓘ মডিউলের নিজের রঙিন চিহ্ন ABOS-এর রেলের — SAP-এ নয়। তালিকায় না থাকা মডিউল `layout-grid` পায়।
     * ⓘ মডিউলের কোড ধরে তালিকাটা `config/abos.php`-এর `fiori_space_icons`-এ — ডেটা, কোড নয়; কোর মডিউলের নাম হাতে লেখে না
     *   ([[BoundariesTest]], [[TheDealerPaidTheCompanyNotMeTest]]), ঠিক `module_picker`-এর মতো।
     */
    public static function spaceIcon(string $code): string
    {
        $icon = config('abos.fiori_space_icons.'.$code);

        return is_string($icon) && $icon !== '' ? $icon : 'layout-grid';
    }

    /** খোলসের রূপ (স্কিন হলে তার গোড়া) SAP কি না — `layouts/app`-এর `$shellLook`-এর একই নিয়ম */
    public static function on(): bool
    {
        return LookRegistry::lookFor(LookPreview::orChosen(auth()->user()?->ui)) === self::KEY;
    }

    /** স্পেসের পাতার ঠিকানা — মডিউলের ড্যাশবোর্ডের রুট; SAP রূপে প্রতিটা মেনু-মডিউলের পাতা খোলে ([[ModuleDashboardController]]) */
    public static function spaceUrl(string $code): string
    {
        return route('module.dashboard', ['module' => $code]);
    }

    /**
     * মেনু থেকে একটা মডিউল (স্পেস) — ব্যবহারকারীর মেনুতে না থাকলে `null` (অনুমতি নেই, বা মডিউল বন্ধ)।
     *
     * @param  list<array<string, mixed>>  $menu
     * @return array<string, mixed>|null
     */
    public static function space(array $menu, string $code): ?array
    {
        foreach ($menu as $module) {
            if (($module['code'] ?? null) === $code || in_array($code, (array) ($module['codes'] ?? []), true)) {
                return $module;
            }
        }

        return null;
    }

    /**
     * একটা স্পেসের পাতার ভাগ আর টালি — বাঁয়ের মেনুর হুবহু একই ক্রম আর একই দল।
     *
     * ⓘ ক্রম: মডিউল `panel_sections` দিলে সেই ভাগে (সাইডবারের নিয়ম), নইলে মেনুর ক্রমে; শিরোনাম রঙিন মেনুর দলের নাম
     *   (`menu-look.php`-এর `kinds`), দল না থাকলে মেনুর ছয় ভাগের নাম। একই দলের সারি এক ভাগে (প্রতিটা ভাগ একবারই)।
     * ⓘ এই পাতার নিজের সারি (মডিউলের ড্যাশবোর্ড) টালি হয় না — পাতাটা তো ওটাই।
     *
     * @param  array<string, mixed>  $module  [[MenuBuilder::forUser()]]-এর একটা মডিউল
     * @return list<array{key: string, title: string, colour: ?string, items: list<array{label: string, icon: string, url: ?string, planned: bool, active: bool, badge: ?int}>}>
     */
    public static function sections(array $module): array
    {
        $code = (string) ($module['code'] ?? '');
        $rows = [];

        foreach ((array) ($module['groups'] ?? []) as $group => $items) {
            foreach ((array) $items as $item) {
                if (($item['route'] ?? null) === 'module.dashboard' && self::pointsHere($item, $code)) {
                    continue;
                }

                $rows[] = $item + ['group' => (string) $group];
            }
        }

        $panelSections = (array) ($module['panel_sections'] ?? []);

        if ($panelSections !== []) {
            $rank = array_flip($panelSections);
            $keyed = [];

            foreach ($rows as $at => $row) {
                $keyed[] = [$rank[$row['section'] ?? ''] ?? PHP_INT_MAX, $at, $row];
            }

            usort($keyed, fn (array $x, array $y): int => [$x[0], $x[1]] <=> [$y[0], $y[1]]);
            $rows = array_map(fn (array $x): array => $x[2], $keyed);
        }

        $looks = MenuLook::forRows($code, $rows);
        $sections = [];
        // ⓘ একই দলের সারি মেনুতে কয়েক জায়গায় ছড়িয়ে থাকতে পারে ("রিপোর্ট" আর "নিয়ন্ত্রণ" পালা করে) — Fiori-র পাতায় প্রতিটা ভাগ একবারই,
        //   তাই দলের প্রথম দেখার জায়গায় ভাগটা বসে আর পরের সারিগুলো সেখানেই যোগ হয় (ভাগের ভেতরে মেনুর ক্রম অটুট)
        $at = [];

        foreach ($rows as $i => $row) {
            $look = $looks[$i] ?? ['kind' => null, 'name' => null, 'colour' => null, 'icon' => null];

            if ($panelSections !== [] && ($row['section'] ?? null) !== null) {
                $key = 'section:'.$row['section'];
                $title = __($code.'::menu.section_'.$row['section']);
            } elseif ($look['kind'] !== null) {
                $key = 'kind:'.$look['kind'];
                $title = (string) $look['name'];
            } else {
                $key = 'group:'.$row['group'];
                // ⓘ অতিথির দল (`customer:dashboard`) এলে মেনুর নিজের দেওয়া নাম ("গ্রাহক · ড্যাশবোর্ড"), কাঁচা চাবি নয় — SAP-এ
                //   মডিউল আলাদা থাকে বলে এমন দল আসার কথা নয় ([[Ui::keepsModulesApart()]]); এটা কেবল শেষ ভরসা
                $title = $module['group_titles'][$row['group']] ?? __('core.menu.'.$row['group']);
            }

            if (! isset($at[$key])) {
                $at[$key] = count($sections);
                $sections[] = ['key' => $key, 'title' => (string) $title, 'colour' => $look['colour'] ?? null, 'items' => []];
            }

            $icon = $look['icon']
                ?? ($look['kind'] !== null ? (MenuLook::KIND_ICONS[$look['kind']] ?? null) : null)
                ?? 'layout-grid';

            $sections[$at[$key]]['items'][] = [
                'label' => (string) ($row['label'] ?? ''),
                'icon' => (string) $icon,
                'url' => $row['url'] ?? null,
                'planned' => (bool) ($row['planned'] ?? false),
                'active' => (bool) ($row['active'] ?? false),
                'badge' => ($row['planned'] ?? false) ? null : (isset($row['badge']) ? (int) $row['badge'] : null),
            ];
        }

        return $sections;
    }

    /**
     * হোমের লঞ্চপ্যাড — প্রতিটা মডিউল একটা টালি (স্পেসের পাতায় যায়), রেলের ভাগে ভাগে ("অর্থ ও হিসাব", "ব্যবসা" …)।
     *
     * @param  list<array<string, mixed>>  $menu
     * @return list<array{key: string, title: string, items: list<array{code: string, label: string, icon: string, url: string, app_count: int, active: bool}>}>
     */
    public static function home(array $menu): array
    {
        // ⭐ ১ ডিসেম্বর ২০২৬ — হোমের ভাগ = S/4HANA-র স্পেস ([[spaces()]]), প্রতিটা পাতা একটা টালি; আগে ভাগ ছিল ABOS রেলের
        $modules = [];
        foreach ($menu as $module) {
            $modules[(string) $module['code']] = $module;
        }

        $sections = [];

        foreach (self::spaces($menu) as $space) {
            $items = [];

            foreach ($space['pages'] as $page) {
                $module = $modules[$page['code']];
                $apps = 0;

                foreach ((array) ($module['groups'] ?? []) as $rows) {
                    foreach ((array) $rows as $item) {
                        if (! ($item['planned'] ?? false) && ($item['url'] ?? null) !== null) {
                            $apps++;
                        }
                    }
                }

                $items[] = [
                    'code' => $page['code'],
                    'label' => $page['label'],
                    'icon' => self::spaceIcon($page['code']),
                    'url' => $page['url'],
                    'app_count' => $apps,
                    'active' => false,
                ];
            }

            $sections[] = ['key' => $space['key'], 'title' => $space['label'], 'items' => $items];
        }

        return $sections;
    }

    /** @param array<string, mixed> $item */
    private static function pointsHere(array $item, string $code): bool
    {
        $url = $item['url'] ?? null;

        return $url === null || $url === self::spaceUrl($code);
    }
}
