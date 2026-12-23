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
use App\Modules\Production\Models\Downtime;
use App\Modules\Production\Models\MaintenancePlan;
use App\Modules\Production\Models\WorkCenter;
use App\Modules\Production\Services\CapacityPlan;
use App\Modules\Production\Services\Maintenance;
use App\Modules\Production\Services\ProductionOrders;
use Carbon\CarbonImmutable;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * ⭐ রক্ষণাবেক্ষণ আর OEE — প্রোডাকশন স্যুট, ২৩ ডিসেম্বর ২০২৬ ([[Maintenance]])।
 *
 * গঠন: মিক্সার — ১ শিফট × ৮ ঘণ্টা × ১ মেশিন = দিনে ৪৮০ মিনিট; BOM ১০ এককে ধাপের ৬০ মিনিট।
 *   আজ: ১ ঘণ্টা বিকল, ১০০ মিনিট লেখা, ৮ ভালো + ২ নষ্ট।
 *   সময় = (৪৮০ − ৬০) ÷ ৪৮০ = ৮৭.৫%; গতি = (১০ × ৬০ ÷ ১০) ÷ ১০০ = ৬০%; মান = ৮ ÷ ১০ = ৮০%; OEE = ৪২%।
 *
 * ভাঙার উপায়: বন্ধ ক্যালেন্ডার থেকে না কাটলে, বিকল সময়ে না ধরলে, নষ্ট মানে না ধরলে, বা আদর্শ মিনিট ভুল ধরলে — সংখ্যা সরে যায়।
 */
final class ABreakdownCutsTheCalendarAndTheOeeSaysWhereTheTimeWentTest extends TestCase
{
    use RefreshDatabase;

    private WorkCenter $mixer;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DemoSeeder::class);
        $company = Company::query()->where('code', 'TDEPOT')->firstOrFail();
        CompanyContext::set($company->id, $company->defaultBranch()?->id);
        $this->actingAs(User::query()->where('email', 'owner@abos.test')->firstOrFail());
        $this->mixer = WorkCenter::query()->create(['company_id' => $company->id, 'code' => 'MNT-MIX', 'name_en' => 'Mixer', 'kind' => 'machine',
            'labour_rate' => '0', 'machine_rate' => '0', 'is_active' => true, 'shifts' => 1, 'shift_hours' => '8', 'units' => 1, 'efficiency' => '100', 'off_days' => '']);
    }

    public function test_a_booked_service_cuts_that_days_capacity_and_a_second_open_breakdown_is_refused(): void
    {
        $plan = MaintenancePlan::query()->create(['company_id' => CompanyContext::id(), 'work_center_id' => $this->mixer->id, 'name' => 'Grease',
            'every_days' => 7, 'duration_minutes' => 120, 'is_active' => true]);
        $day = CarbonImmutable::today()->next(CarbonImmutable::MONDAY);
        $this->post(route('production.maintenance.service', $plan), ['starts_at' => $day->setTime(8, 0)->format('Y-m-d\TH:i')])->assertSessionHasNoErrors();

        $plan2 = app(CapacityPlan::class);
        $plan2->build();
        $cell = $plan2->grid([$day])[(int) $this->mixer->id]['cells'][$day->toDateString()];
        $this->assertSame(0, bccomp('360', (string) $cell['capacity'], 2), '⛔ সার্ভিসের ২ ঘণ্টা ধারণক্ষমতা থেকে কাটা হলো না');
        $this->assertSame(120, $cell['down']);

        $start = CarbonImmutable::now()->subHour()->format('Y-m-d\TH:i');
        $this->post(route('production.maintenance.breakdown'), ['work_center_id' => $this->mixer->id, 'starts_at' => $start, 'reason' => 'Belt snapped'])->assertSessionHasNoErrors();
        $this->post(route('production.maintenance.breakdown'), ['work_center_id' => $this->mixer->id, 'starts_at' => $start, 'reason' => 'Again'])->assertSessionHasErrors('work_center_id');
        $this->get(route('production.maintenance.index'))->assertOk()->assertSee('data-breakdown="MNT-MIX"', false);

        $down = Downtime::query()->where('kind', Downtime::BREAKDOWN)->sole();
        $this->post(route('production.maintenance.repaired', $down), ['ends_at' => CarbonImmutable::now()->subHours(2)->format('Y-m-d\TH:i')])->assertSessionHasErrors('ends_at');
        $this->post(route('production.maintenance.repaired', $down), ['ends_at' => CarbonImmutable::now()->format('Y-m-d\TH:i')])->assertSessionHasNoErrors();
        $this->assertNotNull($down->fresh()->ends_at);
    }

    public function test_the_oee_is_time_times_speed_times_quality(): void
    {
        // ⓘ আজই — মাল আর খাতা আজকের তারিখে (আগের দিনে মজুদ ছিল না); মিক্সারের সাপ্তাহিক ছুটি নেই, তাই যেকোনো বারে ৪৮০ মিনিট
        $day = CarbonImmutable::today();
        $warehouse = Warehouse::query()->where('is_default', true)->firstOrFail();
        $unit = (int) Unit::query()->where('code', 'PCS')->value('id');
        [$flour, $cake] = array_map(fn (string $c) => Product::query()->create(['code' => $c, 'name_en' => $c, 'unit_id' => $unit, 'is_active' => true, 'track_batch' => false]),
            ['MNT-FLOUR', 'MNT-CAKE']);
        app(StockService::class)->move(product: $flour, warehouse: $warehouse, sourceType: 'opening', sourceId: 1, floor: '100');
        app(CostLayerService::class)->receive(product: $flour, qty: '100', unitCost: '10', sourceType: 'opening', sourceId: 1);
        $bom = Bom::query()->create(['product_id' => $cake->id, 'code' => 'MNT-CAKE', 'version' => 1, 'yield_qty' => '10', 'is_active' => true]);
        BomLine::query()->create(['bom_id' => $bom->id, 'product_id' => $flour->id, 'kind' => BomLine::INPUT, 'qty' => '10', 'scrap_percent' => '0']);
        BomStep::query()->create(['bom_id' => $bom->id, 'work_center_id' => $this->mixer->id, 'name' => 'Mix', 'minutes' => '60', 'setup_minutes' => '0', 'sort' => 1]);

        $orders = app(ProductionOrders::class);
        $order = $orders->release($orders->plan(['bom_id' => $bom->id, 'warehouse_id' => $warehouse->id, 'planned_qty' => '10']));
        $order = $orders->issue($order, [$flour->id => '10'], $day->toDateString());
        $order = $orders->logTime($order, (int) $this->mixer->id, '100', null, $day->toDateString());
        $order = $orders->receive($order, '8', $day->toDateString());
        $order = $orders->scrap($order, '2', 'Burnt in the mixer', $day->toDateString());
        $this->assertSame(0, bccomp('2', (string) $order->scrap_qty, 4));

        Downtime::query()->create(['company_id' => CompanyContext::id(), 'work_center_id' => $this->mixer->id, 'kind' => Downtime::BREAKDOWN,
            'starts_at' => $day->setTime(9, 0), 'ends_at' => $day->setTime(10, 0), 'reason' => 'Motor']);

        $row = collect(app(Maintenance::class)->oee($day, $day))->first(fn (array $r) => $r['center']->is($this->mixer));
        $this->assertNotNull($row);
        $this->assertSame([480, 60, 420], [$row['planned'], $row['broken'], $row['run']]);
        $this->assertSame(0, bccomp('0.875', (string) $row['a'], 4), '⛔ বিকল সময়ের ক্ষতিতে নেই');
        $this->assertSame(0, bccomp('0.6', (string) $row['p'], 4), '⛔ আদর্শ মিনিট বা লেখা মিনিট ভুল');
        $this->assertSame(0, bccomp('0.8', (string) $row['q'], 4), '⛔ নষ্ট মানে ধরা হয়নি');
        $this->assertSame(0, bccomp('0.42', (string) $row['oee'], 4));

        $this->get(route('production.maintenance.oee', ['from' => $day->toDateString(), 'to' => $day->toDateString()]))->assertOk()
            ->assertSee('data-oee-row="MNT-MIX" data-oee="42.0"', false);
    }

    /** ⛔ প্রোডাকশন নিরীক্ষা (২৩ ডিসেম্বর ২০২৬): "সার্ভিস বসান" দুবার চাপলে দুই সারি বসত, আর ক্যালেন্ডার একই ২ ঘণ্টা দুবার কাটত */
    public function test_the_same_service_booked_twice_is_one_stop_not_two(): void
    {
        $plan = MaintenancePlan::query()->create(['company_id' => CompanyContext::id(), 'work_center_id' => $this->mixer->id, 'name' => 'Grease',
            'every_days' => 7, 'duration_minutes' => 120, 'is_active' => true]);
        $day = CarbonImmutable::today()->next(CarbonImmutable::MONDAY);
        $at = $day->setTime(8, 0)->format('Y-m-d\TH:i');

        $this->post(route('production.maintenance.service', $plan), ['starts_at' => $at])->assertSessionHasNoErrors();
        $this->post(route('production.maintenance.service', $plan), ['starts_at' => $at])->assertSessionHasErrors('starts_at');
        // ⓘ আধা ঘণ্টা পরে শুরু, তবু প্রথমটার ভেতরে — একই বন্ধ
        $this->post(route('production.maintenance.service', $plan), ['starts_at' => $day->setTime(8, 30)->format('Y-m-d\TH:i')])->assertSessionHasErrors('starts_at');
        $this->assertSame(1, Downtime::query()->where('kind', Downtime::MAINTENANCE)->count());

        $plan2 = app(CapacityPlan::class);
        $plan2->build();
        $this->assertSame(120, $plan2->grid([$day])[(int) $this->mixer->id]['cells'][$day->toDateString()]['down'], '⛔ একই সার্ভিস দুবার কাটা');

        // ⓘ শেষের পরে আরেকটা — আলাদা বন্ধ, চলে
        $this->post(route('production.maintenance.service', $plan), ['starts_at' => $day->setTime(10, 0)->format('Y-m-d\TH:i')])->assertSessionHasNoErrors();
        $this->assertSame(2, Downtime::query()->where('kind', Downtime::MAINTENANCE)->count());
    }

    public function test_a_plan_is_due_by_days_and_a_booked_service_resets_it(): void
    {
        $this->post(route('production.maintenance.plan_store'), ['work_center_id' => $this->mixer->id, 'name' => 'Oil', 'duration_minutes' => '30'])->assertSessionHasErrors('every_days');
        $this->post(route('production.maintenance.plan_store'), ['work_center_id' => $this->mixer->id, 'name' => 'Oil', 'every_days' => '7',
            'duration_minutes' => '30', 'last_done_on' => CarbonImmutable::today()->subDays(10)->toDateString()])->assertSessionHasNoErrors();
        $plan = MaintenancePlan::query()->sole();

        $maintenance = app(Maintenance::class);
        $this->assertTrue($maintenance->schedule()[0]['due'], '⛔ ১০ দিন আগের সার্ভিস, প্রতি ৭ দিনের ছক — তবু পাওনা নয়');
        $this->get(route('production.maintenance.index'))->assertOk()->assertSee('data-plan-due="1"', false);

        $maintenance->service($plan, CarbonImmutable::now()->subMinute()->toDateTimeString());
        $row = $maintenance->schedule()[0];
        $this->assertFalse($row['due'], '⛔ সার্ভিসের পরেও পাওনা');
        $this->assertSame(CarbonImmutable::today()->addDays(7)->toDateString(), $row['next_on']);
    }
}
