<?php

declare(strict_types=1);

namespace App\Core\Support;

/**
 * ⭐ "Redwood" রূপ (Oracle Fusion Cloud, 25D "Home with Ask Oracle") — Navigator আর হোমের product map এটা দেখে আঁকা হয়।
 *
 * ── কেন (মালিক, ১ ডিসেম্বর ২০২৬, abos-20-এর মাধ্যমে) ─────────────────────────
 * *"মডিউল গুলা যেভাবে সাজানো … 100% সেই রকম"*। Fusion-এ বাঁয়ের রেল নেই: গাঢ় ৪০px হেডারের ≡ (Navigator) খুললে বাঁ দিক থেকে
 * একটা প্যানেল, তাতে দলের মাথা (My Client Groups, Sales, Procurement, Supply Chain Execution, Financials, Tools, Others) আর
 * প্রতিটা দলের নিচে কাজের এলাকা (work area)। হোমে (25D) "Ask Oracle"-এর ঘর আর একই দলগুলো টিল রঙের টালিতে (product map)।
 * প্রমাণ: Oracle-এর নিজের readiness পাতার ছবি (`NEXUS ERP/design-references/looks/oracle-redwood/source/docs-shots`)।
 *
 * ⓘ সারিগুলো ABOS-এর নিজের মেনু থেকে, একই অনুমতিতে — মেনুতে যা নেই তা এখানেও নেই। ABOS-এর প্রতিটা মডিউল একটা work area।
 * ⛔ কেবল `redwood`-এ ([[on()]]); ABOS-এর নিজের তিন রূপে এই ক্লাস ডাকাই হয় না।
 */
final class RedwoodLook
{
    public const KEY = 'redwood';

    /** @var array<string, string> ABOS মডিউল → Fusion Navigator-এর দল */
    public const GROUP_OF = [
        'hr' => 'my_client_groups',
        'sales' => 'sales', 'customer' => 'sales', 'promotion' => 'sales', 'sales_intel' => 'sales',
        'purchase' => 'procurement', 'supplier' => 'procurement',
        'inventory' => 'supply_chain',
        'accounts' => 'financials', 'finance' => 'financials', 'fixed_assets' => 'financials', 'credit_control' => 'financials',
        'executive' => 'tools', 'approval' => 'tools', 'mail' => 'tools', 'notification' => 'tools', 'assistant' => 'tools', 'documents' => 'tools',
        'master_data' => 'others', 'system_admin' => 'others', 'backup' => 'others', 'governance' => 'others',
    ];

    /** @var list<string> Navigator-এর দলের ক্রম — Fusion-এর মতো, Tools আর Others শেষে */
    public const GROUP_ORDER = ['my_client_groups', 'sales', 'procurement', 'supply_chain', 'financials', 'tools', 'others'];

    /** @var list<string> হোমের টালির টিল রং (Oracle-এর 25D ছবি থেকে মাপা, CHECKLIST R2) — দল ধরে পালা করে */
    public const TILE_COLOURS = ['#1c4651', '#2d5a66', '#376a76', '#407986'];

    public static function on(): bool
    {
        return LookRegistry::lookFor(LookPreview::orChosen(auth()->user()?->ui)) === self::KEY;
    }

    /**
     * Navigator-এর দলগুলো — প্রতিটা দলে work area (ABOS মডিউল), প্রতিটা work area-র প্রথম ঠিকানা আর তার সারি।
     *
     * @param  array<int, array<string, mixed>>  $menu
     * @return list<array{key: string, label: string, colour: string, areas: list<array{code: string, label: string, icon: string, url: ?string, active: bool, rows: list<array<string, mixed>>}>}>
     */
    public static function groups(array $menu): array
    {
        $byKey = [];

        foreach ($menu as $module) {
            $code = (string) ($module['code'] ?? '');
            $key = self::GROUP_OF[$code] ?? 'others';
            $rows = collect($module['groups'] ?? [])->flatten(1)->values()->all();
            $first = collect($rows)->first(fn ($r) => ! empty($r['url']) && ! ($r['planned'] ?? false));

            $byKey[$key][] = [
                'code' => $code,
                'label' => (string) ($module['label'] ?? $code),
                'icon' => (string) ($module['icon'] ?? 'layout-grid'),
                'url' => $first['url'] ?? null,
                'active' => collect($rows)->contains('active', true),
                'rows' => $rows,
            ];
        }

        $out = [];
        foreach (self::GROUP_ORDER as $i => $key) {
            if (! empty($byKey[$key])) {
                $out[] = [
                    'key' => $key,
                    'label' => __('redwood.group_'.$key),
                    'colour' => self::TILE_COLOURS[$i % count(self::TILE_COLOURS)],
                    'areas' => $byKey[$key],
                ];
            }
        }

        return $out;
    }

    /** "Ask Oracle"-এর ঘরের ঠিকানা — ABOS-এর কোপাইলটের প্রশ্নের পাতা, চাবি থাকলে; নইলে `null` (ঘরটা আঁকা হয় না) */
    public static function askUrl(): ?string
    {
        foreach (['assistant.ask', 'copilot.ask', 'ask'] as $name) {
            if (\Illuminate\Support\Facades\Route::has($name)) {
                return auth()->user()?->can('assistant.use') ? route($name) : null;
            }
        }

        return null;
    }
}
