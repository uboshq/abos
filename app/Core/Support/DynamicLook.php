<?php

declare(strict_types=1);

namespace App\Core\Support;

/**
 * "Dynamic" রূপ চালু কি না — শেলের যে কয়েকটা জায়গা এই রূপে অন্য markup আঁকে, তারা এই একটা প্রশ্নই করে।
 *
 * ⭐ মালিক, ১৯ নভেম্বর ২০২৬ ("ok final"): Dynamic রূপ একটা পরিচিত অফিস-ERP-র (Business Central) চেহারা হুবহু নেবে —
 * কালো অ্যাপ-বার, তার নিচে কোম্পানির নাম আর আড়াআড়ি মেনু, বাঁয়ে কোনো রেল নেই, হোমে "রোল সেন্টার"।
 *
 * ⓘ প্রশ্নটা লেআউটের `data-ui` যেভাবে ঠিক হয় হুবহু সেভাবেই ([[LookRegistry::lookFor()]] + [[LookPreview::orChosen()]]) —
 * তাই যে পাতায় স্টাইলশিট `[data-ui='dynamic']` ধরে, সেই পাতাতেই এই markup-ও আসে; দুইটা কখনো আলাদা কথা বলে না।
 *
 * ⛔ এটা কেবল **আঁকা** বদলায়। অনুমতি, মেনুর সারি, ঠিকানা — সব আগের [[\App\Core\Services\MenuBuilder]] থেকেই।
 */
final class DynamicLook
{
    public const KEY = 'dynamic';

    public static function on(): bool
    {
        return LookRegistry::lookFor(LookPreview::orChosen(auth()->user()?->ui)) === self::KEY;
    }

    /**
     * হোমের নিচের টিয়া লিংকের সারি — বেশি খোলা পাতাগুলো, এই ক্রমে।
     *
     * ⓘ কেবল রুটের নাম; লেবেল, ঠিকানা আর অনুমতি মেনু থেকে আসে — মেনুতে যা নেই (চাবি নেই, মডিউল বন্ধ) তা এখানেও নেই।
     *
     * @var list<string>
     */
    // ⭐ ১ ডিসেম্বর ২০২৬ — BC-র Role Center ছবির লিংকের সারি, ঠিক এই ক্রমে: "Chart of Accounts · Bank Accounts · Customers · Vendors ·
    //   Incoming Documents · Purchase Invoices · Budgets" (MODULES.md)। ⓘ ABOS-এ আলাদা "Bank Accounts" তালিকা নেই (ব্যাংক হিসাব তালিকার
    //   ভিতরে) — তাই ওটা নেই, বানানো হয়নি।
    public const LINKS = [
        'accounts.coa.index',
        'customer.index',
        'supplier.index',
        'documents.index',
        'purchase.bill.index',
        'finance.budget.index',
    ];

    /**
     * হোমের "Actions" — শুরু করার কাজ (＋) আর যাওয়ার পাতা (›), দুইটাই মেনুর সারি থেকে।
     *
     * @var list<string>
     */
    public const START = [
        'sales.order.create',
        'sales.direct.create',
        'sales.quotation.create',
        'purchase.direct.create',
        'sales.claim.request.create',
    ];

    /** @var list<string> */
    public const GO = [
        'accounts.voucher.index',
        'accounts.daybook',
        'accounts.control.month_end',
    ];

    /**
     * মেনুর সব সারি, রুটের নাম ধরে — যাদের ঠিকানা আছে কেবল তারা।
     *
     * @param  array<int, array<string, mixed>>  $menu
     * @return array<string, array<string, mixed>>
     */
    public static function itemsByRoute(array $menu): array
    {
        $byRoute = [];

        foreach ($menu as $module) {
            foreach ($module['groups'] ?? [] as $items) {
                foreach ($items as $item) {
                    $route = (string) ($item['route'] ?? '');
                    if ($route !== '' && ($item['url'] ?? null) && ! isset($byRoute[$route])) {
                        $byRoute[$route] = $item;
                    }
                }
            }
        }

        return $byRoute;
    }

    /**
     * কয়েকটা রুটের সারি, ঠিক এই ক্রমে — মেনুতে যেটা নেই সেটা বাদ।
     *
     * @param  array<int, array<string, mixed>>  $menu
     * @param  list<string>  $routes
     * @return list<array<string, mixed>>
     */
    public static function pick(array $menu, array $routes): array
    {
        $byRoute = self::itemsByRoute($menu);

        return array_values(array_filter(array_map(fn (string $r) => $byRoute[$r] ?? null, $routes)));
    }

    /*
     * ⭐ Business Central-এর মেনু — মালিক, ১ ডিসেম্বর ২০২৬ (abos-20-এর মাধ্যমে): "ডাইনামিক 365 এর প্রতিটা মেনু যেরকম আছে, মডিউল গুলা
     * যেভাবে সাজানো … এটা 100% সেই রকম"। Microsoft-এর নিজের Role Center ছবির সারি, ঠিক এই ক্রমে:
     * "Finance ⌄ · Journals ⌄ · Cash Management ⌄ · Cost Accounting ⌄ · Fixed Assets ⌄ · Posted Documents ⌄ | All Reports | ≡"
     * (`NEXUS ERP/design-references/looks/d365-business-central/MODULES.md`)। ⓘ সারিগুলো ABOS-এর নিজের মেনু থেকে (একই অনুমতি) —
     * যে মেনুতে একটাও পাতা নেই, BC-র মতোই সেটা দেখায় না (যেমন Cost Accounting)। বাকি সব পাতা ≡ Role Explorer-এ, BC-র এলাকা ধরে।
     */

    /** @var list<string> Journals — ABOS-এর ভাউচারের পাতা */
    public const BC_JOURNALS = ['accounts.voucher.index', 'accounts.voucher.list'];

    /** @var list<string> Cash Management — নগদ, ব্যাংক, চেক, মিলকরণ, জমা, নগদের পূর্বাভাস */
    public const BC_CASH = [
        'accounts.till.index', 'accounts.custody', 'accounts.transfer.index', 'accounts.count.index', 'accounts.daybook',
        'accounts.cheque.index', 'accounts.cheque.print.log', 'accounts.cheque.print.free', 'accounts.cheque.print.setup',
        'accounts.reconciliation.index', 'finance.deposit.index', 'finance.deposit_kind.index', 'finance.forecast.cash',
    ];

    /** @var list<string> Posted Documents — পাকা কাগজের তালিকা */
    public const BC_POSTED = [
        'sales.invoice.index', 'purchase.bill.index', 'purchase.return.index', 'sales.return.index',
        'accounts.note.cn.index', 'accounts.note.cdn.index', 'accounts.note.dn.index',
    ];

    /** @var array<string, string> ABOS মডিউল → BC-র এলাকা (Role Explorer-এর মাথা; MODULES.md) */
    public const BC_AREAS = [
        'accounts' => 'finance', 'finance' => 'finance', 'fixed_assets' => 'finance', 'credit_control' => 'finance', 'documents' => 'finance',
        'customer' => 'sales', 'sales' => 'sales', 'promotion' => 'sales', 'sales_intel' => 'sales',
        'supplier' => 'purchasing', 'purchase' => 'purchasing',
        'inventory' => 'warehouse',
        'approval' => 'approvals',
        'master_data' => 'admin', 'system_admin' => 'admin', 'backup' => 'admin', 'governance' => 'admin',
    ];

    /** @var list<string> Role Explorer-এ এলাকার ক্রম — BC-র নিজের ক্রম, শেষে ABOS-এর যেগুলোর BC-তে জায়গা নেই */
    public const BC_AREA_ORDER = ['finance', 'sales', 'purchasing', 'warehouse', 'approvals', 'admin', 'other'];

    /**
     * BC-র উপরের মেনুগুলো — প্রতিটায় `label` আর ABOS-এর মডিউলের নামে ভাগ করা সারি; খালিগুলো বাদ।
     *
     * @param  array<int, array<string, mixed>>  $menu
     * @return list<array{key: string, label: string, groups: array<string, list<array<string, mixed>>>}>
     */
    public static function bcMenus(array $menu): array
    {
        $out = ['finance' => [], 'journals' => [], 'cash' => [], 'cost' => [], 'fixed_assets' => [], 'posted' => []];

        foreach ($menu as $module) {
            foreach ($module['groups'] ?? [] as $items) {
                foreach ($items as $item) {
                    $route = (string) ($item['route'] ?? '');
                    if ($route === '' || $route === 'module.dashboard') {
                        continue;
                    }
                    $key = match (true) {
                        in_array($route, self::BC_JOURNALS, true) => 'journals',
                        in_array($route, self::BC_CASH, true) => 'cash',
                        in_array($route, self::BC_POSTED, true) => 'posted',
                        $module['code'] === 'fixed_assets' || str_starts_with($route, 'accounts.asset.') => 'fixed_assets',
                        in_array($module['code'], ['accounts', 'finance'], true) => 'finance',
                        default => null,
                    };
                    if ($key !== null) {
                        $out[$key][$module['label']][] = $item;
                    }
                }
            }
        }

        $labels = ['finance' => 'bc_finance', 'journals' => 'bc_journals', 'cash' => 'bc_cash', 'cost' => 'bc_cost', 'fixed_assets' => 'bc_fixed_assets', 'posted' => 'bc_posted'];

        return array_values(array_filter(array_map(
            fn (string $key) => $out[$key] === [] ? null : ['key' => $key, 'label' => __('dynamic.'.$labels[$key]), 'groups' => $out[$key]],
            array_keys($out),
        )));
    }

    /**
     * Role Explorer (≡) — সব পাতা BC-র এলাকা ধরে; `$reportsOnly` হলে কেবল রিপোর্টের দল ("All Reports")।
     *
     * @param  array<int, array<string, mixed>>  $menu
     * @return list<array{label: string, modules: list<array{label: string, items: list<array<string, mixed>>}>}>
     */
    public static function bcAreas(array $menu, bool $reportsOnly = false): array
    {
        $areas = [];

        foreach ($menu as $module) {
            $items = [];
            foreach ($module['groups'] ?? [] as $group => $groupItems) {
                if ($reportsOnly && $group !== 'reports') {
                    continue;
                }
                foreach ($groupItems as $item) {
                    $items[] = $item;
                }
            }
            if ($items !== []) {
                $areas[self::BC_AREAS[$module['code']] ?? 'other'][] = ['label' => $module['label'], 'items' => $items];
            }
        }

        return array_values(array_filter(array_map(
            fn (string $key) => isset($areas[$key]) ? ['label' => __('dynamic.area_'.$key), 'modules' => $areas[$key]] : null,
            self::BC_AREA_ORDER,
        )));
    }
}
