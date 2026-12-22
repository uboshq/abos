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
use App\Modules\Production\Services\LotGenealogy;
use App\Modules\Production\Services\ProductionOrders;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

/**
 * ⭐ লটের বংশলতিকা — বিস্কুটের লট থেকে পেছনে ময়দার লট আর লবণ (লট নেই), আধা-তৈরি ডো-এর স্তর পেরিয়ে; আর ময়দার লট থেকে
 *   সামনে কোন আদেশে ঢুকল, কোন বিস্কুটের লট হলো, আর সেটা মজুদ থেকে কোন বিলে বেরোল (প্রোডাকশন স্যুট দ্বিতীয় ভাগ, কাজ ২,
 *   ২৩ ডিসেম্বর ২০২৬)।
 */
final class ALotIsTracedBackToItsFlourAndForwardToItsBillTest extends TestCase
{
    use RefreshDatabase;

    private Company $company;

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
        CompanyContext::set($this->company->id, $this->company->defaultBranch()?->id);
        $this->actingAs(User::query()->where('email', 'owner@abos.test')->firstOrFail());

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

    public function test_each_issue_and_receipt_writes_the_lots_it_really_moved(): void
    {
        // ১০ কেজি ময়দা লাগে: পুরনো লটের ৬ শেষ, বাকি ৪ নতুন লট থেকে — এক লাইন দুই লটে
        $doughOrder = $this->makeIn($this->dough, [[$this->flour, '1'], [$this->salt, '0.1']], '10');

        $in = $doughOrder->lots()->where('direction', ProductionOrderLot::IN)->orderBy('id')->get();
        $this->assertSame([$this->flourOld->id, $this->flourNew->id], $in->pluck('batch_id')->map(fn ($v) => (int) $v)->all());
        $this->assertSame(['6', '4'], $in->pluck('qty')->map(fn ($v) => rtrim(rtrim((string) $v, '0'), '.'))->all());
        $this->assertSame(0, $in->where('product_id', $this->salt->id)->count(), '⛔ লট-না-ধরা লবণের লটের সারি হওয়ার কথা নয়');

        $out = $doughOrder->lots()->where('direction', ProductionOrderLot::OUT)->sole();
        $this->assertSame($doughOrder->document_no, $out->batch->batch_no);
        $this->assertSame(0, bccomp('10', (string) $out->qty, 4));
    }

    public function test_a_biscuit_lot_goes_back_through_the_dough_to_both_flour_lots_and_forward_to_its_bill(): void
    {
        $doughOrder = $this->makeIn($this->dough, [[$this->flour, '1'], [$this->salt, '0.1']], '10');
        $biscuitOrder = $this->makeIn($this->biscuit, [[$this->dough, '2']], '5');
        $biscuitLot = Batch::query()->where('product_id', $this->biscuit->id)->sole();
        $doughLot = Batch::query()->where('product_id', $this->dough->id)->sole();

        app(StockService::class)->issue(product: $this->biscuit, warehouse: $this->warehouse, sourceType: 'sales_invoice', sourceId: 77,
            qty: '3', documentNo: 'INV-LOT-77');

        $genealogy = app(LotGenealogy::class);

        $back = $genealogy->backward($biscuitLot);
        $this->assertCount(1, $back['made_by']);
        $this->assertSame($biscuitOrder->id, $back['made_by'][0]['order']->id);
        $dough = $back['made_by'][0]['inputs'][0];
        $this->assertSame($doughLot->id, (int) $dough['lot']->batch_id);
        $flourLots = collect($dough['tree']['made_by'][0]['inputs'])->map(fn ($i) => $i['lot']->batch?->batch_no)->all();
        $this->assertSame(['FL-OLD', 'FL-NEW'], $flourLots, '⛔ পেছনের গাছে ডো-এর স্তর পেরিয়ে দুই ময়দার লট আসার কথা');
        $this->assertSame('PRD-G-SALT', $dough['tree']['made_by'][0]['unlotted'][0]['product']->code);

        $ahead = $genealogy->forward($this->flourNew);
        $this->assertSame($doughOrder->id, $ahead['used_in'][0]['order']->id);
        $this->assertSame(0, bccomp('4', $ahead['used_in'][0]['qty'], 4));
        $biscuitNode = $ahead['used_in'][0]['outputs'][0]['tree']['used_in'][0]['outputs'][0]['tree'];
        $this->assertSame($biscuitLot->id, $biscuitNode['batch']->id);
        $this->assertSame('INV-LOT-77', $biscuitNode['went_out'][0]['document_no']);
        $this->assertSame(0, bccomp('3', $biscuitNode['went_out'][0]['qty'], 4));

        // ⓘ পাতায় একই গাছ — রিপোর্টের চাবিতে
        $this->get(route('production.lot.trace'))->assertOk()->assertSee('FL-NEW');
        $this->get(route('production.lot.trace', ['batch' => $this->flourOld->id]))->assertOk()
            ->assertSee($doughOrder->document_no)->assertSee($biscuitOrder->document_no)->assertSee('INV-LOT-77');
        $this->get(route('production.lot.trace', ['batch' => $biscuitLot->id]))->assertOk()
            ->assertSee('FL-OLD')->assertSee('FL-NEW')->assertSee('PRD-G-SALT');
        $this->get(route('production.lot.trace', ['batch' => 999999999]))->assertNotFound();
    }

    public function test_a_bought_lot_says_so_and_the_page_needs_the_report_key(): void
    {
        $back = app(LotGenealogy::class)->backward($this->flourOld);
        $this->assertSame([], $back['made_by']);
        $this->get(route('production.lot.trace', ['batch' => $this->flourOld->id]))->assertOk()->assertSee('data-lot-bought', false);

        $viewer = User::factory()->create(['current_company_id' => $this->company->id, 'is_active' => true]);
        $viewer->companies()->attach($this->company->id, ['is_active' => true]);
        CompanyContext::forCompany($this->company->id, fn () => $viewer->givePermissionTo(Permission::findOrCreate('production.view', 'web')));
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        $this->app['auth']->forgetGuards();
        $this->actingAs($viewer);
        $this->get(route('production.lot.trace'))->assertForbidden();
    }

    public function test_another_companys_lot_is_not_found(): void
    {
        $other = Company::query()->where('code', 'FMART')->firstOrFail();
        $theirs = CompanyContext::forCompany($other->id, function () use ($other): Batch {
            $p = Product::query()->create(['company_id' => $other->id, 'code' => 'PRD-G-FAR', 'name_en' => 'Far', 'name_bn' => 'Far',
                'unit_id' => (int) Unit::query()->where('code', 'PCS')->value('id'), 'is_active' => true, 'track_batch' => true]);

            return Batch::query()->create(['product_id' => $p->id, 'batch_no' => 'FAR-1']);
        });

        $this->get(route('production.lot.trace', ['batch' => $theirs->id]))->assertNotFound();
    }
}
