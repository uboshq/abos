<?php

declare(strict_types=1);

namespace Tests\Feature\Core;

use App\Core\Support\CompanyContext;
use App\Models\Company;
use App\Models\User;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * ⭐ মালিক, ২০ নভেম্বর ২০২৬: প্রতিটা মডিউলের ড্যাশবোর্ড খোলে তার ছয় গ্রাফে (দুই সারি, 1920x1080), বাকি সব নিচে, আর
 * "নজরে রাখুন" (সমস্যা কেন্দ্র) একদম শেষে — অর্থ, মজুদ আর বিক্রয় আগেই এভাবে (4e65be794, board-arrange.js)।
 *
 * দাবি:
 *   ক — গ্রাফের বোর্ডের পাতায় (মানবসম্পদ, ক্রয়) "নজরে রাখুন" HTML-এ গ্রাফের বোর্ড, শেষ তালিকা, শেষ চার্ট আর শেষ সূচকের পরে;
 *       জোড়া-সারি নেই, আর আগে যে প্রথম চার্ট জোড়া-সারিতে ছিল সেটা হারায়নি (চার্টের সংখ্যা SAP রূপের সমান);
 *   খ — SAP আর Dynamic রূপে পাতা আগের মতো: "নজরে রাখুন" জোড়া-সারিতে, সূচক আর তালিকার আগে; শেষের ধারক নেই।
 */
final class TheWatchBoxSitsLastUnderTheChartsTest extends TestCase
{
    use RefreshDatabase;

    /**
     * ⛔ নিজের রূপে কেবল মালিকের আদেশে বানানো কার্ড — SAP পাতায় এদের নেই, তুলে আনা নয়। বোর্ড ধরে lang key, তারিখ আর আদেশ/নমুনা।
     *   বোর্ডে বাড়তি কার্ড হয় SAP পাতা থেকে তুলে আনা, নয় এই তালিকায় — দুটোর কোনোটাই না হলে লাল (সমন্বয়ক, ১০ ডিসেম্বর ২০২৬: পথ খ)।
     *   ⓘ নতুন কার্ড বসাতে হলে এখানে তার আদেশসহ এক সারি — আদেশ ছাড়া বানানো কার্ড এই দাবিতেই ধরা পড়ে।
     *
     * @var array<string, list<array{0: string, 1: string, 2: string}>>
     */
    private const OWNER_ORDERED_OWN_CARDS = [
        'purchase' => [
            ['purchase::dashboard.viz_daily', '2026-12-07', 'মালিক, নমুনা dashboards-8-charts (এ মাসে দিন ধরে কেনা)'],
        ],
        'accounts' => [
            ['accounts::dashboard.viz_ie_12', '2026-12-07', 'মালিক, নমুনা dashboards-8-charts (আয় ও ব্যয় ১২ মাস; SAP-এ ৬ মাস)'],
            ['accounts::board.st.pnl', '2026-12-07', 'মালিক, নমুনা dashboards-8-charts (প্রথম পর্দায় বারোটা)'],
            ['accounts::board.g.tree', '2026-12-07', 'মালিক, নমুনা dashboards-8-charts'],
            ['accounts::board.r5.flow', '2026-12-07', 'মালিক, নমুনা dashboards-8-charts'],
            ['accounts::dashboard.viz_exp_vs_last', '2026-12-07', 'মালিক, নমুনা dashboards-8-charts'],
        ],
        // ⓘ স্থায়ী সম্পদের বোর্ড module.dashboard নয় (AssetOverviewController) — তালিকায় রাখা, যাতে আদেশটা এক জায়গায়
        'accounts.assets' => [
            ['accounts::asset_report.viz_by_branch', '2026-12-07', 'মালিক, নমুনা dashboards-8-charts (প্রথম পর্দায় অন্তত আটটা)'],
            ['accounts::asset_report.viz_age', '2026-12-07', 'মালিক, নমুনা dashboards-8-charts'],
            ['accounts::asset_report.viz_used', '2026-12-07', 'মালিক, নমুনা dashboards-8-charts'],
            ['accounts::asset_report.viz_results', '2026-12-07', 'মালিক, নমুনা dashboards-8-charts'],
        ],
        'assistant' => [
            ['assistant::dashboard.speed', '2026-12-07', 'মালিক, নমুনা dashboards-8-charts (প্রথম পর্দায় আটটা)'],
            ['assistant::dashboard.why_not', '2026-12-07', 'মালিক, নমুনা dashboards-8-charts'],
        ],
        'governance' => [
            ['governance::dashboard.who_changed', '2026-12-07', 'মালিক, নমুনা dashboards-8-charts (কে বেশি বদল করেছেন, ৩০ দিন)'],
        ],
        'notification' => [
            ['notification::dashboard.by_priority', '2026-12-07', 'মালিক, নমুনা dashboards-8-charts (গুরুত্ব ধরে)'],
        ],
        'sales_intel' => [
            ['sales_intel::dashboard.c_conversion', '2026-12-07', 'মালিক, নমুনা dashboards-8-charts (প্রথম পর্দায় আটটা)'],
            ['sales_intel::dashboard.c_daily', '2026-12-07', 'মালিক, নমুনা dashboards-8-charts'],
            ['sales_intel::dashboard.c_pairs', '2026-12-07', 'মালিক, নমুনা dashboards-8-charts'],
        ],
        'system_admin' => [
            ['system_admin::dashboard.by_role', '2026-12-07', 'মালিক, নমুনা dashboards-8-charts (রোল ধরে কতজন)'],
        ],
    ];

    private User $owner;

    protected function setUp(): void
    {
        parent::setUp();
        config(['abos.dashboards_v2' => true]);
        $this->seed(DemoSeeder::class);
        $company = Company::query()->where('code', 'TDEPOT')->firstOrFail();
        CompanyContext::set($company->id, $company->defaultBranch()?->id);
        $this->owner = User::query()->where('email', 'owner@abos.test')->firstOrFail();
    }

    public function test_k_on_a_chart_board_the_watch_box_comes_last(): void
    {
        foreach (['hr', 'purchase'] as $code) {
            $html = $this->page($code, 'rose');

            $watch = strpos($html, 'data-dashboard-exceptions');
            $this->assertNotFalse($watch, "⛔ {$code}: \"নজরে রাখুন\" পাতায় নেই।");
            $this->assertSame(1, substr_count($html, 'data-dashboard-exceptions'), "⛔ {$code}: \"নজরে রাখুন\" দুইবার আঁকা।");
            $this->assertStringContainsString('data-watch-last', $html, "⛔ {$code}: শেষের ধারক নেই।");
            $this->assertStringNotContainsString('data-dashboard-pair', $html, "⛔ {$code}: জোড়া-সারি এখনো মাথায়।");

            $board = strpos($html, 'data-viz-board');
            $this->assertNotFalse($board, "⛔ {$code}: গ্রাফের বোর্ড নেই — দাবি অন্ধ।");
            $this->assertGreaterThan($board, $watch, "⛔ {$code}: \"নজরে রাখুন\" গ্রাফের বোর্ডের আগে।");

            // ⓘ কেবল পাতার ভেতরটা (<main>) — খোলসের নিচের অংশে একই নামের চিহ্ন থাকলে দাবি ভুল বলত
            $main = substr($html, 0, (int) strrpos($html, '</main>'));
            foreach (['data-listing', 'data-panel', 'data-stat', 'data-top-sections', 'data-viz-card', 'data-tile'] as $mark) {
                $last = strrpos($main, $mark);
                if ($last !== false) {
                    $this->assertGreaterThan($last, $watch, "⛔ {$code}: \"নজরে রাখুন\" শেষ [{$mark}]-এর আগে — সবার শেষে থাকার কথা।");
                }
            }

            // ⛔ জোড়া-সারির প্রথম চার্ট হারায়নি — SAP রূপে (আগের সাজ) যত চার্ট, এখানেও তত
            // ⓘ ৭ ডিসেম্বর ২০২৬ থেকে নিজের রূপে আগের চার্টগুলো বোর্ডের কার্ড হয়ে ওঠে — তাই গোনা চার্ট + কার্ড ("এক নজরে" বাদ, ওগুলো সূচক)
            // ⓘ ১০ ডিসেম্বর ২০২৬ (Mac, ফিগার-ক্যাশের চাবিতে রূপ বসার পর): নিজের রূপে নিচের সারির চার্ট-যোগ্য তালিকাও বোর্ডে ওঠে
            //   (মালিক, ৯ ডিসেম্বর: "বাড়তি কেবল তুলে আনা") — ক্রয়ে "দিন ধরে কেনা"; তাই সমান নয়: SAP-এর প্রতিটা চার্ট এখানেও,
            //   আর বাড়তি কার্ড কেবল SAP পাতাতেই যার শিরোনাম আছে (তুলে আনা, বানানো নয়)। আগে সমান মিলত কেবল ক্যাশের ভুলে
            //   (এক রূপ অন্য রূপের জমানো বোর্ড পেত)।
            $charts = fn (string $page): int => preg_match_all('/<section[^>]*data-panel[ >=]/', $page)
                + preg_match_all('/data-viz-card="(?!kpis")/', $page);
            $titles = function (string $page): array {
                preg_match_all('/data-viz-card="(?!kpis")[a-zA-Z0-9]+".*?<h2[^>]*>(.*?)<\/h2>/s', $page, $m);

                return array_map(fn (string $t): string => html_entity_decode(trim(strip_tags($t))), $m[1]);
            };
            $sap = $this->page($code, 'tiles');
            $this->assertGreaterThanOrEqual($charts($sap), $charts($html), "⛔ {$code}: \"নজরে রাখুন\" সরাতে গিয়ে একটা চার্ট হারিয়েছে।");
            $this->assertSame([], array_values(array_diff($titles($sap), $titles($html))), "⛔ {$code}: SAP-এর চার্ট নিজের রূপের বোর্ডে নেই।");
            // ⛔ বাড়তি কার্ড: SAP পাতা থেকে তুলে আনা, নয় মালিকের আদেশের তালিকায় ([[OWNER_ORDERED_OWN_CARDS]]) — নইলে লাল
            $ordered = array_map(fn (array $card): string => (string) __($card[0]), self::OWNER_ORDERED_OWN_CARDS[$code] ?? []);
            foreach ($ordered as $i => $title) {
                $this->assertNotSame(self::OWNER_ORDERED_OWN_CARDS[$code][$i][0], $title, "⛔ {$code}: তালিকার lang key নেই — শিরোনাম মেলানো অন্ধ।");
            }
            foreach (array_diff($titles($html), $titles($sap)) as $extra) {
                $this->assertTrue(str_contains($sap, e($extra)) || in_array($extra, $ordered, true),
                    "⛔ {$code}: বোর্ডের বাড়তি কার্ড \"{$extra}\" SAP পাতা থেকে তুলে আনা নয়, মালিকের আদেশের তালিকাতেও নেই — বানানো।");
            }
        }
    }

    // ⓘ SAP, Dynamic আর ABOS-এর বাইরের রূপ (classic) — সরানো কেবল তিন ABOS রূপে
    public function test_kh_sap_and_dynamic_keep_todays_order(): void
    {
        foreach (['tiles', 'dynamic', 'classic'] as $look) {
            foreach (['hr', 'purchase'] as $code) {
                $html = $this->page($code, $look);

                $this->assertStringNotContainsString('data-watch-last', $html, "⛔ {$look}/{$code}: এই রূপে পাতা বদলানোর কথা নয়।");
                $this->assertMatchesRegularExpression('/data-dashboard-pair.*?data-dashboard-exceptions/s', $html,
                    "⛔ {$look}/{$code}: \"নজরে রাখুন\" আগের মতো জোড়া-সারিতে নেই।");

                $watch = (int) strpos($html, 'data-dashboard-exceptions');
                foreach (['data-stat-grid', 'data-listing'] as $mark) {
                    $first = strpos($html, $mark);
                    if ($first !== false) {
                        $this->assertLessThan($first, $watch, "⛔ {$look}/{$code}: \"নজরে রাখুন\" [{$mark}]-এর পরে সরে গেছে।");
                    }
                }
            }
        }
    }

    private function page(string $code, string $look): string
    {
        $this->owner->forceFill(['ui' => $look])->save();

        return (string) $this->actingAs($this->owner->refresh())->get(route('module.dashboard', $code))->assertOk()->getContent();
    }
}
