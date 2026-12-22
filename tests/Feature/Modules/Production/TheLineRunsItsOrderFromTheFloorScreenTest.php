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
use App\Modules\Production\Models\BomStep;
use App\Modules\Production\Models\ProductionFloorRun;
use App\Modules\Production\Models\ProductionOrder;
use App\Modules\Production\Models\ProductionOrderMove;
use App\Modules\Production\Models\WorkCenter;
use App\Modules\Production\Services\ProductionOrders;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Validation\ValidationException;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

/**
 * ⭐ মেঝের পর্দা — লাইনের কর্মী নিজের কাজের জায়গায় আদেশ চালান: শুরু/থামা ঘড়ি সময়টা আদেশে লেখে, স্ক্যানে কাঁচামাল যায়,
 *   তৈরি মাল মজুদে ওঠে, নষ্ট কারণসহ লেখা থাকে (প্রোডাকশন স্যুট দ্বিতীয় ভাগ, কাজ ১, ২৩ ডিসেম্বর ২০২৬)।
 */
final class TheLineRunsItsOrderFromTheFloorScreenTest extends TestCase
{
    use RefreshDatabase;

    private Company $company;

    private WorkCenter $mixer;

    private WorkCenter $oven;

    private Product $flour;

    private ProductionOrder $order;

    private User $worker;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DemoSeeder::class);

        $this->company = Company::query()->where('code', 'TDEPOT')->firstOrFail();
        CompanyContext::set($this->company->id, $this->company->defaultBranch()?->id);
        $this->actingAs(User::query()->where('email', 'owner@abos.test')->firstOrFail());

        $warehouse = Warehouse::query()->where('is_default', true)->firstOrFail();
        $unit = (int) Unit::query()->where('code', 'PCS')->value('id');
        [$this->flour, $bread] = array_map(
            fn (string $code): Product => Product::query()->create(['code' => $code, 'name_en' => $code, 'name_bn' => $code, 'unit_id' => $unit,
                'is_active' => true, 'track_batch' => false, 'barcode' => $code === 'PRD-F-FLOUR' ? '8901000000017' : null]),
            ['PRD-F-FLOUR', 'PRD-F-BREAD'],
        );
        app(StockService::class)->move(product: $this->flour, warehouse: $warehouse, sourceType: 'opening', sourceId: 1, floor: '100');
        app(CostLayerService::class)->receive(product: $this->flour, qty: '100', unitCost: '50', sourceType: 'opening', sourceId: 1);

        [$this->mixer, $this->oven] = array_map(
            fn (string $code): WorkCenter => WorkCenter::query()->create(['company_id' => $this->company->id, 'code' => $code, 'name_en' => $code, 'name_bn' => $code,
                'kind' => 'machine', 'labour_rate' => '120', 'machine_rate' => '60', 'is_active' => true]),
            ['WC-MIX', 'WC-OVEN'],
        );
        $bom = Bom::query()->create(['company_id' => $this->company->id, 'product_id' => $bread->id, 'code' => 'BOM-BREAD', 'version' => 1, 'yield_qty' => '10', 'is_active' => true]);
        BomLine::query()->create(['bom_id' => $bom->id, 'product_id' => $this->flour->id, 'kind' => BomLine::INPUT, 'qty' => '5', 'scrap_percent' => '0']);
        BomStep::query()->create(['bom_id' => $bom->id, 'work_center_id' => $this->mixer->id, 'name' => 'Mix', 'minutes' => '30', 'setup_minutes' => '0', 'sort' => 1]);

        $orders = app(ProductionOrders::class);
        $this->order = $orders->release($orders->plan(['bom_id' => $bom->id, 'warehouse_id' => $warehouse->id, 'planned_qty' => '10']));

        $this->worker = User::factory()->create(['current_company_id' => $this->company->id, 'is_active' => true]);
        $this->worker->companies()->attach($this->company->id, ['is_active' => true]);
        CompanyContext::forCompany($this->company->id, fn () => $this->worker->givePermissionTo(Permission::findOrCreate('production.floor', 'web')));
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        $this->app['auth']->forgetGuards();
        $this->actingAs($this->worker);
    }

    public function test_the_worker_picks_the_centre_and_the_clock_writes_the_minutes_into_the_order(): void
    {
        $this->get(route('production.floor.index'))->assertOk()->assertSee('WC-MIX')->assertSee('WC-OVEN');
        $this->get(route('production.floor.show', $this->mixer))->assertOk()->assertSee($this->order->document_no);
        // ⓘ BOM-এর ধাপ কেবল মিক্সারে — ওভেনের পাতায় এই আদেশ নেই, ঠিকানা বানিয়েও চালানো যায় না
        $this->get(route('production.floor.show', $this->oven))->assertOk()->assertDontSee($this->order->document_no);
        $this->post(route('production.floor.start', [$this->oven, $this->order]))->assertNotFound();

        Carbon::setTestNow(now()->setTime(9, 0));
        $this->post(route('production.floor.start', [$this->mixer, $this->order]))->assertRedirect();
        $this->post(route('production.floor.start', [$this->mixer, $this->order]))->assertSessionHasErrors('status');
        $this->assertSame(1, ProductionFloorRun::query()->running()->count());
        $this->get(route('production.floor.show', $this->mixer))->assertSee('data-floor-clock="running"', false);

        Carbon::setTestNow(now()->setTime(9, 45));
        $this->post(route('production.floor.stop', [$this->mixer, $this->order]))->assertRedirect();
        Carbon::setTestNow();

        $run = ProductionFloorRun::query()->firstOrFail();
        $this->assertFalse($run->isRunning());
        $this->assertSame(0, bccomp('45', (string) $run->minutes, 2), '⛔ ঘড়ির মিনিট ভুল');
        $time = $this->order->times()->firstOrFail();
        $this->assertSame((int) $time->id, (int) $run->time_id);
        $this->assertSame((int) $this->mixer->id, (int) $time->work_center_id);
        // ৪৫ মিনিট × (১২০ + ৬০) ÷ ৬০ = ১৩৫ টাকা চলতি কাজে
        $this->assertSame(0, bccomp('135', (string) $this->order->fresh()->conversion_cost, 4));
        $this->assertSame(ProductionOrder::IN_PROGRESS, $this->order->fresh()->status);
    }

    public function test_the_worker_can_write_the_real_minutes_but_not_a_forgotten_night(): void
    {
        $this->post(route('production.floor.start', [$this->mixer, $this->order]));
        $this->post(route('production.floor.stop', [$this->mixer, $this->order]), ['minutes' => '900'])->assertSessionHasErrors('minutes');
        $this->assertSame(1, ProductionFloorRun::query()->running()->count());

        $this->post(route('production.floor.stop', [$this->mixer, $this->order]), ['minutes' => '20'])->assertRedirect();
        $this->assertSame(0, bccomp('20', (string) ProductionFloorRun::query()->firstOrFail()->minutes, 2));
        $this->post(route('production.floor.stop', [$this->mixer, $this->order]))->assertNotFound();
    }

    public function test_a_running_clock_keeps_the_order_from_being_closed_or_cancelled(): void
    {
        $this->post(route('production.floor.start', [$this->mixer, $this->order]));
        $orders = app(ProductionOrders::class);

        try {
            $orders->cancel($this->order);
            $this->fail('⛔ ঘড়ি চলা অবস্থায় আদেশ বাতিল হয়ে গেল');
        } catch (ValidationException) {
        }
        $this->assertSame(ProductionOrder::RELEASED, $this->order->fresh()->status);

        $orders->issue($this->order);
        try {
            $orders->close($this->order->fresh());
            $this->fail('⛔ ঘড়ি চলা অবস্থায় আদেশ বন্ধ হয়ে গেল');
        } catch (ValidationException) {
        }
        $this->assertSame(ProductionOrder::IN_PROGRESS, $this->order->fresh()->status);
    }

    public function test_a_scan_gives_only_this_orders_material_and_what_is_left(): void
    {
        $this->post(route('production.floor.scan', [$this->mixer, $this->order]), ['code' => 'NOT-A-THING'])->assertSessionHasErrors('code');
        $this->post(route('production.floor.scan', [$this->mixer, $this->order]), ['code' => 'PRD-F-BREAD'])->assertSessionHasErrors('code');

        $this->post(route('production.floor.scan', [$this->mixer, $this->order]), ['code' => '8901000000017', 'qty' => '2'])->assertRedirect();
        $this->post(route('production.floor.scan', [$this->mixer, $this->order]), ['code' => 'prd-f-flour'])->assertRedirect();

        $issued = $this->order->moves()->where('kind', ProductionOrderMove::ISSUE)->pluck('qty')->map(fn ($q) => (string) $q)->all();
        $this->assertCount(2, $issued);
        $this->assertSame(0, bccomp('2', $issued[0], 4));
        $this->assertSame(0, bccomp('3', $issued[1], 4), '⛔ ফাঁকা পরিমাণে বাকিটা (৫ − ২) যাওয়ার কথা');

        $this->post(route('production.floor.scan', [$this->mixer, $this->order]), ['code' => 'PRD-F-FLOUR'])->assertSessionHasErrors('code');
    }

    public function test_goods_made_go_to_stock_and_scrap_is_written_with_its_reason(): void
    {
        $this->post(route('production.floor.scan', [$this->mixer, $this->order]), ['code' => 'PRD-F-FLOUR'])->assertRedirect();

        $this->post(route('production.floor.made', [$this->mixer, $this->order]), ['qty' => '8'])->assertRedirect();
        $this->assertSame(0, bccomp('8', (string) $this->order->fresh()->made_qty, 4));

        $this->post(route('production.floor.scrap', [$this->mixer, $this->order]), ['qty' => '2'])->assertSessionHasErrors('reason');
        $this->post(route('production.floor.scrap', [$this->mixer, $this->order]), ['qty' => '2', 'reason' => 'Burnt in the oven'])->assertRedirect();

        $order = $this->order->fresh();
        $this->assertSame(0, bccomp('2', (string) $order->scrap_qty, 4));
        $scrap = $order->moves()->where('kind', ProductionOrderMove::SCRAP)->firstOrFail();
        $this->assertSame('Burnt in the oven', $scrap->note);
        $this->assertSame(0, bccomp('0', (string) $scrap->cost, 4), '⛔ নষ্টে মজুদ বা খাতা নড়ার কথা নয়');
    }

    public function test_a_clock_still_stops_after_the_last_goods_are_taken_and_the_order_stays_done(): void
    {
        $this->post(route('production.floor.start', [$this->mixer, $this->order]));
        $this->post(route('production.floor.scan', [$this->mixer, $this->order]), ['code' => 'PRD-F-FLOUR']);
        $this->post(route('production.floor.made', [$this->mixer, $this->order]), ['qty' => '10'])->assertRedirect();
        $this->assertSame(ProductionOrder::DONE, $this->order->fresh()->status);

        // ⓘ শেষ মাল নেওয়ার পরও আদেশ এই জায়গার পাতায় থাকে, যতক্ষণ ঘড়ি চলছে
        $this->get(route('production.floor.show', $this->mixer))->assertSee($this->order->document_no);
        $this->post(route('production.floor.stop', [$this->mixer, $this->order]), ['minutes' => '10'])->assertRedirect();
        $this->assertSame(ProductionOrder::DONE, $this->order->fresh()->status);
        $this->assertSame(1, $this->order->times()->count());
    }

    public function test_the_floor_key_opens_only_the_floor_and_nobody_else_gets_in(): void
    {
        $this->get(route('production.order.index'))->assertForbidden();
        $this->get(route('production.bom.index'))->assertForbidden();

        $outside = WorkCenter::query()->create(['company_id' => $this->company->id, 'code' => 'WC-OUT', 'name_en' => 'Tailor', 'name_bn' => 'দর্জি',
            'kind' => WorkCenter::OUTSIDE, 'labour_rate' => '0', 'machine_rate' => '0', 'is_active' => true]);
        $this->get(route('production.floor.index'))->assertDontSee('WC-OUT');
        $this->get(route('production.floor.show', $outside))->assertNotFound();

        $stranger = User::factory()->create(['current_company_id' => $this->company->id, 'is_active' => true]);
        $stranger->companies()->attach($this->company->id, ['is_active' => true]);
        $this->app['auth']->forgetGuards();
        $this->actingAs($stranger);
        $this->get(route('production.floor.index'))->assertForbidden();
        $this->post(route('production.floor.start', [$this->mixer, $this->order]))->assertForbidden();
        $this->assertSame(0, ProductionFloorRun::query()->count());
    }
}
