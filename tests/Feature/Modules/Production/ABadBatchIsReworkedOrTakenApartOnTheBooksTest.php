<?php

declare(strict_types=1);

namespace Tests\Feature\Modules\Production;

use App\Core\Support\CompanyContext;
use App\Models\Company;
use App\Models\User;
use App\Modules\Inventory\Models\Batch;
use App\Modules\Inventory\Models\Product;
use App\Modules\Inventory\Models\Warehouse;
use App\Modules\Inventory\Services\CostLayerService;
use App\Modules\Inventory\Services\StockService;
use App\Modules\MasterData\Models\Unit;
use App\Modules\Production\Models\Bom;
use App\Modules\Production\Models\BomLine;
use App\Modules\Production\Models\ProductionOrder;
use App\Modules\Production\Models\ProductionOrderLot;
use App\Modules\Production\Models\ProductionOrderMove;
use App\Modules\Production\Services\LotGenealogy;
use App\Modules\Production\Services\MaterialPlan;
use App\Modules\Production\Services\ProductionOrders;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

/**
 * ⭐ পুনর্কাজ আর ভেঙে আলাদা করা — খারাপ ব্যাচ সারানো হয় নিজের আদেশে (পণ্যটা নিজেই কাঁচামাল), আর ভাঙলে তৈরি মাল মজুদ থেকে
 *   বেরিয়ে কাঁচামাল ফেরত আসে মালের দামেই, এক পয়সাও না হারিয়ে (প্রোডাকশন স্যুট দ্বিতীয় ভাগ, ২৩ ডিসেম্বর ২০২৬)।
 */
final class ABadBatchIsReworkedOrTakenApartOnTheBooksTest extends TestCase
{
    use RefreshDatabase;

    private Company $company;

    private Warehouse $warehouse;

    private Product $flour;

    private Product $sugar;

    private Product $glaze;

    private Product $cake;

    private Bom $bom;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DemoSeeder::class);

        $this->company = Company::query()->where('code', 'TDEPOT')->firstOrFail();
        CompanyContext::set($this->company->id, $this->company->defaultBranch()?->id);
        $this->actingAs(User::query()->where('email', 'owner@abos.test')->firstOrFail());

        $this->warehouse = Warehouse::query()->where('is_default', true)->firstOrFail();
        $unit = (int) Unit::query()->where('code', 'PCS')->value('id');
        $make = fn (string $code, bool $lots = false): Product => Product::query()->create(['code' => $code, 'name_en' => $code, 'name_bn' => $code,
            'unit_id' => $unit, 'is_active' => true, 'track_batch' => $lots]);
        $this->flour = $make('PRD-R-FLOUR', true);
        $this->sugar = $make('PRD-R-SUGAR');
        $this->glaze = $make('PRD-R-GLAZE');
        $this->cake = $make('PRD-R-CAKE', true);

        $lot = Batch::query()->create(['product_id' => $this->flour->id, 'batch_no' => 'FR-1', 'expiry_date' => now()->addMonths(6)->toDateString()]);
        app(StockService::class)->move(product: $this->flour, warehouse: $this->warehouse, sourceType: 'opening', sourceId: $lot->id, floor: '30', batch: $lot);
        app(CostLayerService::class)->receive(product: $this->flour, qty: '30', unitCost: '40', sourceType: 'opening', sourceId: $lot->id, batch: $lot);
        foreach ([[$this->sugar, '20', '100'], [$this->glaze, '10', '30']] as [$p, $q, $r]) {
            app(StockService::class)->move(product: $p, warehouse: $this->warehouse, sourceType: 'opening', sourceId: 1, floor: $q);
            app(CostLayerService::class)->receive(product: $p, qty: $q, unitCost: $r, sourceType: 'opening', sourceId: 1);
        }

        // এক কেক = ২ ময়দা (৮০) + ১ চিনি (১০০) — আদর্শ ১৮০
        $this->bom = Bom::query()->create(['company_id' => $this->company->id, 'product_id' => $this->cake->id, 'code' => 'BOM-R-CAKE', 'version' => 1,
            'yield_qty' => '1', 'is_active' => true, 'purpose' => Bom::MAKE]);
        BomLine::query()->create(['bom_id' => $this->bom->id, 'product_id' => $this->flour->id, 'kind' => BomLine::INPUT, 'qty' => '2', 'scrap_percent' => '10']);
        BomLine::query()->create(['bom_id' => $this->bom->id, 'product_id' => $this->sugar->id, 'kind' => BomLine::INPUT, 'qty' => '1', 'scrap_percent' => '0']);
    }

    /** ৫ কেক বানানো — তার লট আদেশের নম্বরে */
    private function bake(string $qty = '5'): ProductionOrder
    {
        $orders = app(ProductionOrders::class);
        $order = $orders->release($orders->plan(['bom_id' => $this->bom->id, 'warehouse_id' => $this->warehouse->id, 'planned_qty' => $qty]));
        $orders->issue($order);

        return $orders->receive($order->fresh(), $qty);
    }

    public function test_taking_goods_apart_gives_the_materials_back_at_the_goods_cost_without_losing_a_paisa(): void
    {
        $baked = $this->bake();
        $cakeLot = Batch::query()->where('product_id', $this->cake->id)->sole();
        $sugarBefore = app(StockService::class)->availableQty($this->sugar, $this->warehouse);

        $order = app(ProductionOrders::class)->unbuild($this->bom->id, '3', $this->warehouse->id, $cakeLot->id, 'Wrong shape');

        $this->assertSame(ProductionOrder::KIND_UNBUILD, $order->kind);
        $this->assertSame(ProductionOrder::CLOSED, $order->status);
        $this->assertSame(0, bccomp('2', app(StockService::class)->availableQty($this->cake, $this->warehouse), 4));
        // নিট পরিমাণ ফেরত — ৩ × ২ ময়দা (অপচয়ের ১০% নয়), ৩ × ১ চিনি
        $this->assertSame(0, bccomp(bcadd($sugarBefore, '3', 4), app(StockService::class)->availableQty($this->sugar, $this->warehouse), 4));
        $back = $order->moves()->where('kind', ProductionOrderMove::OUTPUT)->get()->keyBy('product_id');
        $this->assertSame(0, bccomp('6', (string) $back[$this->flour->id]->qty, 4));

        $went = (string) $order->moves()->where('kind', ProductionOrderMove::ISSUE)->sole()->cost;
        $came = $back->reduce(fn (string $s, ProductionOrderMove $m) => bcadd($s, (string) $m->cost, 4), '0');
        $this->assertSame(0, bccomp($went, $came, 4), '⛔ ভাঙায় পয়সা হারাল বা বাড়ল');
        $this->assertSame(0, bccomp('0', $order->wip(), 4), '⛔ ভাঙার পর চলতি কাজে কিছু থাকার কথা নয়');
        $this->assertTrue(bccomp((string) $back[$this->sugar->id]->cost, '0', 4) > 0);

        // বংশলতিকা: নতুন ময়দার লট ← ভাঙা কেকের লট
        $flourBack = $order->lots()->where('direction', ProductionOrderLot::OUT)->sole();
        $this->assertSame($order->document_no, $flourBack->batch->batch_no);
        $tree = app(LotGenealogy::class)->backward($flourBack->batch);
        $this->assertSame($cakeLot->id, (int) $tree['made_by'][0]['inputs'][0]['lot']->batch_id);
        $this->assertNotSame($baked->id, $order->id);

        $this->get(route('production.order.show', $order))->assertOk()->assertSee('data-order-kind="unbuild"', false);
    }

    public function test_unbuild_takes_the_screen_and_refuses_more_than_is_in_stock(): void
    {
        $this->bake('2');
        $this->post(route('production.bom.unbuild', $this->bom), ['qty' => '5', 'warehouse_id' => $this->warehouse->id])->assertSessionHasErrors('qty');
        $this->assertSame(0, ProductionOrder::query()->where('kind', ProductionOrder::KIND_UNBUILD)->count(), '⛔ মজুদ কম, অথচ আধখানা ভাঙার কাগজ থেকে গেল');

        $this->post(route('production.bom.unbuild', $this->bom), ['qty' => '1', 'warehouse_id' => $this->warehouse->id])->assertRedirect();
        $this->assertSame(1, ProductionOrder::query()->where('kind', ProductionOrder::KIND_UNBUILD)->count());
        $this->get(route('production.bom.show', $this->bom))->assertOk()->assertSee(route('production.bom.unbuild', $this->bom), false);
    }

    public function test_a_rework_bom_must_take_its_own_product_and_its_order_fixes_the_goods(): void
    {
        $form = ['code' => 'BOM-R-FIX', 'product_id' => $this->cake->id, 'yield_qty' => '1', 'is_active' => '1', 'purpose' => Bom::REWORK,
            'lines' => [['product_id' => $this->glaze->id, 'kind' => BomLine::INPUT, 'qty' => '1']]];
        $this->post(route('production.bom.store'), $form)->assertSessionHasErrors('lines');

        $form['lines'][] = ['product_id' => $this->cake->id, 'kind' => BomLine::INPUT, 'qty' => '1'];
        $this->post(route('production.bom.store'), $form)->assertRedirect();
        $fix = Bom::query()->where('code', 'BOM-R-FIX')->sole();
        $this->assertSame(Bom::REWORK, $fix->purpose);

        // ⛔ সাধারণ BOM-এ নিজের পণ্য এখনো নিষেধ
        $plain = $form;
        $plain['code'] = 'BOM-R-PLAIN';
        $plain['purpose'] = Bom::MAKE;
        $this->post(route('production.bom.store'), $plain)->assertSessionHasErrors('lines.1.product_id');

        $this->bake('4');
        $orders = app(ProductionOrders::class);
        $rework = $orders->release($orders->plan(['bom_id' => $fix->id, 'warehouse_id' => $this->warehouse->id, 'planned_qty' => '2']));
        $this->assertSame(ProductionOrder::KIND_REWORK, $rework->kind);
        $orders->issue($rework);
        $rework = $orders->receive($rework->fresh(), '2');

        // ২ খারাপ কেক ঢুকল, ২ সারানো কেক বেরোল — মজুদে কেক ৪ই, গ্লেজ ২ কম
        $this->assertSame(0, bccomp('4', app(StockService::class)->availableQty($this->cake, $this->warehouse), 4));
        $this->assertSame(0, bccomp('8', app(StockService::class)->availableQty($this->glaze, $this->warehouse), 4));
        $this->assertSame(ProductionOrder::DONE, $rework->status);

        // ⓘ MRP পুনর্কাজের BOM দেখে না — কেকের বানানোর হিসাব সাধারণ BOM থেকেই
        $plan = app(MaterialPlan::class)->run();
        $this->assertTrue(collect($plan['make'])->every(fn (array $r) => $r['bom']->purpose === Bom::MAKE));
    }

    public function test_a_rework_bom_cannot_be_taken_apart(): void
    {
        $fix = Bom::query()->create(['company_id' => $this->company->id, 'product_id' => $this->cake->id, 'code' => 'BOM-R-FIX2', 'version' => 1,
            'yield_qty' => '1', 'is_active' => true, 'purpose' => Bom::REWORK]);
        BomLine::query()->create(['bom_id' => $fix->id, 'product_id' => $this->cake->id, 'kind' => BomLine::INPUT, 'qty' => '1', 'scrap_percent' => '0']);

        $this->expectException(ValidationException::class);
        app(ProductionOrders::class)->unbuild($fix->id, '1', $this->warehouse->id);
    }
}
