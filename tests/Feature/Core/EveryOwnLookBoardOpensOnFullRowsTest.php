<?php

declare(strict_types=1);

namespace Tests\Feature\Core;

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
 * ⭐ ABOS-এর নিজের রূপে প্রতিটা মডিউলের ড্যাশবোর্ড প্রথম পর্দায় অন্তত আটটা চার্টে খোলে, সারি ভরা (মালিক, ৭ ডিসেম্বর ২০২৬; নমুনা
 *   dashboards-8-charts-7-dec "ঠিক আছে")।
 *
 * দাবি, মালিকের চাবিতে, প্রতিটা চালু মডিউলে:
 *  ১ গ্রাফের বোর্ড থাকলে তার প্রথম ভাগে (`data-viz-first`) অন্তত ৮টা কার্ড, আর চারের গুণিতক (সারি ভরা)।
 *  ২ "আরও চার্ট"-এর ভাগে ঘর যত কার্ড তত (চার পর্যন্ত) — চারের কম হলে খালি ঘর নয়।
 *  ৩ বোর্ড না থাকলে পাতাটা নিজের সারিতে আঁকা বোর্ড (অর্থ, মজুদ, বিক্রয় — [[board-arrange.js]] চার করে তিন সারি সাজায়)।
 *  ৪ প্রতিটা চার্টের `role="img"`-এর নাম আছে।
 */
final class EveryOwnLookBoardOpensOnFullRowsTest extends TestCase
{
    use RefreshDatabase;

    private const OWN_ROWS = ['data-fin-board-position', 'data-inv-board-trend', 'data-sales-board-profit'];

    public function test_every_module_opens_on_at_least_eight_charts_in_full_rows(): void
    {
        $this->seed(DemoSeeder::class);
        config(['abos.dashboards_v2' => true]);
        $company = Company::query()->where('code', 'TDEPOT')->firstOrFail();
        CompanyContext::set($company->id, $company->defaultBranch()?->id);
        $this->actingAs(tap(User::query()->where('email', 'owner@abos.test')->firstOrFail(), fn (User $u) => $u->forceFill(['ui' => 'rose'])->save()));

        app(DirectSaleService::class)->complete(
            ['customer_id' => Customer::query()->where('name_en', 'Rahim Traders')->value('id'),
                'warehouse_id' => Warehouse::query()->where('is_default', true)->value('id'), 'own_transport' => '1'],
            [['product_id' => Product::query()->where('name_en', 'Cosmos Biscuit 40gm')->value('id'), 'qty' => '5', 'rate' => '1250', 'free_qty' => '0']],
        );

        $wrong = [];
        $seen = [];

        foreach (app(ModuleRegistry::class)->all() as $module) {
            if ($module->dashboard === null || ! app(SettingsService::class)->get($module->code.'.enabled', true)) {
                continue;
            }

            $response = $this->get(route('module.dashboard', ['module' => $module->code]));
            // ⛔ 8 ডিসেম্বর: আগে 200 না পেলে চুপচাপ পরের মডিউলে যেত — demo-তে ১৬টা বোর্ড 500 দিলেও এই দাবি সবুজ ছিল।
            if ($response->getStatusCode() !== 200) {
                $wrong[] = "{$module->code}: নিজের রূপে বোর্ড খোলে না — HTTP {$response->getStatusCode()}";
                $seen[$module->code] = $response->getStatusCode();

                continue;
            }
            $html = (string) $response->getContent();
            $dom = new DOMDocument;
            @$dom->loadHTML('<?xml encoding="utf-8"?>'.$html);
            $x = new DOMXPath($dom);

            $first = $x->query('//*[@data-viz-first]')->item(0);
            if ($first === null) {
                if (array_filter(self::OWN_ROWS, fn (string $mark) => str_contains($html, $mark)) === []) {
                    $wrong[] = "{$module->code}: গ্রাফের বোর্ডও নেই, নিজের সারির বোর্ডও নেই";
                }
                $seen[$module->code] = 'rows';

                continue;
            }

            $n = $x->query('./section[contains(@class, "viz-card")]', $first)->length;
            $seen[$module->code] = $n;
            if ($n < 8) {
                $wrong[] = "{$module->code}: প্রথম পর্দায় {$n}টা চার্ট — অন্তত ৮টা চাই";
            }
            if ($n % 4 !== 0) {
                $wrong[] = "{$module->code}: প্রথম পর্দায় {$n}টা — চারের সারি ভরা নয়";
            }

            foreach ($x->query('//*[@data-viz-rest]') as $rest) {
                $this->assertInstanceOf(\DOMElement::class, $rest);
                $cards = $x->query('./section[contains(@class, "viz-card")]', $rest)->length;
                preg_match('/--viz-cols:\s*(\d+)/', (string) $rest->getAttribute('style'), $m);
                if ((int) ($m[1] ?? 0) !== min(4, $cards)) {
                    $wrong[] = "{$module->code}: \"আরও চার্ট\"-এ {$cards}টা, ঘর ".($m[1] ?? '?');
                }
            }

            foreach ($x->query('//*[@data-viz-board]//*[@role="img"]') as $plot) {
                $this->assertInstanceOf(\DOMElement::class, $plot);
                if (trim((string) $plot->getAttribute('aria-label')) === '') {
                    $wrong[] = "{$module->code}: নামহীন চার্ট";
                }
            }
        }

        $this->assertGreaterThan(15, count($seen), 'মডিউল প্রায় দেখাই হয়নি — দাবি অন্ধ। '.json_encode($seen));
        $this->assertSame([], $wrong, implode("\n", $wrong)."\n".json_encode($seen, JSON_UNESCAPED_UNICODE));
    }
}
