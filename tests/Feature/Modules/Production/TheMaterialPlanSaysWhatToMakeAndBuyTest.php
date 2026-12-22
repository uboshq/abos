<?php

declare(strict_types=1);

namespace Tests\Feature\Modules\Production;

use App\Core\Support\CompanyContext;
use App\Models\Company;
use App\Models\User;
use App\Modules\Inventory\Models\Product;
use App\Modules\Inventory\Models\Warehouse;
use App\Modules\Inventory\Services\CostLayerService;
use App\Modules\Inventory\Services\StockService;
use App\Modules\Production\Models\Bom;
use App\Modules\Production\Models\BomLine;
use App\Modules\Production\Models\ProductionOrder;
use App\Modules\Production\Services\MaterialPlan;
use App\Modules\Production\Services\ProductionOrders;
use App\Modules\Purchase\Models\PurchaseRequisition;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * ⭐ প্রোডাকশন স্যুট ধাপ ৩ — MRP (২২ ডিসেম্বর ২০২৬): চাহিদা + ন্যূনতম মজুদ − হাতে − আসছে, BOM-এর প্রতিটা স্তর ধরে;
 *   খোলা উৎপাদন আদেশ তৈরি মালে "আসছে", কাঁচামালে "লাগবে"; এক চাপে পরিকল্পিত আদেশ আর খসড়া ক্রয়ের চাহিদাপত্র।
 */
final class TheMaterialPlanSaysWhatToMakeAndBuyTest extends TestCase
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
        $this->unit = (int) \App\Modules\MasterData\Models\Unit::query()->where('code', 'PCS')->value('id');
    }

    private function product(string $code, string $min = '0', string $onHand = '0', string $rate = '10'): Product
    {
        $product = Product::query()->create(['code' => $code, 'name_en' => $code, 'name_bn' => $code, 'unit_id' => $this->unit, 'is_active' => true,
            'track_batch' => false, 'reorder_level' => $min, 'purchase_price' => $rate]);

        if (bccomp($onHand, '0', 4) > 0) {
            app(StockService::class)->move(product: $product, warehouse: $this->warehouse, sourceType: 'opening', sourceId: 1, floor: $onHand);
            app(CostLayerService::class)->receive(product: $product, qty: $onHand, unitCost: $rate, sourceType: 'opening', sourceId: 1);
        }

        return $product;
    }

    /** @param list<array{0: Product, 1: string, 2?: string}> $inputs */
    private function bom(Product $made, string $yield, array $inputs): Bom
    {
        $bom = Bom::query()->create(['product_id' => $made->id, 'code' => 'B-'.$made->code, 'yield_qty' => $yield, 'is_active' => true]);
        foreach ($inputs as $i => $in) {
            BomLine::query()->create(['bom_id' => $bom->id, 'product_id' => $in[0]->id, 'kind' => BomLine::INPUT, 'qty' => $in[1], 'scrap_percent' => $in[2] ?? '0', 'sort' => $i]);
        }

        return $bom;
    }

    /** @param list<array<string, mixed>> $rows */
    private function net(array $rows, Product $product): string
    {
        foreach ($rows as $row) {
            if ((int) $row['product']->id === (int) $product->id) {
                return (string) $row['net'];
            }
        }

        $this->fail('⛔ '.$product->code.' হিসাবেই নেই');
    }

    public function test_minimum_stock_less_what_is_on_hand_is_made_and_its_materials_bought(): void
    {
        $flour = $this->product('MRP-FLOUR', '50', '100');
        $sugar = $this->product('MRP-SUGAR', '0', '50');
        $biscuit = $this->product('MRP-BISCUIT', '30');
        $this->bom($biscuit, '10', [[$flour, '20', '5'], [$sugar, '5']]);

        $plan = app(MaterialPlan::class)->run();

        // বিস্কুট ৩০ বানাতে হবে → ময়দা ২১ × ৩ = ৬৩, + ন্যূনতম ৫০ − হাতে ১০০ = ১৩ কিনতে; চিনি ১৫ − ৫০ → কিছু নয়
        $this->assertSame(0, bccomp('30', $this->net($plan['make'], $biscuit), 4));
        $this->assertSame(0, bccomp('13', $this->net($plan['buy'], $flour), 4), '⛔ ময়দার ঘাটতি অপচয় আর ন্যূনতম মজুদ মেনে নয়');
        $this->assertSame(0, bccomp('0', $this->net($plan['buy'], $sugar), 4));
        $this->assertSame(0, bccomp('130', $plan['total'], 4), '⛔ আনুমানিক খরচ ১৩ × ১০ নয়');

        $this->get(route('production.mrp.index'))->assertOk()->assertSee('MRP-FLOUR')->assertSee('MRP-BISCUIT');
    }

    public function test_a_semi_finished_good_is_made_from_its_own_bom_once_all_its_demand_is_in(): void
    {
        $sugar = $this->product('MRP-SUGAR2', '45', '50');
        $dough = $this->product('MRP-DOUGH');
        $cake = $this->product('MRP-CAKE', '5');
        $tart = $this->product('MRP-TART', '2');
        $this->bom($dough, '1', [[$sugar, '1']]);
        $this->bom($cake, '1', [[$dough, '2']]);
        $this->bom($tart, '1', [[$dough, '1']]);

        $plan = app(MaterialPlan::class)->run();

        // কেক ৫ → ময়ান ১০, টার্ট ২ → ময়ান ২ = ১২ ময়ান বানাতে; চিনি ১২ + ৪৫ − ৫০ = ৭ কিনতে
        $this->assertSame(0, bccomp('12', $this->net($plan['make'], $dough), 4), '⛔ আধা-তৈরি মালের চাহিদা সব স্তর থেকে জমেনি');
        $this->assertSame(0, bccomp('7', $this->net($plan['buy'], $sugar), 4));
    }

    public function test_an_open_order_is_coming_in_for_its_good_and_still_needs_its_materials(): void
    {
        $flour = $this->product('MRP-FLOUR3', '0', '10');
        $bread = $this->product('MRP-BREAD', '30');
        $bom = $this->bom($bread, '10', [[$flour, '10']]);
        app(ProductionOrders::class)->plan(['bom_id' => $bom->id, 'warehouse_id' => $this->warehouse->id, 'planned_qty' => '10']);

        $plan = app(MaterialPlan::class)->run();

        // রুটি ৩০ − আসছে ১০ = ২০ বানাতে → ময়দা ২০; খোলা আদেশে আরও ১০ দেওয়া বাকি → ৩০ − হাতে ১০ = ২০ কিনতে
        $this->assertSame(0, bccomp('20', $this->net($plan['make'], $bread), 4));
        $this->assertSame(0, bccomp('20', $this->net($plan['buy'], $flour), 4), '⛔ খোলা আদেশের বাকি কাঁচামাল হিসাবে নেই');
    }

    public function test_one_press_plans_the_orders_and_one_press_drafts_the_purchase(): void
    {
        $flour = $this->product('MRP-FLOUR4', '50', '100');
        $biscuit = $this->product('MRP-BISCUIT4', '30');
        $this->bom($biscuit, '10', [[$flour, '20', '5']]);

        $this->post(route('production.mrp.make'), ['warehouse_id' => $this->warehouse->id])->assertSessionHasNoErrors();
        $order = ProductionOrder::query()->where('product_id', $biscuit->id)->firstOrFail();
        $this->assertSame(ProductionOrder::PLANNED, $order->status);
        $this->assertSame(0, bccomp('30', (string) $order->planned_qty, 4));
        $this->post(route('production.mrp.make'), ['warehouse_id' => $this->warehouse->id])->assertSessionHasErrors('make');

        // আদেশ এখন খোলা — বিস্কুট আর বানাতে নেই, কিন্তু তার ময়দা (৬৩) লাগবেই: ৬৩ + ৫০ − ১০০ = ১৩
        $this->post(route('production.mrp.buy'))->assertSessionHasNoErrors();
        $pr = PurchaseRequisition::query()->latest('id')->with('lines')->firstOrFail();
        $this->assertSame((int) $flour->id, (int) $pr->lines->first()->product_id);
        $this->assertSame(0, bccomp('13', (string) $pr->lines->first()->qty, 4));

        // ⛔ দ্বিতীয় পাতা থেকে আবার "কিনুন" (ভিন্ন `_once`, এখানে কোনোটাই নেই) — খোলা প্রস্তাব "আসছে", তাই নতুন প্রস্তাব নয়
        $count = PurchaseRequisition::query()->count();
        $this->post(route('production.mrp.buy'))->assertSessionHasErrors('buy');
        $this->assertSame($count, PurchaseRequisition::query()->count(), '⛔ একই ঘাটতির দ্বিতীয় ক্রয়-প্রস্তাব');
        $this->get(route('production.mrp.index'))->assertOk();
    }
}
