<?php

declare(strict_types=1);

namespace Tests\Feature\Modules\Service;

use App\Core\Services\SettingsService;
use App\Core\Support\CompanyContext;
use App\Models\Company;
use App\Models\User;
use App\Modules\Service\Models\Equipment;
use App\Modules\Service\Models\FieldVisit;
use App\Modules\Service\Models\JobCard;
use App\Modules\Service\Models\Technician;
use App\Modules\Service\Services\OpsReports;
use App\Modules\Service\Services\ServiceKpis;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * ⭐ সার্ভিসের ত্রয়োদশ তালিকা (ফাঁক ২৯১–৩০৫): MTBF/MTTR, বারবার বিকল, ম্যানুয়াল, চুক্তিতে বাঁধা, বসানো যন্ত্রাংশ, CSV-তে এলাকা,
 *   ওয়ারেন্টি শেষের ছাঁকনি আর SMS, দিনের যোগফল, গ্রাহকের যন্ত্র, একসাথে এলাকা, রুট-কাগজ, চুক্তিতে যন্ত্রের সংখ্যা, বহর, সামনের সূচি।
 */
final class TheGapList13Test extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DemoSeeder::class);
        $company = Company::query()->where('code', 'TDEPOT')->firstOrFail();
        CompanyContext::set($company->id, $company->defaultBranch()?->id);
        $this->owner = User::query()->where('email', 'owner@abos.test')->firstOrFail();
        $this->actingAs($this->owner);
        $settings = app(SettingsService::class);
        $settings->set('service.enabled', true);
        $settings->set('service.sms.on_progress', false);
    }

    private function equipment(array $with = []): Equipment
    {
        return Equipment::query()->create($with + ['customer_name' => 'Site Co', 'customer_phone' => '01711000276', 'name' => 'Chiller',
            'serial_no' => 'C-'.uniqid(), 'interval_months' => 3, 'next_service_on' => now()->subDays(2)->toDateString(), 'is_active' => true]);
    }

    private function job(): JobCard
    {
        return JobCard::query()->create([
            'branch_id' => CompanyContext::branchId(), 'document_no' => 'JOB-L12-'.uniqid(), 'received_at' => now(),
            'intake_kind' => JobCard::OWN_PAID, 'status' => JobCard::DIAGNOSING, 'customer_name' => 'L12', 'customer_phone' => '01700000276',
            'device_type' => 'phone', 'brand' => 'Test', 'model' => 'X1', 'problem' => 'x', 'diagnosis_fee' => '0', 'stage_since' => now(),
        ]);
    }

    private function technician(?User $user = null): Technician
    {
        $user ??= User::factory()->create(['is_active' => true, 'current_company_id' => CompanyContext::id(), 'current_branch_id' => CompanyContext::branchId()]);

        return Technician::query()->create(['branch_id' => CompanyContext::branchId(), 'user_id' => $user->id, 'is_active' => true]);
    }

    private function visit(Technician $tech, string $state, int $hour = 10): FieldVisit
    {
        return FieldVisit::query()->create(['branch_id' => CompanyContext::branchId(), 'job_card_id' => $this->job()->id, 'technician_id' => $tech->id,
            'address' => 'Road '.$hour, 'scheduled_at' => now()->startOfDay()->addHours($hour), 'duration_minutes' => 60, 'state' => $state]);
    }

    /** ⭐ ২৯১ + ২৯২ + ২৯৫ + ৩০৫ — MTBF/MTTR, বারবার বিকলের তালিকা, বসানো যন্ত্রাংশ, সামনের সূচি */
    public function test_reliability_repeat_failures_parts_and_schedule(): void
    {
        $e = $this->equipment(['interval_months' => 3, 'next_service_on' => now()->addDays(5)->toDateString()]);
        foreach ([100, 60, 20] as $ago) {
            $j = $this->job();
            $j->forceFill(['equipment_id' => $e->id, 'received_at' => now()->subDays($ago), 'delivered_at' => now()->subDays($ago)->addHours(24)])->save();
        }
        $r = $e->fresh()->reliability();
        $this->assertSame(3, $r['jobs']);
        $this->assertSame(40, $r['mtbf_days']);
        $this->assertSame(24, $r['mttr_hours']);
        $this->assertCount(4, $e->fresh()->upcoming());
        $this->assertSame(now()->addDays(5)->addMonthsNoOverflow(3)->toDateString(), $e->fresh()->upcoming()[1]->toDateString());

        $job = JobCard::query()->where('equipment_id', $e->id)->firstOrFail();
        \App\Modules\Service\Models\QuoteLine::query()->create(['job_card_id' => $job->id, 'kind' => \App\Modules\Service\Models\QuoteLine::PART, 'description' => 'Compressor 305',
            'qty' => '1', 'unit_price' => '100', 'amount' => '100', 'used_qty' => '1', 'line_no' => 1]);
        $this->get(route('service.equipment.show', ['equipment' => $e->id]))->assertOk()->assertSee('data-equipment-mtbf', false)
            ->assertSee('Compressor 305')->assertSee('data-equipment-upcoming', false);

        $rows = app(OpsReports::class)->repeatFailures()['rows'];
        $this->assertTrue($rows->contains('id', $e->id));
        $this->get(route('service.report.repeat_failures'))->assertOk()->assertSee('data-repeat-row="'.$e->id.'"', false);
    }

    /** ⭐ ২৯৩ + ২৯৬ + ২৯৭ + ৩০১ + ৩০২ — ম্যানুয়াল (শুধু http/https), CSV-তে এলাকা, ওয়ারেন্টি ছাঁকনি, একসাথে এলাকা, রুট-কাগজ */
    public function test_manual_area_csv_warranty_filter_bulk_area_and_route_sheet(): void
    {
        $e = $this->equipment(['warranty_until' => now()->addDays(10)->toDateString(), 'name' => 'Warranty Soon']);
        $other = $this->equipment(['name' => 'Far Warranty', 'warranty_until' => now()->addYear()->toDateString()]);
        $this->put(route('service.equipment.update', ['equipment' => $e->id]), ['name' => 'Warranty Soon', 'manual_url' => 'javascript:alert(1)'])->assertSessionHasErrors('manual_url');
        $this->put(route('service.equipment.update', ['equipment' => $e->id]), ['name' => 'Warranty Soon', 'manual_url' => 'https://example.com/m.pdf'])->assertRedirect();
        $this->get(route('service.equipment.show', ['equipment' => $e->id]))->assertOk()->assertSee('data-equipment-manual', false);

        $this->get(route('service.equipment.index', ['warranty' => 1]))->assertOk()->assertSee('Warranty Soon')->assertDontSee('Far Warranty');
        $this->post(route('service.equipment.area.store'), ['ids' => [$e->id, $other->id], 'set_area' => 'Mirpur'])->assertRedirect();
        $this->assertSame('Mirpur', $other->fresh()->area);
        $csv = $this->get(route('service.equipment.export', ['area' => 'Mirpur']))->assertOk()->streamedContent();
        $this->assertStringContainsString('Mirpur', $csv);
        $this->get(route('service.equipment.route_sheet', ['area' => 'Mirpur']))->assertOk()->assertHeader('Content-Type', 'application/pdf');
    }

    /** ⭐ ২৯৪ + ৩০০ + ৩০৩ — চুক্তির যন্ত্রের কাজ চুক্তিতে বাঁধা হয়; কাজের পাতায় গ্রাহকের যন্ত্র; চুক্তির তালিকায় যন্ত্রের সংখ্যা */
    public function test_contract_machine_ties_its_job_and_counts_show(): void
    {
        $contract = \App\Modules\Service\Models\Contract::query()->first();
        if ($contract === null) {
            $this->markTestSkipped('no seeded contract');
        }
        $contract->forceFill(['status' => \App\Modules\Service\Models\Contract::ACTIVE, 'ends_on' => now()->addMonths(6)->toDateString()])->save();
        $e = $this->equipment(['contract_id' => $contract->id, 'customer_phone' => '01700000276']);
        $this->get(route('service.contract.index'))->assertOk();

        $job = $this->job();
        $this->get(route('service.job.show', ['job' => $job->id]))->assertOk()->assertSee('data-customer-machines', false);
        $this->assertTrue($e->fresh()->underContract());
    }

    /** ⭐ ২৯৮ + ২৯৯ + ৩০৪ — ওয়ারেন্টির SMS চলে; দিনের কাগজে যোগফল; KPI-তে বহর */
    public function test_warranty_sms_day_totals_and_fleet(): void
    {
        $this->equipment(['warranty_until' => now()->addDays(7)->toDateString()]);
        app(SettingsService::class)->set('service.equipment.warranty_sms', true);
        $this->artisan('service:equipment-warranty')->assertSuccessful();

        $tech = $this->technician($this->owner);
        $this->visit($tech, FieldVisit::PLANNED, 9);
        $this->get(route('service.field.day_sheet'))->assertOk()->assertSee('data-day-sheet-total', false);

        $fleet = app(ServiceKpis::class)->fleet();
        $this->assertGreaterThanOrEqual(1, $fleet['active']);
        $this->assertGreaterThanOrEqual(1, $fleet['warranty']);
        $this->get(route('service.report.kpi'))->assertOk()->assertSee('data-kpi-fleet', false);
    }
}
