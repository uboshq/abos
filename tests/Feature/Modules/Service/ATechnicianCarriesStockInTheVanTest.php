<?php

declare(strict_types=1);

namespace Tests\Feature\Modules\Service;

use App\Modules\Service\Models\FieldVisit;
use App\Core\Services\SettingsService;
use App\Core\Support\CompanyContext;
use App\Models\Company;
use App\Models\User;
use App\Modules\Inventory\Models\Product;
use App\Modules\Inventory\Models\StockTransfer;
use App\Modules\Inventory\Models\Warehouse;
use App\Modules\Inventory\Services\CostLayerService;
use App\Modules\Inventory\Services\StockService;
use App\Modules\Service\Models\JobCard;
use App\Modules\Service\Models\QuoteLine;
use App\Modules\Service\Models\Technician;
use App\Modules\Service\Services\FieldService;
use App\Modules\Service\Services\JobParts;
use App\Modules\Service\Services\VanStock;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

/**
 * ⭐ সার্ভিসের ফাঁক ৭৯ — টেকনিশিয়ানের ভ্যান = Inventory-র নিজের গুদাম: খোলা, ভরার মাত্রা, আবার ভরার তালিকা ও স্থানান্তরের খসড়া,
 *   মাঠের কাজের যন্ত্রাংশ ভ্যান থেকে ধরা, পর্দার চাবি আর নিজের ভ্যান।
 */
final class ATechnicianCarriesStockInTheVanTest extends TestCase
{
    use RefreshDatabase;

    private Warehouse $main;

    private Product $part;

    private User $owner;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DemoSeeder::class);
        $company = Company::query()->where('code', 'TDEPOT')->firstOrFail();
        $this->main = Warehouse::query()->where('is_default', true)->whereNotNull('branch_id')->firstOrFail();
        CompanyContext::set($company->id, (int) $this->main->branch_id);
        $this->owner = User::query()->where('email', 'owner@abos.test')->firstOrFail();
        $this->actingAs($this->owner);
        $settings = app(SettingsService::class);
        $settings->set('service.enabled', true);
        $settings->set('service.sms.on_progress', false);
        $settings->set('service.parts.reserve', true);
        $this->part = Product::query()->where('track_batch', false)->where('track_serial', false)->orderBy('id')->get()
            ->first(fn (Product $p) => ! $p->isService());
        app(StockService::class)->move(product: $this->part, warehouse: $this->main, sourceType: 'test_opening', sourceId: 1, floor: '20', date: now());
        app(CostLayerService::class)->receive($this->part, '20', '300', 'test_opening', 1, 'OPEN-1', now());
    }

    private function tech(string $name = 'Van Tech'): Technician
    {
        $user = User::factory()->create(['name' => $name, 'is_active' => true, 'current_company_id' => CompanyContext::id(), 'current_branch_id' => $this->main->branch_id]);
        $user->companies()->attach(CompanyContext::id(), ['is_active' => true]);

        return Technician::query()->create(['branch_id' => $this->main->branch_id, 'user_id' => $user->id, 'is_active' => true]);
    }

    public function test_a_van_is_its_own_warehouse_and_the_refill_list_makes_a_draft_transfer(): void
    {
        $tech = $this->tech();
        $van = app(VanStock::class)->open($tech);

        $this->assertSame('VAN-'.$tech->id, $van->code);
        $this->assertFalse((bool) $van->is_default, 'the van never becomes the main warehouse');
        $this->assertTrue((bool) $this->main->fresh()->is_default);
        $this->assertSame((int) $van->id, (int) $tech->fresh()->van_warehouse_id);

        app(VanStock::class)->level($tech, (int) $this->part->id, '5');
        app(StockService::class)->move(product: $this->part, warehouse: $van, sourceType: 'test_van', sourceId: 1, floor: '2', date: now());
        $rows = app(VanStock::class)->refillList($tech->fresh());
        $this->assertSame([['5.0000', '2.0000', '3.0000']], array_map(fn ($r) => [$r['par'], $r['have'], $r['short']], $rows));

        $transfer = app(VanStock::class)->refill($tech->fresh()->load('van'));
        $transfer = StockTransfer::query()->withoutGlobalScopes()->with('lines')->findOrFail($transfer->id);
        $this->assertSame([(int) $this->main->id, (int) $van->id], [(int) $transfer->from_warehouse_id, (int) $transfer->to_warehouse_id]);
        $this->assertSame('3.0000', bcadd((string) $transfer->lines->first()->qty, '0', 4));

        $this->expectException(ValidationException::class);
        app(VanStock::class)->open($tech->fresh());
    }

    public function test_a_field_job_holds_its_parts_in_the_technicians_van(): void
    {
        $tech = $this->tech();
        $van = app(VanStock::class)->open($tech);
        app(StockService::class)->move(product: $this->part, warehouse: $van, sourceType: 'test_van', sourceId: 1, floor: '3', date: now());
        $job = JobCard::query()->create([
            'branch_id' => $this->main->branch_id, 'document_no' => 'JOB-VAN-'.uniqid(), 'received_at' => now()->subDay(),
            'intake_kind' => JobCard::OWN_PAID, 'status' => JobCard::IN_REPAIR, 'customer_name' => 'Test', 'customer_phone' => '01700000000',
            'device_type' => 'phone', 'brand' => 'Test', 'model' => 'T1', 'problem' => 'ac', 'diagnosis_fee' => '0', 'stage_since' => now(),
        ])->fresh();
        QuoteLine::query()->create(['job_card_id' => $job->id, 'kind' => QuoteLine::PART, 'product_id' => $this->part->id,
            'description' => 'Valve', 'qty' => '1', 'unit_price' => '900', 'amount' => '900', 'line_no' => 1]);
        app(JobParts::class)->reserve($job);
        $this->assertSame((int) $this->main->id, (int) app(JobParts::class)->warehouseFor($job)->id);

        app(FieldService::class)->schedule($job, ['technician_id' => $tech->id, 'address' => 'House 9',
            'scheduled_at' => now()->addDay()->setTime(11, 0)->format('Y-m-d H:i:s')]);

        $this->assertSame((int) $van->id, (int) app(JobParts::class)->warehouseFor($job->fresh())->id);
        $this->assertSame('1.0000', bcadd(app(StockService::class)->reservedQty($this->part, $van), '0', 4), 'held in the van now');
        $this->assertSame('0.0000', bcadd(app(StockService::class)->reservedQty($this->part, $this->main), '0', 4), 'nothing left held in the main warehouse');
    }

    /** ⛔ abos-64 (৭৯ ক/খ/গ) — ভিজিট ব্যর্থ, বাতিল বা শেষ হলে ধরা মাল ভ্যান থেকে শাখার গুদামে ফেরে; নিষ্ক্রিয় টেকনিশিয়ানের ভ্যান নয় */
    public function test_the_parts_leave_the_van_when_the_visit_is_no_longer_open(): void
    {
        $tech = $this->tech();
        $van = app(VanStock::class)->open($tech);
        app(StockService::class)->move(product: $this->part, warehouse: $van, sourceType: 'test_van', sourceId: 1, floor: '3', date: now());
        $stock = app(StockService::class);
        $heldIn = fn (Warehouse $w): string => bcadd($stock->reservedQty($this->part, $w), '0', 4);

        foreach (['failed' => false, 'cancelled' => true] as $label => $cancel) {
            $job = JobCard::query()->create([
                'branch_id' => $this->main->branch_id, 'document_no' => 'JOB-VAN-'.uniqid(), 'received_at' => now()->subDay(),
                'intake_kind' => JobCard::OWN_PAID, 'status' => JobCard::IN_REPAIR, 'customer_name' => 'Test', 'customer_phone' => '01700000000',
                'device_type' => 'phone', 'brand' => 'Test', 'model' => 'T1', 'problem' => 'ac', 'diagnosis_fee' => '0', 'stage_since' => now(),
            ])->fresh();
            QuoteLine::query()->create(['job_card_id' => $job->id, 'kind' => QuoteLine::PART, 'product_id' => $this->part->id,
                'description' => 'Valve', 'qty' => '1', 'unit_price' => '900', 'amount' => '900', 'line_no' => 1]);
            $visit = app(FieldService::class)->schedule($job, ['technician_id' => $tech->id, 'address' => 'House 9',
                'scheduled_at' => now()->addDays($cancel ? 3 : 2)->setTime(11, 0)->format('Y-m-d H:i:s')]);
            $this->assertSame('1.0000', $heldIn($van), $label.': held in the van while the visit is open');

            app(FieldService::class)->fail($visit, 'Nobody home', $cancel);

            $this->assertSame((int) $this->main->id, (int) app(JobParts::class)->warehouseFor($job->fresh())->id, $label);
            $this->assertSame('0.0000', $heldIn($van), $label.': nothing stuck in the van');
            $this->assertSame('1.0000', bcadd($stock->reservedQty($this->part, $this->main), '0', 4), $label.': held in the main warehouse again');
            app(JobParts::class)->release($job->fresh());
        }

        // ⓘ শেষ হওয়া ভিজিট: কেবল সেই ভিজিটে বিল হলে ভ্যান
        $job = JobCard::query()->create([
            'branch_id' => $this->main->branch_id, 'document_no' => 'JOB-VAN-'.uniqid(), 'received_at' => now()->subDay(),
            'intake_kind' => JobCard::OWN_PAID, 'status' => JobCard::IN_REPAIR, 'customer_name' => 'Test', 'customer_phone' => '01700000000',
            'device_type' => 'phone', 'brand' => 'Test', 'model' => 'T1', 'problem' => 'ac', 'diagnosis_fee' => '0', 'stage_since' => now(),
        ])->fresh();
        $visit = FieldVisit::query()->create(['branch_id' => $job->branch_id, 'job_card_id' => $job->id, 'technician_id' => $tech->id,
            'address' => 'House 9', 'scheduled_at' => now()->subHour(), 'duration_minutes' => 60, 'state' => FieldVisit::DONE]);
        $this->assertSame((int) $this->main->id, (int) app(JobParts::class)->warehouseFor($job)->id, 'brought to the shop: main warehouse');
        $this->assertSame((int) $van->id, (int) app(JobParts::class)->warehouseFor($job, $visit)->id, 'billed at that visit: the van');

        $visit->forceFill(['state' => FieldVisit::PLANNED])->save();
        $this->assertSame((int) $van->id, (int) app(JobParts::class)->warehouseFor($job)->id);
        $tech->forceFill(['is_active' => false])->save();
        $this->assertSame((int) $this->main->id, (int) app(JobParts::class)->warehouseFor($job)->id, 'an inactive technician has no van');
    }

    public function test_the_technician_sees_only_their_own_van_and_only_the_manager_writes(): void
    {
        $tech = $this->tech('Own Tech');
        $other = $this->tech('Other Tech');
        foreach (['service.view', 'service.job.view'] as $key) {
            Permission::findOrCreate($key, 'web');
        }
        $tech->user->givePermissionTo(['service.view', 'service.job.view']);
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        $this->actingAs($tech->user->fresh())->get(route('service.technician.van', ['technician' => $tech->id]))->assertOk();
        $this->get(route('service.technician.van', ['technician' => $other->id]))->assertForbidden();
        $this->post(route('service.technician.van.open', ['technician' => $tech->id]))->assertForbidden();

        $this->actingAs($this->owner)->post(route('service.technician.van.open', ['technician' => $tech->id]))->assertRedirect()->assertSessionHasNoErrors();
        $this->assertNotNull($tech->fresh()->van_warehouse_id);
    }
}
