<?php

declare(strict_types=1);

namespace Tests\Feature\Core;

use App\Core\Dashboard\Widget;
use App\Core\Module\ModuleRegistry;
use App\Core\Services\SettingsService;
use App\Core\Support\CompanyContext;
use App\Models\Company;
use App\Models\User;
use App\Modules\Customer\Models\Customer;
use App\Modules\Inventory\Models\Product;
use App\Modules\Inventory\Models\Warehouse;
use App\Modules\Sales\Services\DirectSaleService;
use Database\Seeders\DemoSeeder;
use DOMDocument;
use DOMXPath;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * নতুন মডিউল ড্যাশবোর্ডের সারি — ৬ অক্টোবর ২০২৬-এর ১০৮০p যাচাইয়ে ধরা তিনটা কথা, প্রতিটা মডিউলে:
 *
 * ১. চার্টের সারি ভরা — তিন ঘরের সারিতে প্রতিটা সারির ঘরের যোগ ৩; একা একটা বাক্স আর পাশে খালি জায়গা নয়।
 * ২. সূচকের ঘর মালিকের নিয়মে (১ অক্টোবর ২০২৬): ছয়টা পর্যন্ত এক লাইনে, বেশি হলে যত কম লাইন সম্ভব, লাইনে পাঁচটার বেশি নয়।
 * ৩. "ব্যতিক্রম কেন্দ্র"-এ কেবল করণীয় (`todo`) — আজ/মাস/বছর/মূল সূচকের সংখ্যা উপরের ঘরেই, দ্বিতীয়বার নয়
 *    (বিক্রয়ের পাতায় "আজকের বিক্রয়" তিনবার দেখা গিয়েছিল)।
 */
final class TheModuleDashboardFillsItsRowsTest extends TestCase
{
    use RefreshDatabase;

    public function test_every_module_page_fills_its_rows_and_shows_each_figure_once(): void
    {
        $this->seed(DemoSeeder::class);
        config(['abos.dashboards_v2' => true]);
        $company = Company::query()->where('code', 'TDEPOT')->firstOrFail();
        CompanyContext::set($company->id, $company->defaultBranch()?->id);
        // ⓘ এই দাবি আগের সাজের (তিন ঘরের সারি, সূচকের ছক) — নকল রূপে পাতাটা হুবহু তাই (D365); ABOS-এর নিজের রূপের চার ঘরের
        //   বোর্ডের দাবি [[EveryOwnLookBoardOpensOnFullRowsTest]]-এ (মালিক, ৭ ডিসেম্বর ২০২৬)
        $this->actingAs(tap(User::query()->where('email', 'owner@abos.test')->firstOrFail(), fn (User $u) => $u->forceFill(['ui' => 'dynamic'])->save()));

        // ⓘ একটা বিক্রি — যাতে দিনের আর মাসের দল শূন্য না হয় (শূন্য হলে কেন্দ্রে এমনিতেই আসত না, দাবি অন্ধ থাকত)
        app(DirectSaleService::class)->complete(
            ['customer_id' => Customer::query()->where('name_en', 'Rahim Traders')->value('id'),
                'warehouse_id' => Warehouse::query()->where('is_default', true)->value('id'), 'own_transport' => '1'],
            [['product_id' => Product::query()->where('name_en', 'Cosmos Biscuit 40gm')->value('id'), 'qty' => '5', 'rate' => '1250', 'free_qty' => '0']],
        );

        $looked = ['panels' => 0, 'stats' => 0, 'notTodo' => 0];
        $wrong = [];

        foreach (app(ModuleRegistry::class)->all() as $module) {
            if ($module->dashboard === null || ! app(SettingsService::class)->get($module->code.'.enabled', true)) {
                continue;
            }

            $response = $this->get(route('module.dashboard', ['module' => $module->code]));
            if ($response->getStatusCode() !== 200) {
                continue;
            }
            $page = $this->xpath((string) $response->getContent());

            // ── ১. চার্টের সারি ভরা ──
            $row = 0;
            // ⓘ ১ নভেম্বর ২০২৬ থেকে প্রথম চার্ট মাথার জোড়া-সারিতে, "নজরে রাখুন"-এর পাশে (মালিকের নমুনা) — সেটা দুই-ঘরের সারি, তিনের নয়
            foreach ($page->query('//*[@data-panel][not(ancestor::*[@data-dashboard-pair])]') as $panel) {
                $looked['panels']++;
                $span = (int) $panel->getAttribute('data-span');
                if ($row + $span > 3) {
                    $wrong[] = "{$module->code}: চার্টের সারি ভরার আগেই পরের বাক্স এল ({$row} + {$span})";
                }
                $row = ($row + $span) % 3;
            }
            if ($row !== 0) {
                $wrong[] = "{$module->code}: শেষ চার্টের সারিতে ফাঁকা ({$row}/৩)";
            }
            // ⓘ ২০ নভেম্বর ২০২৬ থেকে প্রায় সব মডিউলের মাথায় গ্রাফের বোর্ড (নমুনা RoPEayT7) — আগের যে চার্ট গ্রাফে এসেছে সেটা আর আলাদা
            //   আঁকা হয় না; বোর্ডের সারিও ভরা হতে হবে: কার্ডের সংখ্যা সারির ঘরের (`--viz-cols`) গুণিতক
            foreach ($page->query('//*[@data-viz-board]') as $board) {
                $cards = $page->query('.//*[@data-viz-card]', $board)->length;
                $looked['panels'] += $cards;
                preg_match('/--viz-cols:\s*(\d+)/', (string) $board->getAttribute('style'), $m);
                $cols = (int) ($m[1] ?? 0);
                if ($cols < 1 || $cards % $cols !== 0) {
                    $wrong[] = "{$module->code}: গ্রাফের বোর্ডে {$cards}টা কার্ড, সারিতে {$cols}টা — শেষ সারি ফাঁকা";
                }
            }

            // ── ২. সূচকের ঘর ──
            $grid = $page->query('//*[@data-stat-grid]')->item(0);
            if ($grid !== null) {
                $count = $page->query('.//*[@data-stat]', $grid)->length;
                $want = $count <= 6 ? max(1, $count) : (int) ceil($count / ceil($count / 5));
                $looked['stats'] += $count;
                if ((int) $grid->getAttribute('data-stat-cols') !== $want) {
                    $wrong[] = "{$module->code}: {$count}টা সূচক {$grid->getAttribute('data-stat-cols')} ঘরে, হওয়ার কথা {$want}";
                }
            }

            // ── ৩. কেন্দ্রে কেবল করণীয় ──
            $inCentre = array_map(fn ($n) => trim($n->textContent),
                iterator_to_array($page->query('//*[@data-dashboard-exceptions]//span[contains(@class, "min-w-0 text-sm font-semibold")]')));
            foreach ($module->widgets as $provider) {
                foreach ($provider::widgets() as $widget) {
                    /** @var Widget $widget */
                    if ($widget->group === 'todo') {
                        continue;
                    }
                    $looked['notTodo']++;
                    if (in_array($widget->label, $inCentre, true)) {
                        $wrong[] = "{$module->code}: \"{$widget->label}\" ({$widget->group}) ব্যতিক্রম কেন্দ্রে — এটা করণীয় নয়";
                    }
                }
            }
        }

        $this->assertGreaterThan(20, $looked['panels'], 'চার্ট প্রায় দেখাই হয়নি — দাবি অন্ধ।');
        // ⓘ ২০ নভেম্বর ২০২৬ থেকে বেশিরভাগ সংখ্যার ঘর মাথার গ্রাফের বোর্ডে (একই তথ্য দুইবার নয়) — ঘরের ছকে এখন অল্প কয়েকটা থাকে
        //   (Mac run of 6b0c4ecf0: 6টা); নিয়মটা তাদের উপরেই, অন্ধ না হওয়ার সীমা তাই ৩-এর বেশি
        $this->assertGreaterThan(3, $looked['stats'], 'সূচক প্রায় দেখাই হয়নি — দাবি অন্ধ।');
        $this->assertGreaterThan(3, $looked['notTodo'], 'করণীয়-নয় এমন উইজেট নেই — তৃতীয় দাবি অন্ধ।');
        $this->assertSame([], $wrong, implode("\n", $wrong));
    }

    private function xpath(string $html): DOMXPath
    {
        $dom = new DOMDocument;
        @$dom->loadHTML('<?xml encoding="utf-8"?>'.$html);

        return new DOMXPath($dom);
    }
}
