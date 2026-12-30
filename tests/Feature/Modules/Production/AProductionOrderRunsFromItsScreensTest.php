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
use App\Modules\MasterData\Models\Unit;
use App\Modules\Production\Models\Bom;
use App\Modules\Production\Models\BomLine;
use App\Modules\Production\Models\ProductionOrder;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

/**
 * ⭐ প্রোডাকশন স্যুট ধাপ ২ (২২ ডিসেম্বর ২০২৬): BOM আর উৎপাদন আদেশ পর্দা থেকেই চলে — BOM বানানো, আদেশ পরিকল্পনা, ছাড়া,
 *   কাঁচামাল দেওয়া, তৈরি মাল নেওয়া, বন্ধ; ছাপা; তালিকার ছাঁকনি; আর আদেশে চলা BOM বদলায় না, নতুন সংস্করণ হয়।
 */
final class AProductionOrderRunsFromItsScreensTest extends TestCase
{
    use RefreshDatabase;

    private Warehouse $warehouse;

    private Product $flour;

    private Product $sugar;

    private Product $biscuit;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DemoSeeder::class);

        $company = Company::query()->where('code', 'TDEPOT')->firstOrFail();
        CompanyContext::set($company->id, $company->defaultBranch()?->id);
        $this->actingAs(User::query()->where('email', 'owner@abos.test')->firstOrFail());

        $this->warehouse = Warehouse::query()->where('is_default', true)->firstOrFail();
        $unit = (int) Unit::query()->where('code', 'PCS')->value('id');
        [$this->flour, $this->sugar, $this->biscuit] = array_map(
            fn (string $code): Product => Product::query()->create(['code' => $code, 'name_en' => $code, 'name_bn' => $code, 'unit_id' => $unit, 'is_active' => true, 'track_batch' => false]),
            ['PRD-S-FLOUR', 'PRD-S-SUGAR', 'PRD-S-BISCUIT'],
        );

        foreach ([[$this->flour, '100', '50'], [$this->sugar, '50', '100']] as [$product, $qty, $rate]) {
            app(StockService::class)->move(product: $product, warehouse: $this->warehouse, sourceType: 'opening', sourceId: 1, floor: $qty);
            app(CostLayerService::class)->receive(product: $product, qty: $qty, unitCost: $rate, sourceType: 'opening', sourceId: 1);
        }
    }

    /** @return array<string, mixed> */
    private function bomForm(string $code = 'BIS-S'): array
    {
        return [
            'code' => $code,
            'product_id' => $this->biscuit->id,
            'yield_qty' => '10',
            'is_active' => '1',
            'lines' => [
                ['product_id' => $this->flour->id, 'kind' => BomLine::INPUT, 'qty' => '20', 'scrap_percent' => '5'],
                ['product_id' => $this->sugar->id, 'kind' => BomLine::INPUT, 'qty' => '5', 'scrap_percent' => '0'],
            ],
        ];
    }

    private function bom(): Bom
    {
        $this->post(route('production.bom.store'), $this->bomForm())->assertRedirect();

        return Bom::query()->where('code', 'BIS-S')->firstOrFail();
    }

    public function test_a_bom_is_made_shown_and_listed_from_its_screens(): void
    {
        $this->get(route('production.bom.create'))->assertOk()->assertSee('bomForm', false);

        $bom = $this->bom();
        $this->assertSame(1, $bom->version);
        $this->assertCount(2, $bom->lines);
        $this->assertSame(0, bccomp('21', $bom->lines->firstWhere('product_id', $this->flour->id)->grossQty(), 4), '⛔ অপচয় ধরে আসল পরিমাণ ভুল');

        $this->get(route('production.bom.show', $bom))->assertOk()->assertSee('PRD-S-FLOUR')->assertSee('21');
        $this->get(route('production.bom.index'))->assertOk()->assertSee('BIS-S');
        $this->get(route('production.bom.edit', $bom))->assertOk();
    }

    public function test_a_bom_without_a_raw_material_or_naming_itself_is_refused(): void
    {
        $form = $this->bomForm();
        $form['lines'] = [['product_id' => $this->sugar->id, 'kind' => BomLine::BY_PRODUCT, 'qty' => '1']];
        $this->post(route('production.bom.store'), $form)->assertSessionHasErrors('lines');

        $form = $this->bomForm();
        $form['lines'][] = ['product_id' => $this->biscuit->id, 'kind' => BomLine::INPUT, 'qty' => '1'];
        $this->post(route('production.bom.store'), $form)->assertSessionHasErrors('lines.2.product_id');

        $this->assertSame(0, Bom::query()->count());
    }

    public function test_a_bom_an_order_ran_on_keeps_its_lines_and_changes_by_a_new_version(): void
    {
        $bom = $this->bom();
        $this->post(route('production.order.store'), ['bom_id' => $bom->id, 'warehouse_id' => $this->warehouse->id, 'planned_qty' => '10'])->assertRedirect();

        $form = $this->bomForm();
        unset($form['code']);
        $form['yield_qty'] = '20';
        $this->put(route('production.bom.update', $bom), $form)->assertSessionHasErrors('lines');
        $this->assertSame(0, bccomp('10', (string) $bom->fresh()->yield_qty, 4), '⛔ আদেশে চলা BOM বদলে গেল — আদেশের "কত লাগার কথা" মিথ্যা হত');
        $this->get(route('production.bom.edit', $bom))->assertRedirect(route('production.bom.show', $bom));

        $this->post(route('production.bom.version', $bom))->assertRedirect();
        $copy = Bom::query()->where('code', 'BIS-S')->where('version', 2)->firstOrFail();
        $this->assertTrue($copy->is_active);
        $this->assertFalse($bom->fresh()->is_active, '⛔ পুরনো সংস্করণ চালু রয়ে গেল');
        $this->assertCount(2, $copy->lines);
        $this->assertCount(2, $bom->fresh()->lines, '⛔ নতুন সংস্করণে পুরনোটার সারি হারাল');
    }

    public function test_an_order_runs_its_whole_life_from_its_page(): void
    {
        $bom = $this->bom();
        $this->get(route('production.order.create', ['bom' => $bom->id]))->assertOk();

        $this->post(route('production.order.store'), ['bom_id' => $bom->id, 'warehouse_id' => $this->warehouse->id, 'planned_qty' => '10'])->assertRedirect();
        $order = ProductionOrder::query()->latest('id')->firstOrFail();
        $this->assertStringStartsWith('PRD', (string) $order->document_no, '⛔ PRD নম্বর-সিরিজ বসেনি');
        $this->assertSame(ProductionOrder::PLANNED, $order->status);

        $this->get(route('production.order.show', $order))->assertOk()->assertSee(__('production::action.release'));

        $this->post(route('production.order.release', $order))->assertRedirect(route('production.order.show', $order));
        $this->assertSame(ProductionOrder::RELEASED, $order->fresh()->status);

        // ময়দা আগে ১০ কেজি হাতে লিখে, তারপর খালি ঘরে যা বাকি — দুইবার পুরোটা নয়
        $this->post(route('production.order.issue', $order), ['lines' => [$this->flour->id => '10']])->assertSessionHasNoErrors();
        $this->post(route('production.order.issue', $order), ['lines' => []])->assertSessionHasNoErrors();
        $order->refresh();
        $this->assertSame(ProductionOrder::IN_PROGRESS, $order->status);
        $this->assertSame(0, bccomp('1550', (string) $order->material_cost, 4), '⛔ বাকিটা দেওয়ায় ভুল — ময়দা ২১ × ৫০ + চিনি ৫ × ১০০');
        $this->post(route('production.order.issue', $order), ['lines' => []])->assertSessionHasErrors('lines');

        $this->get(route('production.order.show', $order))->assertOk()->assertSee(__('production::action.receive'));
        $this->post(route('production.order.receive', $order), ['qty' => '10'])->assertSessionHasNoErrors();
        $this->assertSame(ProductionOrder::DONE, $order->fresh()->status);

        $this->post(route('production.order.close', $order))->assertSessionHasNoErrors();
        $this->assertSame(ProductionOrder::CLOSED, $order->fresh()->status);

        $this->get(route('production.order.print', $order))->assertOk()->assertHeader('Content-Type', 'application/pdf');
    }

    public function test_a_step_out_of_turn_is_refused_and_a_cancelled_order_does_not_print(): void
    {
        $bom = $this->bom();
        $this->post(route('production.order.store'), ['bom_id' => $bom->id, 'warehouse_id' => $this->warehouse->id, 'planned_qty' => '5']);
        $order = ProductionOrder::query()->latest('id')->firstOrFail();

        $this->post(route('production.order.receive', $order), ['qty' => '1'])->assertSessionHasErrors('status');
        $this->post(route('production.order.close', $order))->assertSessionHasErrors('status');

        $this->post(route('production.order.cancel', $order))->assertSessionHasNoErrors();
        $this->assertSame(ProductionOrder::CANCELLED, $order->fresh()->status);
        $this->get(route('production.order.print', $order))->assertNotFound();
    }

    public function test_the_order_list_filters_by_stage(): void
    {
        $bom = $this->bom();
        foreach (['3', '4'] as $qty) {
            $this->post(route('production.order.store'), ['bom_id' => $bom->id, 'warehouse_id' => $this->warehouse->id, 'planned_qty' => $qty]);
        }
        [$planned, $running] = ProductionOrder::query()->orderBy('id')->get()->all();
        $this->post(route('production.order.release', $running));

        $this->get(route('production.order.index'))->assertOk()->assertSee($planned->document_no)->assertSee($running->document_no);
        $this->get(route('production.order.index', ['stage' => ['running']]))->assertOk()
            ->assertSee($running->document_no)->assertDontSee($planned->document_no);
        $this->get(route('production.order.index', ['stage' => ['planned']]))->assertOk()
            ->assertSee($planned->document_no)->assertDontSee($running->document_no);
    }

    public function test_the_dashboard_and_the_menu_open(): void
    {
        $this->get(route('module.dashboard', ['module' => 'production']))->assertOk()->assertSee(__('production::dashboard.title'));
    }

    public function test_every_production_door_asks_for_its_key(): void
    {
        $want = [
            'production.bom.index' => 'production.view', 'production.bom.show' => 'production.view',
            'production.bom.create' => 'production.bom.manage', 'production.bom.store' => 'production.bom.manage',
            'production.bom.edit' => 'production.bom.manage', 'production.bom.update' => 'production.bom.manage',
            'production.bom.version' => 'production.bom.manage', 'production.bom.toggle' => 'production.bom.manage',
            'production.order.index' => 'production.view', 'production.order.show' => 'production.view', 'production.order.print' => 'production.view',
            'production.order.create' => 'production.order.manage', 'production.order.store' => 'production.order.manage',
            'production.order.release' => 'production.order.manage', 'production.order.issue' => 'production.order.manage',
            'production.order.receive' => 'production.order.manage', 'production.order.close' => 'production.order.manage',
            'production.order.cancel' => 'production.order.manage',
            'production.mrp.index' => 'production.view', 'production.mrp.make' => 'production.order.manage', 'production.mrp.buy' => 'production.order.manage',
            'production.order.time' => 'production.order.manage', 'production.order.giveback' => 'production.order.manage',
            'production.order.jobout' => 'production.order.manage',
            'production.report.show' => 'production.report',
            'production.qc.index' => 'production.view',
            'production.jobwork.index' => 'production.view',
            'production.lot.trace' => 'production.report',
            'production.bom.unbuild' => 'production.order.manage',
            'production.floor.index' => 'production.floor', 'production.floor.show' => 'production.floor', 'production.floor.start' => 'production.floor',
            'production.floor.stop' => 'production.floor', 'production.floor.scan' => 'production.floor', 'production.floor.made' => 'production.floor',
            'production.floor.scrap' => 'production.floor',
            'production.order.jobback' => 'production.order.manage',
            'production.workcenter.index' => 'production.view', 'production.workcenter.create' => 'production.bom.manage',
            'production.workcenter.store' => 'production.bom.manage', 'production.workcenter.edit' => 'production.bom.manage',
            'production.workcenter.update' => 'production.bom.manage', 'production.workcenter.toggle' => 'production.bom.manage',
            'production.order.coreceive' => 'production.order.manage',
            'production.bom.eco_submit' => 'production.bom.manage', 'production.bom.eco_cancel' => 'production.bom.manage',
            'production.capacity.schedule' => 'production.view',
            'production.bom.cost' => 'production.view', 'production.cost.whatif' => 'production.view',
            'production.order.check' => 'production.order.manage', 'production.order.scrap' => 'production.order.manage',
            'production.maintenance.index' => 'production.view', 'production.maintenance.oee' => 'production.view',
            'production.maintenance.plan_store' => 'production.bom.manage', 'production.maintenance.plan_toggle' => 'production.bom.manage',
            'production.maintenance.service' => 'production.bom.manage',
            'production.maintenance.breakdown' => 'production.order.manage', 'production.maintenance.repaired' => 'production.order.manage',
            'production.qcspec.index' => 'production.view', 'production.qcspec.create' => 'production.bom.manage',
            'production.qcspec.store' => 'production.bom.manage', 'production.qcspec.edit' => 'production.bom.manage',
            'production.qcspec.update' => 'production.bom.manage', 'production.qcspec.toggle' => 'production.bom.manage',
            'production.capacity.index' => 'production.view', 'production.capacity.estimate' => 'production.view',
            'production.capacity.close' => 'production.bom.manage', 'production.capacity.reopen' => 'production.bom.manage',
        ];

        foreach ($want as $name => $key) {
            $route = Route::getRoutes()->getByName($name);
            $this->assertNotNull($route, "⛔ রুট {$name} নেই");
            $this->assertContains('can:'.$key, $route->gatherMiddleware(), "⛔ {$name} চাবি {$key} চায় না");
        }

        $this->assertSame([], array_values(array_diff(
            collect(Route::getRoutes()->getRoutes())->map->getName()->filter(fn ($n) => is_string($n) && str_starts_with($n, 'production.'))->all(),
            array_keys($want),
        )), '⛔ নতুন উৎপাদনের রুট — এখানে চাবিসহ বসান');
    }
}
