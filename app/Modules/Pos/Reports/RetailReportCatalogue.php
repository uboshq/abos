<?php

declare(strict_types=1);

namespace App\Modules\Pos\Reports;

use Illuminate\Support\Facades\Route;

/**
 * ⭐ রিটেইল রিপোর্টের তালিকা — মালিক, ১২ ডিসেম্বর ২০২৬ (নমুনা ২, পর্দা ৫: "রিপোর্টের জন্য … পৃথিবীতে যত টাইপের রিপোর্ট আছে সব")।
 *
 * দোকানের চোখে ১২ ভাগ। প্রতিটা সারি হয় **আগে থেকে তৈরি** রিপোর্ট (রুট + slug), নয়তো **আসছে** (কেবল নাম)।
 * ⛔ তৈরি সারির নাম, চাবি আর সুইচ এখানে লেখা নয় — ব্যবহারকারীর নিজের মেনু ([[MenuBuilder::forUser()]]) থেকে ঠিকানা মিলিয়ে নেওয়া হয়,
 *   তাই সাইডবার যা দেখায় না, এখানেও দেখায় না (চাবি নেই, মডিউল বন্ধ); রিপোর্ট সেন্টারের একই নীতি ([[ReportCenterController]])।
 * ⓘ "আসছে" সারি সবাই দেখেন না — কেবল যাঁর রিপোর্ট সেন্টারে মালিকের তালিকা দেখার অধিকার আছে (মালিক/অ্যাডমিন), পরিকল্পনা বলে।
 */
final class RetailReportCatalogue
{
    /**
     * ভাগ => সারি; সারি = [রুট, slug|null] (তৈরি) বা ['plan' => চাবি] (আসছে)।
     *
     * @var array<string, list<array{0?: string, 1?: ?string, plan?: string}>>
     */
    public const GROUPS = [
        'sales' => [
            ['sales.report.show', 'daily-summary'], ['plan' => 'by_hour'], ['sales.report.show', 'by-product'], ['plan' => 'by_category'],
            ['sales.report.show', 'by-brand'], ['sales.report.show', 'by-biller'], ['sales.report.show', 'money-in'],
            ['sales.report.show', 'branch-sales'], ['plan' => 'weekday_hour'], ['sales.report.show', 'monthly'], ['sales.report.show', 'sales-trend'],
            ['sales.report.show', 'register'], ['sales.return.report.show', 'by-reason'], ['plan' => 'voids'], ['sales.report.show', 'scheme-cost'],
            // ⓘ পণ্যের ABC বিক্রির রিপোর্টের চাবিতে খোলে — স্টক ভাগে থাকলে শুধু-বিক্রির কর্মীও স্টক ভাগ দেখতেন
            ['sales.report.show', 'product-abc'],
        ],
        'stock' => [
            ['inventory.report.show', 'stock-summary'], ['inventory.report.show', 'stock-value'], ['inventory.report.show', 'stock-position'],
            ['inventory.report.show', 'stock-alerts'], ['inventory.report.show', 'replenishment'], ['inventory.report.show', 'slow-dead'],
            ['inventory.stock.age', null], ['inventory.report.show', 'expiring'], ['inventory.report.show', 'count-vs-book'],
            ['inventory.report.show', 'stock-by-warehouse'], ['inventory.report.show', 'stock-ledger'],
        ],
        'customers' => [
            ['customer.report.show', 'due-list'], ['customer.report.show', 'ageing'], ['accounts.report.show', 'customer-ledger'],
            ['customer.report.show', 'collection'], ['sales.report.show', 'customers-new'], ['sales.report.show', 'customer-abc'],
            ['plan' => 'rfm'], ['plan' => 'lapsed'], ['plan' => 'points'], ['plan' => 'birthdays'],
        ],
        'profit' => [
            ['sales.margin.report.show', 'margin'], ['plan' => 'profit_by_bill'], ['plan' => 'profit_by_cashier'], ['plan' => 'price_change_effect'],
            ['sales.report.show', 'price-realisation'], ['accounts.report.final.profit_loss', null], ['plan' => 'year_on_year'],
        ],
        'purchase' => [
            ['purchase.report.show', 'register'], ['purchase.report.show', 'by-supplier'], ['purchase.report.show', 'price-history'],
            ['purchase.report.show', 'pending-orders'], ['purchase.report.show', 'uninvoiced'], ['purchase.cost_report.index', null],
        ],
        'serials' => [
            ['inventory.serial.index', null], ['inventory.report.show', 'lot-trace'], ['plan' => 'warranty'], ['plan' => 'exchange_buyback'], ['plan' => 'emi_due'],
        ],
        'cash' => [
            ['sales.shift.index', null], ['sales.report.show', 'deposit-register'], ['accounts.report.show', 'cash-book'],
            ['accounts.report.show', 'bank-book'], ['plan' => 'drawer_difference'], ['plan' => 'card_mfs_match'], ['plan' => 'bangla_qr'],
        ],
        'suppliers' => [
            ['supplier.report.show', 'payable-list'], ['supplier.report.show', 'ageing'], ['supplier.report.show', 'payment-schedule'],
            ['accounts.report.show', 'supplier-ledger'], ['purchase.report.show', 'supplier-performance'],
        ],
        'books' => [
            ['accounts.daybook', null], ['accounts.report.show', 'expense-by-head'], ['accounts.report.show', 'trial-balance'], ['accounts.balance_sheet', null],
        ],
        'staff' => [
            ['sales.report.show', 'by-salesperson'], ['sales.report.show', 'salesperson-productivity'], ['plan' => 'cashier_hours'], ['plan' => 'commission'],
        ],
        'audit' => [
            ['accounts.report.show', 'owner-self-approved'], ['plan' => 'odd_discounts'], ['plan' => 'price_change_history'], ['plan' => 'drawer_opens'],
        ],
        'own' => [
            ['reports.center', null], ['plan' => 'pick_columns'], ['plan' => 'scheduled'],
        ],
    ];

    /**
     * ব্যবহারকারীর জন্য ভাগগুলো — তৈরি সারি তাঁর মেনুতে থাকলে তবেই (নাম মেনুর), আসছে সারি কেবল `$plans` হলে।
     *
     * @param  list<array<string, mixed>>  $menu  [[MenuBuilder::forUser()]]-এর ফল
     * @return list<array{key: string, title: string, items: list<array{label: string, url: ?string}>}>
     */
    public static function forMenu(array $menu, bool $plans, string $search = ''): array
    {
        $byUrl = [];
        foreach ($menu as $module) {
            // ⓘ শুধু-রিপোর্ট-সেন্টারের সারিও ([[MenuBuilder]] `center`) — মেনু থেকে সরলেও তালিকায় থাকে
            foreach (array_merge(array_values($module['groups'] ?? []), array_values($module['center'] ?? [])) as $rows) {
                foreach ($rows as $row) {
                    if (($row['url'] ?? null) !== null) {
                        // ⓘ দুই মডিউলে থাকা সারির ঠিকানায় `_via` লেজ ([[MenuBuilder::keepTheHost()]]) — সেটা ছাড়া মেলানো
                        $byUrl[preg_replace('/[?&]_via=[a-z_]+$/', '', (string) $row['url'])] = (string) $row['label'];
                    }
                }
            }
        }
        // ⓘ রিপোর্ট সেন্টার সব মানুষের পাতা (রুটে চাবি নেই) — মেনুতে না থাকলেও খোলে
        $byUrl[route('reports.center')] ??= (string) __('pos::reports.center');

        $groups = [];
        foreach (self::GROUPS as $key => $rows) {
            $items = [];
            foreach ($rows as $row) {
                if (isset($row['plan'])) {
                    if ($plans) {
                        $items[] = ['label' => (string) __('pos::reports.plan.'.$row['plan']), 'url' => null];
                    }

                    continue;
                }

                [$route, $slug] = [$row[0], $row[1] ?? null];
                if (! Route::has($route)) {
                    continue;
                }
                $url = route($route, $slug === null ? [] : ['slug' => $slug]);
                if (isset($byUrl[$url])) {
                    $items[] = ['label' => $byUrl[$url], 'url' => $url];
                }
            }

            if ($search !== '') {
                $items = array_values(array_filter($items, fn (array $i) => mb_stripos($i['label'], $search) !== false));
            }

            if ($items !== []) {
                $groups[] = ['key' => $key, 'title' => (string) __('pos::reports.group.'.$key), 'items' => $items];
            }
        }

        return $groups;
    }
}
