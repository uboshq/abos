<?php

declare(strict_types=1);

namespace App\Core\Support;

/**
 * ⭐ "Apps" রূপ (Odoo 17 Enterprise) চালু কি না — হোমের অ্যাপের মেনু ([[shell.apps.home-menu]]) এটা দেখে আঁকা হয়।
 *
 * ⓘ প্রিভিউ আর নিজের বানানো রূপও তার মূল রূপ ধরে ([[LookRegistry::lookFor()]]) — [[DynamicLook::on()]]-এর একই নিয়ম।
 */
final class OdooLook
{
    public const KEY = 'apps';

    public static function on(): bool
    {
        return LookRegistry::lookFor(LookPreview::orChosen(auth()->user()?->ui)) === self::KEY;
    }

    /*
     * ⭐ Odoo 17-এর অ্যাপ আর অ্যাপের মেনু — মালিক, ১ ডিসেম্বর ২০২৬ (abos-20-এর মাধ্যমে): "মডিউল গুলা যেভাবে সাজানো … 100% সেই রকম"।
     * প্রমাণ Odoo-র নিজের 17.0 ডকস (`:menuselection:` পথ): Sales › Orders · To Invoice · Products · Reporting · Configuration;
     * Accounting › Customers · Vendors · Accounting · Reporting · Configuration; Inventory › Overview · Operations · Products · Reporting ·
     * Configuration; Purchase › Orders · Products · Reporting · Configuration; Employees › Employees · Departments · Reporting ·
     * Configuration (`NEXUS ERP/design-references/looks/odoo-17/MODULES.md`)। ⓘ সারিগুলো ABOS-এর নিজের মেনু থেকে, একই অনুমতিতে।
     */

    /** @var array<string, string> ABOS মডিউল → Odoo-র অ্যাপ */
    public const APP_OF = [
        'sales' => 'sales', 'customer' => 'sales', 'promotion' => 'sales', 'sales_intel' => 'sales',
        'accounts' => 'accounting', 'finance' => 'accounting', 'fixed_assets' => 'accounting', 'credit_control' => 'accounting',
        'purchase' => 'purchase', 'supplier' => 'purchase', 'inventory' => 'inventory', 'hr' => 'employees',
        'approval' => 'approvals', 'documents' => 'documents', 'mail' => 'discuss', 'notification' => 'discuss', 'assistant' => 'discuss',
        'executive' => 'dashboards', 'master_data' => 'settings', 'system_admin' => 'settings', 'backup' => 'settings', 'governance' => 'settings',
    ];

    /** @var list<string> হোমের অ্যাপের ক্রম — Odoo-র Home Menu-র মতো, কাজের অ্যাপ আগে, Settings শেষে */
    public const APP_ORDER = ['discuss', 'dashboards', 'sales', 'accounting', 'purchase', 'inventory', 'employees', 'approvals', 'documents', 'settings'];

    /** @var array<string, list<string>> প্রতিটা অ্যাপের মেনু, Odoo-র ক্রমে (চাবি = lang `odoo.menu_*`) */
    public const MENUS = [
        'sales' => ['orders', 'to_invoice', 'products', 'reporting', 'configuration'],
        'accounting' => ['dashboard', 'customers', 'vendors', 'accounting', 'reporting', 'configuration'],
        'purchase' => ['orders', 'products', 'reporting', 'configuration'],
        'inventory' => ['overview', 'operations', 'products', 'reporting', 'configuration'],
        'employees' => ['employees', 'departments', 'reporting', 'configuration'],
    ];

    /** @var array<string, string> পাতা ধরে আলাদা মেনু (অ্যাপ:মেনু) */
    public const ROUTE_MENU = [
        'sales.invoice.index' => 'sales:to_invoice', 'sales.direct.create' => 'sales:orders',
        'customer.index' => 'sales:orders', 'inventory.product.index' => 'inventory:products',
        'purchase.bill.index' => 'accounting:vendors', 'purchase.return.index' => 'purchase:orders',
        'accounts.note.cn.index' => 'accounting:customers', 'accounts.note.cdn.index' => 'accounting:customers', 'accounts.note.dn.index' => 'accounting:vendors',
        'accounts.coa.index' => 'accounting:configuration', 'accounts.voucher.index' => 'accounting:accounting', 'accounts.voucher.list' => 'accounting:accounting',
    ];

    /**
     * @var array<string, string> ABOS মেনুর গুচ্ছ (`cluster`) → Odoo-র অ্যাপ:মেনু — Odoo-তে দাম Sales › Products-এ (Pricelists),
     *                            ডেলিভারি/চালান/গেট পাস Inventory › Operations-এ (Deliveries), বিল Sales › To Invoice-এ।
     */
    public const CLUSTER_MENU = [
        'pricing' => 'sales:products', 'delivery_processing' => 'inventory:operations', 'billing_documents' => 'sales:to_invoice',
        'quotations' => 'sales:orders', 'sales_orders' => 'sales:orders', 'direct_sale' => 'sales:orders',
    ];

    /**
     * ABOS-এর দলের চাবি → এই অ্যাপের কোন মেনু (Odoo-তে "dashboard" মানে অ্যাপের প্রথম পাতা, "master" মানে বিষয়ের তালিকা)।
     */
    private static function menuFor(string $app, string $group, string $abosModule): string
    {
        $menus = self::MENUS[$app] ?? [];
        if ($menus === []) {
            return '';
        }

        return match ($group) {
            'reports' => 'reporting',
            'settings' => 'configuration',
            'dashboard' => match ($app) { 'inventory' => 'overview', 'accounting' => 'dashboard', default => 'reporting' },
            'master' => match ($app) {
                'sales' => 'orders', 'purchase' => 'orders', 'inventory' => 'products', 'employees' => 'employees',
                'accounting' => $abosModule === 'credit_control' ? 'customers' : 'configuration',
                default => $menus[0],
            },
            default => match ($app) {
                'sales' => 'orders', 'purchase' => 'orders', 'inventory' => 'operations', 'employees' => 'employees',
                'accounting' => $abosModule === 'credit_control' ? 'customers' : 'accounting',
                default => $menus[0],
            },
        };
    }

    /**
     * Odoo-র অ্যাপগুলো — `key`, `label`, প্রথম ঠিকানা, `menus` (মেনুর নাম => সারি; মেনু ছাড়া অ্যাপে এক দল)।
     *
     * @param  array<int, array<string, mixed>>  $menu
     * @return list<array{key: string, label: string, icon: string, code: string, url: ?string, active: bool, menus: array<string, list<array<string, mixed>>>}>
     */
    public static function apps(array $menu): array
    {
        $apps = [];

        foreach ($menu as $module) {
            $app = self::APP_OF[$module['code']] ?? 'settings';
            $apps[$app]['icon'] ??= $module['icon'];
            $apps[$app]['code'] ??= $module['code'];
            foreach ($module['groups'] ?? [] as $group => $items) {
                foreach ($items as $item) {
                    $route = (string) ($item['route'] ?? '');
                    $cluster = (string) ($item['cluster'] ?? '');
                    [$a, $m] = match (true) {
                        isset(self::ROUTE_MENU[$route]) => explode(':', self::ROUTE_MENU[$route]),
                        $group !== 'reports' && $group !== 'settings' && isset(self::CLUSTER_MENU[$cluster]) => explode(':', self::CLUSTER_MENU[$cluster]),
                        default => [$app, self::menuFor($app, (string) $group, $module['code'])],
                    };
                    if ($a !== $app && ! isset($apps[$a])) {
                        $apps[$a] = ['icon' => $module['icon'], 'code' => $module['code']];
                    }
                    $title = $m === '' ? $module['label'] : __('odoo.menu_'.$m);
                    // ⓘ মেনুর ভিতরে ভাগের মাথা (Odoo-র `dropdown-header`, যেমন Sales › Configuration-এ "Sales Orders") = ABOS-এর গুচ্ছ
                    //   (উদ্ধৃতি, অর্ডার …), গুচ্ছ না থাকলে দলের নাম (লেনদেন, মাস্টার …) — `section` চাবিটা ABOS-এর নিজের, তাই আলাদা চাবি
                    $headKey = 'core.menu.'.($cluster !== '' ? $cluster : (string) $group);
                    $item['odoo_head'] = \Illuminate\Support\Facades\Lang::has($headKey) ? __($headKey) : $module['label'];
                    $apps[$a]['menus'][$title][] = $item;
                }
            }
        }

        $out = [];
        foreach (self::APP_ORDER as $key) {
            if (empty($apps[$key]['menus'])) {
                continue;
            }
            $menus = $apps[$key]['menus'];
            // ⓘ Odoo-র মেনুর ক্রম; মেনু ছাড়া অ্যাপে (Discuss, Settings…) ABOS-এর মডিউলের নামেই
            $order = array_map(fn ($m) => __('odoo.menu_'.$m), self::MENUS[$key] ?? []);
            uksort($menus, fn ($x, $y) => (array_search($x, $order, true) === false ? 99 : array_search($x, $order, true)) <=> (array_search($y, $order, true) === false ? 99 : array_search($y, $order, true)));
            $first = collect($menus)->flatten(1)->firstWhere('url', '!==', null);
            $out[] = [
                'key' => $key, 'label' => __('odoo.app_'.$key), 'icon' => $apps[$key]['icon'], 'code' => $apps[$key]['code'],
                'url' => $first['url'] ?? null, 'active' => collect($menus)->flatten(1)->contains('active', true), 'menus' => $menus,
            ];
        }

        return $out;
    }
}
