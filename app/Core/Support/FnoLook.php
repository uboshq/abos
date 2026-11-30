<?php

declare(strict_types=1);

namespace App\Core\Support;

/**
 * ⭐ F&O রূপ (Dynamics 365 Finance and Operations) চালু কি না — হোমের ড্যাশবোর্ড ([[shell.fno.dashboard]]) এটা দেখে আঁকা হয়।
 *
 * ⓘ প্রিভিউ আর নিজের বানানো রূপও তার মূল রূপ ধরে ([[LookRegistry::lookFor()]]) — [[DynamicLook::on()]]-এর একই নিয়ম।
 */
final class FnoLook
{
    public const KEY = 'fno';

    public static function on(): bool
    {
        return LookRegistry::lookFor(LookPreview::orChosen(auth()->user()?->ui)) === self::KEY;
    }

    /*
     * ⭐ F&O-র মডিউল — মালিক, ১ ডিসেম্বর ২০২৬ (abos-20-এর মাধ্যমে): "মডিউল গুলা যেভাবে সাজানো … 100% সেই রকম"। Microsoft-এর নিজের
     * navigation pane-এর ছবি (`navpaneexpanded`): Favorites · Recent · Workspaces · **Modules** — মডিউল ইংরেজি বর্ণক্রমে, প্রতিটায় দল
     * ("Workspaces", বিষয়ের দল, "Inquiries and reports", "Setup")। নাম Microsoft-এর নিজের (ডকসের ফোল্ডার আর ছবি থেকে;
     * `NEXUS ERP/design-references/looks/d365-finance-operations/MODULES.md`)। ⓘ সারিগুলো ABOS-এর নিজের মেনু থেকে, একই অনুমতিতে।
     */

    /** @var array<string, string> ABOS মডিউল → F&O মডিউল (চাবি) */
    public const MODULE_OF = [
        'accounts' => 'general_ledger', 'finance' => 'general_ledger', 'fixed_assets' => 'fixed_assets',
        'credit_control' => 'credit_collections', 'customer' => 'accounts_receivable', 'supplier' => 'accounts_payable',
        'sales' => 'sales_marketing', 'promotion' => 'sales_marketing', 'sales_intel' => 'sales_marketing',
        'purchase' => 'procurement', 'inventory' => 'inventory', 'master_data' => 'product_info', 'hr' => 'human_resources',
        'governance' => 'audit_workbench', 'approval' => 'common', 'documents' => 'org_admin',
        'system_admin' => 'system_admin', 'backup' => 'system_admin',
        'executive' => 'common', 'notification' => 'common', 'mail' => 'common', 'assistant' => 'common',
    ];

    /** @var list<string> পাতা ধরে আলাদা — নগদ ও ব্যাংক */
    public const CASH_BANK = [
        'accounts.till.index', 'accounts.custody', 'accounts.transfer.index', 'accounts.count.index', 'accounts.daybook',
        'accounts.cheque.index', 'accounts.cheque.print.log', 'accounts.cheque.print.free', 'accounts.cheque.print.setup',
        'accounts.reconciliation.index', 'finance.deposit.index', 'finance.deposit_kind.index', 'finance.bank_facility.index',
    ];

    /** @var list<string> পাতা ধরে আলাদা — বাজেটিং */
    public const BUDGETING = ['finance.budget.index', 'finance.forecast.cash'];

    /** @var array<string, string> ABOS-এর দলের চাবি → F&O-র দলের নামের চাবি (বাকিরা ABOS-এর দলের নামেই) */
    public const GROUP_OF = ['dashboard' => 'grp_workspaces', 'reports' => 'grp_inquiries', 'settings' => 'grp_setup'];

    /**
     * F&O-র মডিউলগুলো, Microsoft-এর ক্রমে (ইংরেজি বর্ণক্রম) — প্রতিটায় দল আর সারি; খালি মডিউল বাদ।
     *
     * @param  array<int, array<string, mixed>>  $menu
     * @return list<array{key: string, label: string, groups: array<string, list<array<string, mixed>>>}>
     */
    public static function modules(array $menu): array
    {
        $out = [];

        foreach ($menu as $module) {
            foreach ($module['groups'] ?? [] as $groupKey => $items) {
                foreach ($items as $item) {
                    $route = (string) ($item['route'] ?? '');
                    $target = match (true) {
                        in_array($route, self::CASH_BANK, true) => 'cash_bank',
                        in_array($route, self::BUDGETING, true) => 'budgeting',
                        default => self::MODULE_OF[$module['code']] ?? 'common',
                    };
                    $title = isset(self::GROUP_OF[$groupKey])
                        ? __('fno.'.self::GROUP_OF[$groupKey])
                        : ($module['group_titles'][$groupKey] ?? $module['label']);
                    $out[$target][$title][] = $item;
                }
            }
        }

        $modules = [];
        foreach ($out as $key => $groups) {
            // ⓘ "Workspaces" দল সবার আগে, "Inquiries and reports" আর "Setup" শেষে — F&O-র মডিউলের ভিতরের ক্রম
            uksort($groups, fn ($a, $b) => self::groupRank($a) <=> self::groupRank($b));
            $modules[] = ['key' => $key, 'label' => __('fno.mod_'.$key), 'groups' => $groups, 'sort' => __('fno.mod_'.$key, [], 'en')];
        }
        usort($modules, fn ($a, $b) => strcasecmp($a['sort'], $b['sort']));

        return array_map(fn ($m) => ['key' => $m['key'], 'label' => $m['label'], 'groups' => $m['groups']], $modules);
    }

    private static function groupRank(string $title): int
    {
        return match ($title) {
            __('fno.grp_workspaces') => 0,
            __('fno.grp_inquiries') => 8,
            __('fno.grp_setup') => 9,
            default => 5,
        };
    }
}
