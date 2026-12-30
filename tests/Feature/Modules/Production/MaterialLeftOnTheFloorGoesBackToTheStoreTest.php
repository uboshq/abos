<?php

declare(strict_types=1);

namespace Tests\Feature\Modules\Production;

use App\Core\Support\CompanyContext;
use App\Models\Company;
use App\Models\User;
use App\Modules\Accounts\Services\StandardChart;
use App\Modules\Inventory\Models\Batch;
use App\Modules\Inventory\Models\Product;
use App\Modules\Inventory\Models\Warehouse;
use App\Modules\Inventory\Services\CostLayerService;
use App\Modules\Inventory\Services\StockService;
use App\Modules\MasterData\Models\Unit;
use App\Modules\Production\Models\Bom;
use App\Modules\Production\Models\BomLine;
use App\Modules\Production\Models\ProductionOrder;
use App\Modules\Production\Models\ProductionOrderMove;
use App\Modules\Production\Services\LotGenealogy;
use App\Modules\Production\Services\MaterialPlan;
use App\Modules\Production\Services\ProductionOrders;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

/**
 * ⭐ প্রোডাকশন স্যুটের মান মেলানো — ৩০ ডিসেম্বর ২০২৬ (SAP PP, D365): কাঁচামাল ফেরত, বিকল্প কাঁচামাল, গুদামে আছে কি না, আর
 *   পরিকল্পনায় কবের মধ্যে কিনতে হবে। ⓘ ফেরতের কথা কোডের মাথায় আর রিপোর্টে ছিল, লেখার পথ ছিল না।
 */
final class MaterialLeftOnTheFloorGoesBackToTheStoreTest extends TestCase
{
    use RefreshDatabase;

    private Company $company;

    private Warehouse $warehouse;

    private int $unit;

    private Product $flour;

    private Product $other;

    private Product $sugar;

    private Product $cake;

    private Bom $bom;

    /** @var list<Batch> */
    private array $lots = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DemoSeeder::class);

        $this->company = Company::query()->where('code', 'TDEPOT')->firstOrFail();
        CompanyContext::set($this->company->id, $this->company->defaultBranch()?->id);
        $this->actingAs(User::query()->where('email', 'owner@abos.test')->firstOrFail());
        $this->warehouse = Warehouse::query()->where('is_default', true)->firstOrFail();
        $this->unit = (int) Unit::query()->where('code', 'PCS')->value('id');

        $this->flour = $this->product('GB-FLOUR', true);
        $this->other = $this->product('GB-OTHER');
        $this->sugar = $this->product('GB-SUGAR');
        $this->cake = $this->product('GB-CAKE');

        // ময়দার দুই লট, দুই দরে — ৬টা ৪০-এ (আগে মেয়াদ শেষ), ২৪টা ৫০-এ
        foreach ([['GB-1', '6', '40', 2], ['GB-2', '24', '50', 6]] as [$no, $qty, $rate, $months]) {
            $lot = Batch::query()->create(['product_id' => $this->flour->id, 'batch_no' => $no, 'expiry_date' => now()->addMonths($months)->toDateString()]);
            app(StockService::class)->move(product: $this->flour, warehouse: $this->warehouse, sourceType: 'opening', sourceId: $lot->id, floor: $qty, batch: $lot);
            app(CostLayerService::class)->receive(product: $this->flour, qty: $qty, unitCost: $rate, sourceType: 'opening', sourceId: $lot->id, batch: $lot);
            $this->lots[] = $lot;
        }
        $this->stockUp($this->sugar, '20', '100');
        $this->stockUp($this->other, '40', '30');

        // এক কেক = ২ ময়দা + ১ চিনি; ময়দা না থাকলে অন্য ময়দা, ১-এর বদলে ২
        $this->bom = Bom::query()->create(['company_id' => $this->company->id, 'product_id' => $this->cake->id, 'code' => 'BOM-GB', 'version' => 1,
            'yield_qty' => '1', 'is_active' => true, 'purpose' => Bom::MAKE]);
        BomLine::query()->create(['bom_id' => $this->bom->id, 'product_id' => $this->flour->id, 'kind' => BomLine::INPUT, 'qty' => '2', 'scrap_percent' => '0',
            'substitute_product_id' => $this->other->id, 'substitute_ratio' => '2']);
        BomLine::query()->create(['bom_id' => $this->bom->id, 'product_id' => $this->sugar->id, 'kind' => BomLine::INPUT, 'qty' => '1', 'scrap_percent' => '0']);
    }

    private function product(string $code, bool $lots = false): Product
    {
        return Product::query()->create(['code' => $code, 'name_en' => $code, 'name_bn' => $code, 'unit_id' => $this->unit, 'is_active' => true, 'track_batch' => $lots]);
    }

    private function stockUp(Product $product, string $qty, string $rate): void
    {
        app(StockService::class)->move(product: $product, warehouse: $this->warehouse, sourceType: 'opening', sourceId: 1, floor: $qty);
        app(CostLayerService::class)->receive(product: $product, qty: $qty, unitCost: $rate, sourceType: 'opening', sourceId: 1);
    }

    private function released(string $qty = '5'): ProductionOrder
    {
        $orders = app(ProductionOrders::class);

        return $orders->release($orders->plan(['bom_id' => $this->bom->id, 'warehouse_id' => $this->warehouse->id, 'planned_qty' => $qty]));
    }

    private function onHand(Product $product): string
    {
        return app(StockService::class)->availableQty($product, $this->warehouse);
    }

    private function same(string $want, string $got, string $why = ''): void
    {
        $this->assertSame(0, bccomp($want, $got, 4), "{$why} — চাই {$want}, পেলাম {$got}");
    }

    /** চলতি কাজের খাতার বাকি — এই আদেশের চলাচল আর বন্ধ মিলে */
    private function bookWip(ProductionOrder $order): string
    {
        $account = StandardChart::accountFor(StandardChart::WORK_IN_PROGRESS)->id;

        return bcadd((string) DB::table('ledger_entries')->where('account_id', $account)->where('document_no', $order->document_no)
            ->selectRaw('COALESCE(SUM(debit - credit), 0) as t')->value('t'), '0', 4);
    }

    public function test_what_was_left_goes_back_to_its_own_lot_at_the_cost_it_left_with(): void
    {
        $order = app(ProductionOrders::class)->issue($this->released()); // ময়দা ১০: ৬ × ৪০ + ৪ × ৫০ = ৪৪০; চিনি ৫ × ১০০
        $this->same('940', (string) $order->material_cost, 'দেওয়ার খরচ');

        $this->post(route('production.order.giveback', $order), [
            'back' => [$this->flour->id => [$this->lots[1]->id => '3'], $this->sugar->id => [0 => '1']], 'note' => 'বেঁচে গেছে',
        ])->assertSessionHasNoErrors()->assertRedirect(route('production.order.show', $order));

        $order = $order->fresh();
        // গড় দর ৪৪ × ৩ = ১৩২, চিনি ১০০
        $this->same('708', (string) $order->material_cost, 'ফেরতের পর আদেশের খরচ');
        $this->same('708', $this->bookWip($order), 'খাতার চলতি কাজ আদেশের সাথে মেলে না');
        $this->same('23', $this->onHand($this->flour), 'গুদামের ময়দা');
        $this->same('16', $this->onHand($this->sugar), 'গুদামের চিনি');
        $this->assertSame(ProductionOrder::IN_PROGRESS, $order->status);

        $floor = collect(app(ProductionOrders::class)->onTheFloor($order))->mapWithKeys(fn (array $r) => [$r['product']->code.'|'.($r['batch']?->batch_no ?? '-') => $r['qty']]);
        $this->same('6', $floor['GB-FLOUR|GB-1'], 'অছোঁয়া লট');
        $this->same('1', $floor['GB-FLOUR|GB-2'], 'ফেরত লট');
        $this->same('4', $floor['GB-SUGAR|-'], 'লট ছাড়া চিনি');

        $this->get(route('production.order.show', $order))->assertOk()->assertSee('data-give-back', false)->assertSee(__('production::field.move_return'));
    }

    public function test_no_more_comes_back_than_is_on_the_floor_and_nothing_moves_when_refused(): void
    {
        $order = app(ProductionOrders::class)->issue($this->released());
        $before = $this->onHand($this->sugar);

        // দ্বিতীয় সারিটা বেশি — প্রথমটাও ফেরে না
        $this->from(route('production.order.show', $order))->post(route('production.order.giveback', $order), [
            'back' => [$this->sugar->id => [0 => '2'], $this->flour->id => [$this->lots[0]->id => '6.5']],
        ])->assertSessionHasErrors('back');

        $this->same($before, $this->onHand($this->sugar), '⛔ অর্ধেক ফেরত লেখা হয়ে গেল');
        $this->assertSame(0, $order->moves()->where('kind', ProductionOrderMove::RETURN)->count());

        // অন্য লটের নম্বরে বা দেওয়াই হয়নি এমন পণ্যে নয়
        foreach ([[$this->flour->id, null], [$this->other->id, null]] as [$product, $batch]) {
            try {
                app(ProductionOrders::class)->returnMaterials($order, [['product_id' => $product, 'batch_id' => $batch, 'qty' => '1']]);
                $this->fail('⛔ মেঝেতে নেই এমন মাল ফেরত নেওয়া হলো');
            } catch (ValidationException $e) {
                $this->assertArrayHasKey('back', $e->errors());
            }
        }
    }

    public function test_when_everything_comes_back_the_order_can_be_cancelled_and_the_lot_was_never_used(): void
    {
        $orders = app(ProductionOrders::class);
        $order = $orders->issue($this->released());
        $all = array_map(fn (array $r): array => ['product_id' => (int) $r['product']->id, 'batch_id' => $r['batch']?->id, 'qty' => $r['qty']], $orders->onTheFloor($order));
        $order = $orders->returnMaterials($order, $all);

        $this->assertSame(ProductionOrder::RELEASED, $order->status);
        $this->same('0', (string) $order->material_cost, '⛔ সব ফিরেও খরচ রয়ে গেল');
        $this->same('0', $this->bookWip($order), '⛔ সব ফিরেও চলতি কাজে টাকা');
        $this->same('30', $this->onHand($this->flour));
        $this->assertSame([], app(LotGenealogy::class)->forward($this->lots[0])['used_in'], '⛔ ফেরত যাওয়া লট ফেরত-ডাকার তালিকায়');
        $this->assertSame(ProductionOrder::CANCELLED, $orders->cancel($order)->status);
    }

    public function test_the_lot_tree_counts_only_what_was_really_used(): void
    {
        $orders = app(ProductionOrders::class);
        $order = $orders->issue($this->released());
        $orders->returnMaterials($order, [['product_id' => $this->flour->id, 'batch_id' => $this->lots[1]->id, 'qty' => '3']]);

        $this->same('1', app(LotGenealogy::class)->forward($this->lots[1])['used_in'][0]['qty'], 'লট থেকে সত্যিই খরচ');
    }

    public function test_a_substitute_counts_toward_the_need_and_its_price_is_a_price_difference(): void
    {
        $order = $this->released();
        // ময়দা ৪ + অন্য ময়দা ১২ (= ময়দার ৬) — মিলে ১০, আর চিনি ৫
        $this->post(route('production.order.issue', $order), ['lines' => [$this->flour->id => '4', $this->other->id => '12', $this->sugar->id => '5']])->assertSessionHasNoErrors();

        $rows = collect(app(ProductionOrders::class)->materialRows($order->fresh()))->keyBy(fn (array $r) => $r['product']->code);
        $this->same('0', $rows['GB-FLOUR']['left'], '⛔ বিকল্প দেওয়ার পরেও মূলটা বাকি');
        $this->same('12', $rows['GB-FLOUR']['sub_issued']);

        $orders = app(ProductionOrders::class);
        $closed = $orders->close($orders->receive($order->fresh(), '5'));
        $this->same('0', (string) $closed->variance_qty, '⛔ ঠিক পরিমাণ লাগার পরেও পরিমাণের পার্থক্য');
        $this->same((string) $closed->variance, (string) $closed->variance_price, 'পুরো ফারাকটা দামের');
        $this->same('0', $this->bookWip($closed));
    }

    public function test_the_page_and_the_release_say_what_is_short_in_the_store(): void
    {
        $orders = app(ProductionOrders::class);
        $order = $orders->plan(['bom_id' => $this->bom->id, 'warehouse_id' => $this->warehouse->id, 'planned_qty' => '25']); // ময়দা ৫০ লাগে, আছে ৩০; চিনি ২৫, আছে ২০

        $this->get(route('production.order.show', $order))->assertOk()->assertSee('data-short="GB-FLOUR"', false)->assertSee('data-short="GB-SUGAR"', false);
        $this->post(route('production.order.release', $order))->assertSessionHas('notice', fn (string $n) => str_contains($n, 'GB-FLOUR 20') && str_contains($n, 'GB-SUGAR 5'));
        $this->assertSame(ProductionOrder::RELEASED, $order->fresh()->status, '⛔ কম থাকলে বলা, আটকানো নয়');

        $this->post(route('production.order.release', $this->planned()))->assertSessionMissing('notice');
    }

    private function planned(): ProductionOrder
    {
        return app(ProductionOrders::class)->plan(['bom_id' => $this->bom->id, 'warehouse_id' => $this->warehouse->id, 'planned_qty' => '1']);
    }

    public function test_the_plan_says_by_when_to_order(): void
    {
        $this->sugar->update(['lead_days' => 7]);
        $this->flour->update(['lead_days' => 1]);
        $orders = app(ProductionOrders::class);
        $orders->plan(['bom_id' => $this->bom->id, 'warehouse_id' => $this->warehouse->id, 'planned_qty' => '25', 'planned_on' => now()->addDays(5)->toDateString()]);

        $buy = collect(app(MaterialPlan::class)->run()['buy'])->keyBy(fn (array $r) => $r['product']->code);

        $this->assertSame(now()->addDays(5)->toDateString(), $buy['GB-SUGAR']['need_by']);
        $this->assertSame(now()->subDays(2)->toDateString(), $buy['GB-SUGAR']['start_by']);
        $this->assertTrue($buy['GB-SUGAR']['late'], '⛔ ৭ দিন লাগে, ৫ দিন পরে দরকার — দেরি');
        $this->assertFalse($buy['GB-FLOUR']['late']);
        $this->get(route('production.mrp.index'))->assertOk()->assertSee('data-mrp-late', false);
    }

    public function test_the_bom_keeps_its_substitute_and_refuses_one_that_is_already_a_line(): void
    {
        $lines = fn (int $substitute): array => ['code' => 'BOM-GB2', 'product_id' => $this->cake->id, 'yield_qty' => '1', 'is_active' => '1', 'lines' => [
            ['product_id' => $this->flour->id, 'kind' => BomLine::INPUT, 'qty' => '1', 'substitute_product_id' => $substitute, 'substitute_ratio' => '1.5'],
            ['product_id' => $this->sugar->id, 'kind' => BomLine::INPUT, 'qty' => '1'],
        ]];

        $this->post(route('production.bom.store'), $lines($this->sugar->id))->assertSessionHasErrors('lines');
        $this->post(route('production.bom.store'), $lines($this->cake->id))->assertSessionHasErrors('lines');
        $this->post(route('production.bom.store'), $lines($this->other->id))->assertSessionHasNoErrors();

        $bom = Bom::query()->where('code', 'BOM-GB2')->firstOrFail();
        $line = $bom->lines->firstWhere('product_id', $this->flour->id);
        $this->assertSame($this->other->id, (int) $line->substitute_product_id);
        $this->same('1.5', (string) $line->substitute_ratio);
        $this->get(route('production.bom.show', $bom))->assertOk()->assertSee('data-bom-substitute', false);

        $this->post(route('production.bom.version', $bom))->assertSessionHasNoErrors();
        $copy = Bom::query()->where('code', 'BOM-GB2')->where('version', 2)->firstOrFail()->lines->firstWhere('product_id', $this->flour->id);
        $this->assertSame($this->other->id, (int) $copy->substitute_product_id, '⛔ নতুন সংস্করণে বিকল্প হারাল');
    }
}
