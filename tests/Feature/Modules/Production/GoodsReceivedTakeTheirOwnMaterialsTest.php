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
use App\Modules\Production\Services\ProductionOrders;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

/**
 * ⭐ Backflush — BOM-এ চালু থাকলে তৈরি মাল নেওয়ার সময় কাঁচামাল নিজে কাটে: যতটা বানানো হলো ততটার জন্য, আগে হাতে দেওয়াটা বাদ,
 *   লট আগে-মেয়াদ-আগে; মজুদ কম থাকলে কিছুই নড়ে না (প্রোডাকশন স্যুট দ্বিতীয় ভাগ, ২৩ ডিসেম্বর ২০২৬)।
 */
final class GoodsReceivedTakeTheirOwnMaterialsTest extends TestCase
{
    use RefreshDatabase;

    private Company $company;

    private Warehouse $warehouse;

    private Product $flour;

    private Product $sugar;

    private Product $cake;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DemoSeeder::class);

        $this->company = Company::query()->where('code', 'TDEPOT')->firstOrFail();
        CompanyContext::set($this->company->id, $this->company->defaultBranch()?->id);
        $this->actingAs(User::query()->where('email', 'owner@abos.test')->firstOrFail());

        $this->warehouse = Warehouse::query()->where('is_default', true)->firstOrFail();
        $unit = (int) Unit::query()->where('code', 'PCS')->value('id');
        $make = fn (string $code, bool $lots): Product => Product::query()->create(['code' => $code, 'name_en' => $code, 'name_bn' => $code,
            'unit_id' => $unit, 'is_active' => true, 'track_batch' => $lots]);
        $this->flour = $make('PRD-B-FLOUR', true);
        $this->sugar = $make('PRD-B-SUGAR', false);
        $this->cake = $make('PRD-B-CAKE', false);

        foreach ([['FB-LATE', 9], ['FB-SOON', 2]] as [$no, $months]) {
            $lot = Batch::query()->create(['product_id' => $this->flour->id, 'batch_no' => $no, 'expiry_date' => now()->addMonths($months)->toDateString()]);
            app(StockService::class)->move(product: $this->flour, warehouse: $this->warehouse, sourceType: 'opening', sourceId: $lot->id, floor: '10', batch: $lot);
            app(CostLayerService::class)->receive(product: $this->flour, qty: '10', unitCost: '40', sourceType: 'opening', sourceId: $lot->id, batch: $lot);
        }
        app(StockService::class)->move(product: $this->sugar, warehouse: $this->warehouse, sourceType: 'opening', sourceId: 1, floor: '3');
        app(CostLayerService::class)->receive(product: $this->sugar, qty: '3', unitCost: '100', sourceType: 'opening', sourceId: 1);
    }

    private function order(bool $backflush, string $qty = '10'): ProductionOrder
    {
        $bom = Bom::query()->create(['company_id' => $this->company->id, 'product_id' => $this->cake->id, 'code' => 'BOM-CAKE-'.($backflush ? 'B' : 'H'),
            'version' => 1, 'yield_qty' => '1', 'is_active' => true, 'backflush' => $backflush]);
        BomLine::query()->create(['bom_id' => $bom->id, 'product_id' => $this->flour->id, 'kind' => BomLine::INPUT, 'qty' => '1', 'scrap_percent' => '0']);
        BomLine::query()->create(['bom_id' => $bom->id, 'product_id' => $this->sugar->id, 'kind' => BomLine::INPUT, 'qty' => '0.2', 'scrap_percent' => '0']);
        $orders = app(ProductionOrders::class);

        return $orders->release($orders->plan(['bom_id' => $bom->id, 'warehouse_id' => $this->warehouse->id, 'planned_qty' => $qty]));
    }

    private function issued(ProductionOrder $order, Product $product): string
    {
        return (string) $order->moves()->where('kind', ProductionOrderMove::ISSUE)->where('product_id', $product->id)->get()
            ->reduce(fn (string $s, ProductionOrderMove $m) => bcadd($s, (string) $m->qty, 4), '0');
    }

    public function test_receiving_on_a_released_order_takes_the_materials_for_what_was_made_soonest_lot_first(): void
    {
        $order = $this->order(true);
        $order = app(ProductionOrders::class)->receive($order, '4');

        $this->assertSame(ProductionOrder::IN_PROGRESS, $order->status);
        $this->assertSame(0, bccomp('4', $order->made_qty, 4));
        $this->assertSame(0, bccomp('4', $this->issued($order, $this->flour), 4));
        $this->assertSame(0, bccomp('0.8', $this->issued($order, $this->sugar), 4));
        $lot = $order->lots()->where('direction', ProductionOrderLot::IN)->sole();
        $this->assertSame('FB-SOON', $lot->batch->batch_no, '⛔ আগে মেয়াদ শেষের লট আগে কাটার কথা');

        // বাকি ৬ — শেষ গ্রহণে বাকিটাই কাটে, পয়সাসহ সব চলতি কাজ থেকে মজুদে
        $order = app(ProductionOrders::class)->receive($order, '6');
        $this->assertSame(ProductionOrder::DONE, $order->status);
        $this->assertSame(0, bccomp('10', $this->issued($order, $this->flour), 4));
        $this->assertSame(0, bccomp('2', $this->issued($order, $this->sugar), 4));
    }

    public function test_what_was_issued_by_hand_is_not_taken_twice(): void
    {
        $order = $this->order(true);
        app(ProductionOrders::class)->issue($order, [$this->flour->id => '7']);

        $order = app(ProductionOrders::class)->receive($order->fresh(), '10');

        $this->assertSame(0, bccomp('10', $this->issued($order, $this->flour), 4), '⛔ হাতে দেওয়া ৭ + নিজে কাটা ৩ = ১০ হওয়ার কথা');
        $this->assertSame(0, bccomp('2', $this->issued($order, $this->sugar), 4));
    }

    public function test_short_stock_moves_nothing_at_all(): void
    {
        $order = $this->order(true, '20');

        try {
            app(ProductionOrders::class)->receive($order, '20');
            $this->fail('⛔ চিনি ৩, লাগে ৪ — গ্রহণ হয়ে গেল');
        } catch (ValidationException) {
        }

        $order = $order->fresh();
        $this->assertSame(ProductionOrder::RELEASED, $order->status);
        $this->assertSame(0, bccomp('0', (string) $order->made_qty, 4));
        $this->assertSame(0, $order->moves()->count(), '⛔ আধখানা লেনদেন — ময়দা কাটা হয়ে গেছে অথচ মাল ওঠেনি');
    }

    public function test_a_bom_without_backflush_still_asks_for_the_materials_by_hand(): void
    {
        $order = $this->order(false);

        try {
            app(ProductionOrders::class)->receive($order, '4');
            $this->fail('⛔ Backflush বন্ধ, অথচ ছাড়া আদেশে মাল উঠল');
        } catch (ValidationException) {
        }
        $this->assertSame(0, $order->moves()->count());
    }

    public function test_the_switch_is_set_on_the_bom_screen_and_kept_by_a_new_version(): void
    {
        $form = ['code' => 'BOM-SCREEN', 'product_id' => $this->cake->id, 'yield_qty' => '1', 'is_active' => '1', 'backflush' => '1',
            'lines' => [['product_id' => $this->flour->id, 'kind' => BomLine::INPUT, 'qty' => '1']]];
        $this->post(route('production.bom.store'), $form)->assertRedirect();
        $bom = Bom::query()->where('code', 'BOM-SCREEN')->sole();
        $this->assertTrue($bom->backflush);
        $this->get(route('production.bom.show', $bom))->assertOk()->assertSee('data-bom-backflush="on"', false);

        $this->post(route('production.bom.version', $bom))->assertRedirect();
        $this->assertTrue(Bom::query()->where('code', 'BOM-SCREEN')->where('version', 2)->sole()->backflush);

        // ছাড়া আদেশের পাতায় "তৈরি মাল নিন" — কাঁচামাল আগে না দিয়েও
        $order = $this->order(true);
        $this->get(route('production.order.show', $order))->assertOk()->assertSee(route('production.order.receive', $order), false);
    }
}
