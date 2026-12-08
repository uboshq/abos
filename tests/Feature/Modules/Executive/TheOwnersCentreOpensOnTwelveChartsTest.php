<?php

declare(strict_types=1);

namespace Tests\Feature\Modules\Executive;

use App\Core\Dashboard\Viz\Svg;
use App\Core\Support\CompanyContext;
use App\Core\Support\DocumentStatus;
use App\Core\Support\Money;
use App\Models\Company;
use App\Models\User;
use App\Modules\Customer\Models\Customer;
use App\Modules\Executive\Services\Figures;
use App\Modules\Inventory\Models\Product;
use App\Modules\Inventory\Models\Warehouse;
use App\Modules\Sales\Services\DirectSaleService;
use Database\Seeders\DemoSeeder;
use DOMDocument;
use DOMXPath;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * ⭐ মালিকের কেন্দ্র — ABOS-এর নিজের রূপে প্রথম পর্দায় বারোটা চার্ট (মালিক, ৭ ডিসেম্বর ২০২৬; নমুনা dashboards-8-charts-7-dec "ঠিক আছে")।
 *
 * দাবি:
 *  ১ নিজের পাঁচ রূপে বারোটা কার্ড, প্রতিটা চার্টের role="img" নামসহ; ছক, সতর্কতা আর অপেক্ষার তালিকা নিচে থাকে।
 *  ২ হাতে মেলানো: আটটা সংখ্যার প্রতিটা একবার আর ছকের "গ্রুপের মোট"-এর সমান; "শাখা ধরে বিক্রি"-র মোট = ছকের শাখার সারিগুলোর যোগ;
 *    সতর্কতার ডোনাটের মাঝের অঙ্ক = সতর্কতার তালিকার যোগ।
 *  ৩ ⛔ নকল রূপে পাতা আগের মতো — আটটা ঘরের সারি, ধারা আর সেরা পাঁচ; চার্টের ছক নেই।
 */
final class TheOwnersCentreOpensOnTwelveChartsTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    private Company $alpha;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DemoSeeder::class);
        config(['abos.dashboards_v2' => true]);

        $this->owner = User::query()->where('email', 'owner@abos.test')->firstOrFail();
        $this->alpha = Company::query()->where('code', 'TDEPOT')->firstOrFail();

        $this->actingAs($this->owner);
        $this->sellAt('WH-MMS', '3', '1500');
        $this->sellAt('WH-NTK', '2', '3600', 'Miniket Rice 50kg');
        CompanyContext::set((int) $this->alpha->id, $this->owner->current_branch_id);
    }

    public function test_the_own_looks_open_on_twelve_charts_and_keep_the_grid_below(): void
    {
        foreach (['rose', 'navy', 'blue', 'glass', 'material'] as $look) {
            $this->owner->forceFill(['ui' => $look])->save();
            [$x, $response] = $this->page();

            $cards = $x->query('//*[@data-executive-charts]/section[contains(@class, "viz-card")]');
            $this->assertSame(12, $cards->length, "⛔ {$look}: প্রথম পর্দায় বারোটা কার্ড নেই।");

            foreach ($x->query('//*[@data-executive-charts]//*[@role="img"]') as $plot) {
                $this->assertInstanceOf(\DOMElement::class, $plot);
                $this->assertNotSame('', trim((string) $plot->getAttribute('aria-label')), "⛔ {$look}: চার্টের নাম নেই।");
            }

            foreach (['//*[@id="executive-grid"]', '//*[@id="executive-alerts"]', '//*[@id="executive-waiting"]'] as $below) {
                $this->assertSame(1, $x->query($below)->length, "⛔ {$look}: নিচের তালিকা হারিয়েছে ({$below})।");
            }
            // ⓘ একই অঙ্ক দুবার নয় — ধারা আর সেরা পাঁচ এখন উপরে, নিচের সারিতে নয়
            $this->assertSame(0, $x->query('//*[@data-trend]')->length, "⛔ {$look}: ধারা দুবার।");
            $this->assertSame(2, $x->query('//*[@data-top]')->length, "⛔ {$look}: সেরা পাঁচ দুবার বা নেই।");
        }
    }

    public function test_every_chart_total_equals_what_it_sums_by_hand(): void
    {
        $this->owner->forceFill(['ui' => 'rose'])->save();
        [$x, $response] = $this->page();
        $board = $response->viewData('board');

        // ── আটটা সংখ্যা = গ্রুপের মোট, প্রতিটা একবার ──
        foreach (Figures::KEYS as $key) {
            $cell = $x->query('//*[@data-headline]//*[@data-figure="'.$key.'"]');
            $this->assertSame(1, $cell->length, "⛔ '{$key}' এক নজরে একবার নেই।");
            $value = trim((string) $x->query('.//*[contains(@class, "viz-kpi-value")]', $cell->item(0))->item(0)?->textContent);
            $total = $board['total'][$key];
            $expected = $total === null ? '—' : ($total === Figures::HIDDEN ? Figures::HIDDEN
                : (Figures::definition($key)['money'] ? Money::format($total, 0) : (string) (int) $total));
            $this->assertSame($expected, $value, "⛔ '{$key}' এক নজরে আর ছকের মোট আলাদা।");
        }

        // ── শাখা ধরে বিক্রি = ছকের শাখার সারিগুলোর যোগ ──
        $sum = '0';
        foreach ($board['companies'] as $company) {
            foreach ($company['rows'] as $row) {
                $v = $row['values'][Figures::SALES] ?? null;
                $sum = bcadd($sum, ($v === null || $v === Figures::HIDDEN) ? '0' : (string) $v, 4);
            }
        }
        $this->assertSame(1, bccomp($sum, '0', 4), 'প্রস্তুতিটাই ভুল — শাখায় বিক্রি নেই।');
        $title = __('executive::today.by_branch', ['figure' => __('executive::figure.'.Figures::SALES)]);
        $this->assertSame(Svg::short((float) $sum), $this->cardValue($x, $title), '⛔ শাখা ধরে বিক্রির মোট ছকের যোগ নয়।');

        // ── সতর্কতার মোট = তালিকার যোগ ──
        $alerts = array_sum(array_column($response->viewData('alerts'), 'total'));
        $this->assertSame((string) $alerts, $this->cardValue($x, __('executive::today.alerts_title')), '⛔ সতর্কতার চার্ট তালিকার যোগ নয়।');
    }

    public function test_the_copied_looks_keep_the_old_page(): void
    {
        foreach (['tiles', 'dynamic', 'apps'] as $look) {
            $this->owner->forceFill(['ui' => $look])->save();
            [$x] = $this->page();

            $this->assertSame(0, $x->query('//*[@data-executive-charts]')->length, "⛔ {$look}: চার্টের ছক নকল রূপে বসেছে।");
            $this->assertSame(1, $x->query('//*[@data-headline]')->length, "⛔ {$look}: আটটা ঘরের সারি নেই।");
            $this->assertSame(1, $x->query('//*[@data-trend]')->length, "⛔ {$look}: ধারা নেই।");
            $this->assertSame(2, $x->query('//*[@data-top]')->length, "⛔ {$look}: সেরা পাঁচ নেই।");
        }
    }

    /** @return array{0: DOMXPath, 1: \Illuminate\Testing\TestResponse} */
    private function page(): array
    {
        $response = $this->actingAs($this->owner->fresh())->get(route('executive.today', ['period' => Figures::MONTH]))->assertOk();
        $dom = new DOMDocument;
        @$dom->loadHTML('<?xml encoding="utf-8"?>'.$response->getContent());

        return [new DOMXPath($dom), $response];
    }

    private function cardValue(DOMXPath $x, string $title): string
    {
        $head = $x->query('//*[@data-executive-charts]//section[.//h2[normalize-space(.)="'.$title.'"]]//header/b');
        $this->assertSame(1, $head->length, "⛔ '{$title}' কার্ড বা তার অঙ্ক নেই।");

        return trim((string) $head->item(0)->textContent);
    }

    private function sellAt(string $warehouseCode, string $qty, string $rate, string $product = 'Cosmos Biscuit 40gm'): void
    {
        // ⓘ নেত্রকোনা গুদামে বিস্কুট নেই, চাল আছে — পাশের [[TheOwnerSeesTheWholeGroupOnOneScreenTest]]-এর একই বিক্রি
        CompanyContext::forCompany((int) $this->alpha->id, function () use ($warehouseCode, $qty, $rate, $product) {
            $warehouse = Warehouse::query()->where('code', $warehouseCode)->firstOrFail();
            CompanyContext::set((int) $this->alpha->id, (int) $warehouse->branch_id);

            $result = app(DirectSaleService::class)->complete(
                ['customer_id' => Customer::acrossDealers()->where('name_en', 'Rahim Traders')->firstOrFail()->id,
                    'warehouse_id' => $warehouse->id, 'own_transport' => '1', DirectSaleService::REPEAT_FIELD => '1'],
                [['product_id' => Product::query()->where('name_en', $product)->firstOrFail()->id,
                    'qty' => $qty, 'rate' => $rate, 'free_qty' => '0']],
            );

            $this->assertContains($result['invoice']->fresh()->status, DocumentStatus::POSTED, 'প্রস্তুতিটাই ভুল — বিক্রি পাকা হয়নি।');
        });
    }
}
