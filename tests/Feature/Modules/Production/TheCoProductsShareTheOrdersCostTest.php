<?php

declare(strict_types=1);

namespace Tests\Feature\Modules\Production;

use App\Core\Support\CompanyContext;
use App\Models\Company;
use App\Models\LedgerEntry;
use App\Models\User;
use App\Modules\Accounts\Services\StandardChart;
use App\Modules\Inventory\Models\CostLayer;
use App\Modules\Inventory\Models\Product;
use App\Modules\Inventory\Models\Warehouse;
use App\Modules\Inventory\Services\CostLayerService;
use App\Modules\Inventory\Services\StockService;
use App\Modules\MasterData\Models\Unit;
use App\Modules\Production\Models\Bom;
use App\Modules\Production\Models\BomLine;
use App\Modules\Production\Models\ProductionOrder;
use App\Modules\Production\Services\ProductionOrders;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

/**
 * ⭐ সহ-পণ্যের খরচের ভাগ (প্রোডাকশন স্যুট দ্বিতীয় ভাগ — ২৩ ডিসেম্বর ২০২৬; SAP PP apportionment, D365 cost allocation %, Odoo cost share)।
 *
 * দুধ → মাখন (মূল) + ঘোল (সহ-পণ্য, ৩০%) + সর (উপজাত, ০%)। এক মাখনে ১০ লিটার দুধ, ৮ লিটার ঘোল, ১ কেজি সর।
 *
 * ভাঙার উপায় (প্রতিটা নিচের কোনো একটা পরীক্ষা লাল করে):
 * - মূল পণ্য পুরো খরচ নিলে (সহ-পণ্যের ভাগ না কাটলে) — মাখনের দর ১০০, ৭০ নয়।
 * - সহ-পণ্য গ্রহণ না থাকলে বা ভুল দরে — ঘোলের স্তর ৬০ নয়, চলতি কাজে টাকা ঝুলে থাকে, বন্ধে মিথ্যা পার্থক্য।
 * - উপজাত খাতায় কিছু লিখলে বা মজুদে না উঠলে — সরের দাবি লাল।
 * - আদর্শ ছাড়া পথে (ছাড়ার সময় দাম অজানা) শেষ গ্রহণে চলতি কাজের সবটা মূল পণ্যে নিলে — ঘোলের ভাগ হারায়।
 * - BOM-এ ভাগ মিলে ১০০% ছুঁলে নিলে, বা নতুন সংস্করণে ভাগ হারালে — BOM-এর দাবি লাল।
 */
final class TheCoProductsShareTheOrdersCostTest extends TestCase
{
    use RefreshDatabase;

    private Warehouse $warehouse;

    private int $unit;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DemoSeeder::class);
        $company = Company::query()->where('code', 'TDEPOT')->firstOrFail();
        CompanyContext::set($company->id, $company->defaultBranch()?->id);
        $this->actingAs(User::query()->where('email', 'owner@abos.test')->firstOrFail());
        $this->warehouse = Warehouse::query()->where('is_default', true)->firstOrFail();
        $this->unit = (int) Unit::query()->where('code', 'PCS')->value('id');
    }

    private function product(string $code, array $more = []): Product
    {
        return Product::query()->create(['code' => $code, 'name_en' => $code, 'name_bn' => $code, 'unit_id' => $this->unit, 'is_active' => true, 'track_batch' => false, ...$more]);
    }

    private function stockIn(Product $product, string $qty, string $rate): void
    {
        app(StockService::class)->move(product: $product, warehouse: $this->warehouse, sourceType: 'opening', sourceId: 1, floor: $qty);
        app(CostLayerService::class)->receive(product: $product, qty: $qty, unitCost: $rate, sourceType: 'opening', sourceId: 1);
    }

    /** @return array{0: Bom, 1: Product, 2: Product, 3: Product, 4: Product} bom, দুধ, মাখন, ঘোল, সর */
    private function dairy(string $tag): array
    {
        [$milk, $butter, $whey, $cream] = [$this->product($tag.'-MILK'), $this->product($tag.'-BUTTER'), $this->product($tag.'-WHEY'), $this->product($tag.'-CREAM')];
        $bom = Bom::query()->create(['product_id' => $butter->id, 'code' => 'CO-'.$tag, 'version' => 1, 'yield_qty' => '1', 'is_active' => true]);
        BomLine::query()->create(['bom_id' => $bom->id, 'product_id' => $milk->id, 'kind' => BomLine::INPUT, 'qty' => '10', 'scrap_percent' => '0', 'sort' => 0]);
        BomLine::query()->create(['bom_id' => $bom->id, 'product_id' => $whey->id, 'kind' => BomLine::BY_PRODUCT, 'qty' => '8', 'scrap_percent' => '0', 'cost_share' => '30', 'sort' => 1]);
        BomLine::query()->create(['bom_id' => $bom->id, 'product_id' => $cream->id, 'kind' => BomLine::BY_PRODUCT, 'qty' => '1', 'scrap_percent' => '0', 'cost_share' => '0', 'sort' => 2]);

        return [$bom, $milk, $butter, $whey, $cream];
    }

    private function balance(string $code): string
    {
        $id = StandardChart::accountFor($code)->id;

        return bcsub((string) LedgerEntry::query()->where('account_id', $id)->sum('debit'), (string) LedgerEntry::query()->where('account_id', $id)->sum('credit'), 4);
    }

    private function layerValue(Product $product): string
    {
        return (string) CostLayer::query()->where('product_id', $product->id)->get()
            ->reduce(fn (string $c, CostLayer $l) => bcadd($c, bcmul((string) $l->qty_remaining, (string) $l->unit_cost, 4), 4), '0');
    }

    public function test_the_main_product_takes_its_share_the_co_product_the_rest_and_the_by_product_comes_free(): void
    {
        [$bom, $milk, $butter, $whey, $cream] = $this->dairy('A');
        $this->stockIn($milk, '100', '10');
        $orders = app(ProductionOrders::class);
        $wip0 = $this->balance(StandardChart::WORK_IN_PROGRESS);

        $order = $orders->release($orders->plan(['bom_id' => $bom->id, 'warehouse_id' => $this->warehouse->id, 'planned_qty' => '2']));
        $this->assertSame('70.00', (string) $order->standard['main_share']);
        $this->assertSame(0, bccomp('70', (string) $order->standard['unit_cost'], 4), '⛔ মাখনের আদর্শ দর পুরো ১০০ — সহ-পণ্যের ভাগ কাটেনি');
        $this->assertSame(0, bccomp('3.75', (string) $order->standard['co_products'][$whey->id]['unit_cost'], 4), '⛔ ঘোল: ২০০ × ৩০% ÷ ১৬');
        $this->assertSame(0, bccomp('0', (string) $order->standard['co_products'][$cream->id]['unit_cost'], 4));

        $order = $orders->issue($order);
        $order = $orders->receive($order, '2');
        $this->assertSame(ProductionOrder::DONE, $order->status);
        $this->assertSame(0, bccomp('140', $this->layerValue($butter), 4), '⛔ মাখন ২ × ৭০ = ১৪০ নয়');
        $this->assertSame(0, bccomp('60', bcsub($this->balance(StandardChart::WORK_IN_PROGRESS), $wip0, 4), 4), 'ঘোলের ৬০ চলতি কাজে অপেক্ষায়');

        // ⭐ মূল পণ্যের শেষ গ্রহণের পরেও সহ-পণ্য আসে
        $order = $orders->receiveCoProduct($order, $whey->id, '10');
        $order = $orders->receiveCoProduct($order, $whey->id, '6');
        $this->assertSame(0, bccomp('60', $this->layerValue($whey), 4), '⛔ ঘোল ১৬ × ৩.৭৫ = ৬০ নয়');
        $this->assertSame(0, bccomp('0', bcsub($this->balance(StandardChart::WORK_IN_PROGRESS), $wip0, 4), 4), '⛔ চলতি কাজ খালি হয়নি');

        $ledgerBefore = LedgerEntry::query()->count();
        $order = $orders->receiveCoProduct($order, $cream->id, '2');
        $this->assertSame($ledgerBefore, LedgerEntry::query()->count(), '⛔ শূন্য দরের উপজাত খাতায় লিখল');
        $this->assertSame(0, bccomp('2', (string) CostLayer::query()->where('product_id', $cream->id)->sum('qty_remaining'), 4), '⛔ সর মজুদে ওঠেনি');

        $order = $orders->close($order);
        $this->assertSame(0, bccomp('0', (string) $order->variance, 4), '⛔ সব এলেও বন্ধে পার্থক্য');

        // ⛔ বন্ধ আদেশে আর নয়; BOM-এর বাইরের পণ্য নয়
        $this->expectException(ValidationException::class);
        $orders->receiveCoProduct($order, $whey->id, '1');
    }

    public function test_a_product_not_on_the_bom_is_not_received_as_a_co_product(): void
    {
        [$bom, $milk] = $this->dairy('B');
        $this->stockIn($milk, '100', '10');
        $orders = app(ProductionOrders::class);
        $order = $orders->issue($orders->release($orders->plan(['bom_id' => $bom->id, 'warehouse_id' => $this->warehouse->id, 'planned_qty' => '1'])));

        try {
            $orders->receiveCoProduct($order, $milk->id, '1');
            $this->fail('⛔ কাঁচামাল সহ-পণ্য হয়ে মজুদে উঠল');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('product_id', $e->errors());
        }

        $this->get(route('production.order.show', $order))->assertOk()->assertSee('data-co-products', false)->assertSee('data-co-line="B-WHEY"', false);
        $this->post(route('production.order.coreceive', $order), ['product_id' => $bom->byProducts()->first()->product_id, 'qty' => '8'])
            ->assertRedirect()->assertSessionHasNoErrors();
    }

    public function test_without_a_standard_the_last_receipts_split_the_wip_by_share(): void
    {
        [$bom, $milk, $butter, $whey] = $this->dairy('C');
        $orders = app(ProductionOrders::class);
        // ⓘ ছাড়ার সময় দুধের দাম অজানা → আদর্শ ০ = আদর্শ নেই
        $order = $orders->release($orders->plan(['bom_id' => $bom->id, 'warehouse_id' => $this->warehouse->id, 'planned_qty' => '3']));
        $this->stockIn($milk, '30', '10');
        $order = $orders->issue($order);

        $order = $orders->receive($order, '1');
        $order = $orders->receive($order, '2');
        $this->assertSame(0, bccomp('210', $this->layerValue($butter), 4), '⛔ মাখন: ৩০০ × ৭০% = ২১০ (শেষে বাকি সবটা মূলের ভাগ থেকে)');

        $order = $orders->receiveCoProduct($order, $whey->id, '24');
        $this->assertSame(0, bccomp('90', $this->layerValue($whey), 4), '⛔ ঘোল: ৩০০ × ৩০% = ৯০');
        $this->assertSame(0, bccomp('0', $order->wip(), 4));
    }

    public function test_the_bom_keeps_shares_under_a_hundred_and_a_new_version_keeps_them(): void
    {
        [$milk, $butter, $whey] = [$this->product('D-MILK'), $this->product('D-BUTTER'), $this->product('D-WHEY')];
        $form = fn (string $share) => ['code' => 'CO-D'.$share, 'product_id' => $butter->id, 'yield_qty' => '1', 'is_active' => '1', 'lines' => [
            ['product_id' => $milk->id, 'kind' => BomLine::INPUT, 'qty' => '10', 'scrap_percent' => '5', 'cost_share' => '40'],
            ['product_id' => $whey->id, 'kind' => BomLine::BY_PRODUCT, 'qty' => '8', 'scrap_percent' => '3', 'cost_share' => $share],
        ]];

        $this->post(route('production.bom.store'), $form('99.99'))->assertSessionHasNoErrors();
        $this->post(route('production.bom.store'), [...$form('60'), 'lines' => [...$form('60')['lines'], ['product_id' => $this->product('D-SKIN')->id, 'kind' => BomLine::BY_PRODUCT, 'qty' => '1', 'cost_share' => '40']]])
            ->assertSessionHasErrors('lines');

        $bom = Bom::query()->where('code', 'CO-D99.99')->sole();
        $lines = $bom->lines()->get()->keyBy('kind');
        $this->assertSame(['0.00', '5.00'], [(string) $lines[BomLine::INPUT]->cost_share, (string) $lines[BomLine::INPUT]->scrap_percent], '⛔ কাঁচামালে খরচের ভাগ বসল');
        $this->assertSame(['99.99', '0.00'], [(string) $lines[BomLine::BY_PRODUCT]->cost_share, (string) $lines[BomLine::BY_PRODUCT]->scrap_percent], '⛔ উপজাতে অপচয় বসল');
        $this->assertSame('0.01', $bom->load('lines')->mainShare());

        $this->post(route('production.bom.version', $bom))->assertRedirect();
        $copy = Bom::query()->where('code', 'CO-D99.99')->where('version', 2)->sole();
        $this->assertSame('99.99', (string) $copy->byProducts()->value('cost_share'), '⛔ নতুন সংস্করণে ভাগ হারাল');
        $this->get(route('production.bom.edit', $copy))->assertOk()->assertSee('data-bom-cost-share', false);
    }
}
