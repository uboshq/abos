<?php

declare(strict_types=1);

namespace Tests\Feature\Modules\Production;

use App\Core\Services\DataScope;
use App\Core\Support\CompanyContext;
use App\Models\Branch;
use App\Models\Company;
use App\Models\User;
use App\Modules\Inventory\Models\Batch;
use App\Modules\Inventory\Models\Product;
use App\Modules\Inventory\Models\StockMovement;
use App\Modules\Inventory\Models\Warehouse;
use App\Modules\Inventory\Services\CostLayerService;
use App\Modules\Inventory\Services\StockService;
use App\Modules\MasterData\Models\Unit;
use App\Modules\Production\Http\Controllers\BomController;
use App\Modules\Production\Models\Bom;
use App\Modules\Production\Models\BomLine;
use App\Modules\Production\Models\ProductionOrder;
use App\Modules\Production\Services\LotGenealogy;
use App\Modules\Production\Services\ProductionOrders;
use App\Modules\Restaurant\Models\DiningTable;
use App\Modules\Restaurant\Services\FloorBoard;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * ⛔ কারখানার কোম্পানি-জোড়া কাজ শাখার দেয়ালের ওপারেও দেখে — ২২ ডিসেম্বরের নিয়ম, শাখা-দেয়ালের পরে আসা কাজে (২৪ ডিসেম্বর ২০২৬)।
 *
 * হেডারে এক শাখা বাছা থাকলে দেয়াল মালিকের উপরেও বসে ([[DataScope::viewedBranch()]])। আদেশ (ProductionOrder) নতুন দেয়ালে —
 * তখন: খারাপ লটের গাছে অন্য শাখার আদেশ আর বিক্রি বাদ পড়ত (ফেরানো অসম্পূর্ণ), অন্য শাখার আদেশে চলা BOM "কোথাও চলেনি" বলত (সারি বদলে
 * যেত), আর নিজের শাখার নাম দিয়ে চাওয়া রেস্তোরাঁর টেবিল-বোর্ড ফাঁকা আসত।
 */
final class TheFactoryWorkLooksPastTheBranchWallTest extends TestCase
{
    use RefreshDatabase;

    private Company $company;

    private Branch $here;

    private Branch $there;

    private User $owner;

    private Warehouse $warehouse;

    private Product $flour;

    private Product $salt;

    private Product $dough;

    private Product $biscuit;

    private Batch $flourOld;

    private Batch $flourNew;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DemoSeeder::class);

        $this->company = Company::query()->where('code', 'TDEPOT')->firstOrFail();
        $this->here = Branch::query()->withoutGlobalScopes()->where('company_id', $this->company->id)->where('code', 'MMS')->firstOrFail();
        $this->there = Branch::query()->withoutGlobalScopes()->where('company_id', $this->company->id)->where('code', 'NTK')->firstOrFail();
        CompanyContext::set($this->company->id, $this->here->id);
        $this->owner = User::query()->where('email', 'owner@abos.test')->firstOrFail();
        $this->actingAs($this->owner);

        $this->warehouse = Warehouse::query()->where('is_default', true)->firstOrFail();
        $unit = (int) Unit::query()->where('code', 'PCS')->value('id');
        $make = fn (string $code, bool $lots): Product => Product::query()->create(['code' => $code, 'name_en' => $code, 'name_bn' => $code,
            'unit_id' => $unit, 'is_active' => true, 'track_batch' => $lots]);
        $this->flour = $make('PRD-G-FLOUR', true);
        $this->salt = $make('PRD-G-SALT', false);
        $this->dough = $make('PRD-G-DOUGH', true);
        $this->biscuit = $make('PRD-G-BISCUIT', true);

        // ⓘ ময়দার দুই লট — পুরনোটা আগে মেয়াদ শেষ, তাই FEFO সেটাই আগে দেয়
        [$this->flourOld, $this->flourNew] = array_map(function (array $l): Batch {
            $batch = Batch::query()->create(['product_id' => $this->flour->id, 'batch_no' => $l[0], 'expiry_date' => now()->addMonths($l[1])->toDateString()]);
            app(StockService::class)->move(product: $this->flour, warehouse: $this->warehouse, sourceType: 'opening', sourceId: $batch->id, floor: '6', batch: $batch);
            app(CostLayerService::class)->receive(product: $this->flour, qty: '6', unitCost: '40', sourceType: 'opening', sourceId: $batch->id, batch: $batch);

            return $batch;
        }, [['FL-OLD', 2], ['FL-NEW', 9]]);
        app(StockService::class)->move(product: $this->salt, warehouse: $this->warehouse, sourceType: 'opening', sourceId: 1, floor: '50');
        app(CostLayerService::class)->receive(product: $this->salt, qty: '50', unitCost: '5', sourceType: 'opening', sourceId: 1);
    }

    /** @param  list<array{Product, string}>  $inputs */
    private function makeIn(Product $output, array $inputs, string $qty): ProductionOrder
    {
        $bom = Bom::query()->create(['company_id' => $this->company->id, 'product_id' => $output->id, 'code' => 'BOM-'.$output->code, 'version' => 1, 'yield_qty' => '1', 'is_active' => true]);
        foreach ($inputs as [$product, $per]) {
            BomLine::query()->create(['bom_id' => $bom->id, 'product_id' => $product->id, 'kind' => BomLine::INPUT, 'qty' => $per, 'scrap_percent' => '0']);
        }
        $orders = app(ProductionOrders::class);
        $order = $orders->release($orders->plan(['bom_id' => $bom->id, 'warehouse_id' => $this->warehouse->id, 'planned_qty' => $qty]));
        $orders->issue($order);

        return $orders->receive($order->fresh(), $qty);
    }

    /** মালিক হেডারে এই শাখা বাছলেন — দেয়াল এখন তাঁর উপরেও */
    private function pickHere(): void
    {
        $this->owner->forceFill(['current_company_id' => $this->company->id, 'current_branch_id' => $this->here->id, 'view_all_branches' => false])->save();
        app(DataScope::class)->forget();
    }

    public function test_a_lot_tree_and_a_bom_in_use_reach_the_order_and_the_sale_of_another_branch(): void
    {
        $doughOrder = $this->makeIn($this->dough, [[$this->flour, '1'], [$this->salt, '0.1']], '10');
        $biscuitOrder = $this->makeIn($this->biscuit, [[$this->dough, '2']], '5');
        $biscuitLot = Batch::query()->where('product_id', $this->biscuit->id)->sole();
        app(StockService::class)->issue(product: $this->biscuit, warehouse: $this->warehouse, sourceType: 'sales_invoice', sourceId: 78,
            qty: '3', documentNo: 'INV-WALL-78');

        // ⓘ বিস্কুটের আদেশ আর তার বিক্রি অন্য শাখার
        ProductionOrder::acrossBranches()->whereKey($biscuitOrder->id)->update(['branch_id' => $this->there->id]);
        StockMovement::query()->withoutGlobalScopes(StockService::VIEW_WALLS)->where('document_no', 'INV-WALL-78')->update(['branch_id' => $this->there->id]);
        $this->pickHere();
        $this->assertNull(ProductionOrder::query()->find($biscuitOrder->id), 'ⓘ পরীক্ষার শর্ত: পর্দায় অন্য শাখার আদেশ দেখা যায় না');

        $genealogy = app(LotGenealogy::class);
        $back = $genealogy->backward($biscuitLot);
        $this->assertCount(1, $back['made_by'], '⛔ অন্য শাখার আদেশে বানানো লটের পেছনের গাছ ফাঁকা — কোন ময়দা গেছে জানা যায় না।');
        $this->assertSame($biscuitOrder->id, $back['made_by'][0]['order']->id);

        $ahead = $genealogy->forward($this->flourNew);
        $this->assertSame($doughOrder->id, $ahead['used_in'][0]['order']->id);
        $biscuitUse = $ahead['used_in'][0]['outputs'][0]['tree']['used_in'];
        $this->assertNotEmpty($biscuitUse, '⛔ সামনের গাছ অন্য শাখার আদেশে থেমে গেল — খারাপ ময়দার বিস্কুট ফেরানো যেত না।');
        $this->assertSame('INV-WALL-78', $biscuitUse[0]['outputs'][0]['tree']['went_out'][0]['document_no'] ?? null,
            '⛔ অন্য শাখার বিক্রি গাছে নেই — কোন বিলে গেছে জানা যায় না।');

        $bom = Bom::query()->where('product_id', $this->biscuit->id)->sole();
        $used = (new \ReflectionMethod(BomController::class, 'used'))->invoke(app(BomController::class), $bom);
        $this->assertTrue($used, '⛔ অন্য শাখার আদেশে চলা BOM "কোথাও চলেনি" বলল — তার সারি বদলানো যেত।');
    }

    public function test_the_table_board_asked_for_a_branch_shows_that_branchs_tables(): void
    {
        $table = DiningTable::query()->create(['branch_id' => $this->there->id, 'code' => 'WALL-T1', 'seats' => 4, 'is_active' => true]);
        $this->pickHere();

        $this->assertArrayHasKey($table->id, app(FloorBoard::class)->statesFor((int) $this->there->id),
            '⛔ শাখা নাম দিয়ে চাওয়া টেবিল-বোর্ড হেডারের শাখায় আটকে ফাঁকা এল।');
    }
}
