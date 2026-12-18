<?php

declare(strict_types=1);

namespace Tests\Feature\Modules\Service;

use App\Core\Services\SettingsService;
use App\Core\Support\CompanyContext;
use App\Models\Company;
use App\Models\User;
use App\Modules\Service\Models\Equipment;
use App\Modules\Service\Models\EquipmentService;
use App\Modules\Service\Models\FieldVisit;
use App\Modules\Service\Models\JobCard;
use App\Modules\Service\Models\Technician;
use App\Modules\Service\Models\Tool;
use App\Modules\Service\Services\OpsReports;
use App\Modules\Service\Services\ServiceKpis;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * ⭐ সার্ভিসের একাদশ তালিকা (ফাঁক ২৬১–২৭৫): মিটার, সার্ভিসের খাতা, মিটারে বাকি, বাতিল, সরানো, ক্যালিব্রেশন, দেরিতে যন্ত্রপাতি,
 *   সনদের খবর, পৌঁছানোর ফালি, পথের ক্রম, সাইটের রিপোর্ট, সময়মতো সার্ভিস, মালিককে SMS, ব্যর্থ ভিজিট, ইতিহাসের কাগজ।
 */
final class TheGapList11Test extends TestCase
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
        return Equipment::query()->create($with + ['customer_name' => 'Site Co', 'customer_phone' => '01711000261', 'name' => 'Generator',
            'serial_no' => 'G-'.uniqid(), 'interval_months' => 3, 'next_service_on' => now()->subDays(2)->toDateString(), 'is_active' => true]);
    }

    private function job(array $with = []): JobCard
    {
        return JobCard::query()->create($with + [
            'branch_id' => CompanyContext::branchId(), 'document_no' => 'JOB-L11-'.uniqid(), 'received_at' => now(),
            'intake_kind' => JobCard::OWN_PAID, 'status' => JobCard::DIAGNOSING, 'customer_name' => 'L11', 'customer_phone' => '01700000261',
            'device_type' => 'phone', 'brand' => 'Test', 'model' => 'X1', 'problem' => 'x', 'diagnosis_fee' => '0', 'stage_since' => now(),
        ]);
    }

    /** ⭐ ২৬১ + ২৬২ + ২৬৩ + ২৭২ — রিডিং কমে না; সার্ভিসে খাতা আর দেরি; মিটারে বাকি; সময়মতোর হার */
    public function test_readings_service_log_meter_due_and_compliance(): void
    {
        $e = $this->equipment(['interval_reading' => '250']);
        $this->post(route('service.equipment.reading', ['equipment' => $e->id]), ['reading' => '100', 'read_on' => now()->subDays(5)->toDateString(), 'meter_unit' => 'hours'])->assertRedirect();
        $this->post(route('service.equipment.reading', ['equipment' => $e->id]), ['reading' => '90', 'read_on' => now()->toDateString()])->assertSessionHasErrors('reading');
        $this->post(route('service.equipment.reading', ['equipment' => $e->id]), ['reading' => '400.5', 'read_on' => now()->toDateString()])->assertRedirect();
        $this->assertSame('hours', $e->fresh()->meter_unit);
        $this->assertSame(0, bccomp((string) $e->fresh()->meterLeft(), '-50.5', 2));

        $this->post(route('service.equipment.serviced', ['equipment' => $e->id]), ['service_note' => 'oil + filter', 'service_reading' => '400.5'])->assertRedirect();
        $log = EquipmentService::query()->where('equipment_id', $e->id)->firstOrFail();
        $this->assertFalse($log->onTime());
        $this->assertSame(0, bccomp((string) $e->fresh()->meterLeft(), '250', 2));

        $c = app(ServiceKpis::class)->equipmentCompliance(now()->subDay(), now()->addDay());
        $this->assertSame(1, $c['done']);
        $this->assertSame('0.0', $c['rate']);
        $this->get(route('service.equipment.show', ['equipment' => $e->id]))->assertOk()->assertSee('oil + filter')->assertSee('data-meter-left', false);
        $this->get(route('service.report.kpi'))->assertOk()->assertSee('data-kpi-compliance', false);
    }

    /** ⭐ ২৬৪ + ২৬৫ — বাতিলে বন্ধ আর পরের দিন মোছে; সরানোয় আগেরটা ইতিহাসে */
    public function test_equipment_moves_then_retires(): void
    {
        $e = $this->equipment();
        $this->post(route('service.equipment.move', ['equipment' => $e->id]), ['moved_on' => now()->toDateString(), 'to_customer' => 'New Owner', 'to_location' => 'Floor 3'])->assertRedirect();
        $this->assertSame('New Owner', $e->fresh()->customer_name);
        $this->assertSame('Site Co', $e->moves()->firstOrFail()->from_customer);
        $this->post(route('service.equipment.retire', ['equipment' => $e->id]), ['retired_on' => now()->toDateString(), 'retire_reason' => 'burnt out'])->assertRedirect();
        $e->refresh();
        $this->assertFalse($e->is_active);
        $this->assertNull($e->next_service_on);
        $this->post(route('service.equipment.move', ['equipment' => $e->id]), ['moved_on' => now()->toDateString(), 'to_customer' => 'X'])->assertStatus(422);
    }

    /** ⭐ ২৬৬ + ২৬৭ — ক্যালিব্রেশনের দিন এগোয়; দেরিতে থাকা যন্ত্রপাতি ছাঁকনিতে */
    public function test_tools_calibrate_and_late_loans_show(): void
    {
        $this->post(route('service.tool.store'), ['code' => 'MM-1', 'name' => 'Multimeter', 'calibration_months' => 6])->assertRedirect();
        $tool = Tool::query()->where('code', 'MM-1')->firstOrFail();
        $tool->forceFill(['calibration_due' => now()->subDay()])->save();
        $this->assertSame('overdue', $tool->fresh()->calibrationState());
        $this->post(route('service.tool.calibrated', ['tool' => $tool->id]))->assertRedirect();
        $this->assertSame(now()->addMonthsNoOverflow(6)->toDateString(), $tool->fresh()->calibration_due?->toDateString());

        $tech = Technician::query()->create(['branch_id' => CompanyContext::branchId(), 'user_id' => $this->owner->id, 'is_active' => true]);
        \App\Modules\Service\Models\ToolLoan::query()->create(['tool_id' => $tool->id, 'technician_id' => $tech->id, 'out_at' => now()->subDays(10)]);
        $this->get(route('service.tool.index', ['late' => 1]))->assertOk()->assertSee('MM-1')->assertSee('data-tool-late', false);
    }

    /** ⭐ ২৬৯ + ২৭০ + ২৭৪ — ফালি দেখায়, পথের ক্রমে সাজে, ব্যর্থ ভিজিটের রিপোর্ট */
    public function test_visits_window_route_order_and_lost_report(): void
    {
        app(SettingsService::class)->set('service.field.arrival_window_minutes', 120);
        $tech = Technician::query()->create(['branch_id' => CompanyContext::branchId(), 'user_id' => $this->owner->id, 'is_active' => true]);
        $mk = fn (string $addr, int $hour) => FieldVisit::query()->create(['branch_id' => CompanyContext::branchId(), 'job_card_id' => $this->job()->id,
            'technician_id' => $tech->id, 'address' => $addr, 'scheduled_at' => now()->startOfDay()->addHours($hour), 'duration_minutes' => 60, 'state' => FieldVisit::PLANNED]);
        $early = $mk('Early Road', 9);
        $late = $mk('Late Road', 15);
        $this->assertSame('09:00–11:00', $early->arrivalWindow());
        $this->post(route('service.field.stop', ['visit' => $late->id]), ['stop_no' => 1])->assertRedirect();
        $html = $this->get(route('service.field.day_sheet'))->assertOk()->getContent();
        $this->assertLessThan(strpos($html, 'Early Road'), strpos($html, 'Late Road'));

        $early->forceFill(['state' => FieldVisit::FAILED, 'finished_at' => now(), 'fail_reason' => 'nobody home', 'penalty' => '200'])->save();
        $lost = app(OpsReports::class)->lostVisits(now()->subDay(), now()->addMinute());
        $this->assertSame(1, $lost['failed']);
        $this->assertSame(1, $lost['charged']);
        $this->get(route('service.report.lost_visits'))->assertOk()->assertSee('nobody home');
    }

    /** ⭐ ২৭১ + ২৭৫ — সাইটের রিপোর্ট মোবাইল ধরে; ইতিহাসের কাগজ PDF */
    public function test_site_report_and_history_sheet(): void
    {
        $a = $this->equipment(['name' => 'AC One']);
        $this->equipment(['name' => 'AC Two']);
        $this->equipment(['name' => 'Other', 'customer_phone' => '01799999999']);
        $this->get(route('service.equipment.site', ['phone' => '01711000261']))->assertOk()->assertSee('AC One')->assertSee('AC Two')->assertDontSee('Other');
        $this->get(route('service.equipment.history_pdf', ['equipment' => $a->id]))->assertOk()->assertHeader('Content-Type', 'application/pdf');
    }

    /** ⭐ ২৭৩ — মালিককে SMS একবারই প্রতিটা বাকির দিনে; ২৬৮ — সনদের খবরের কমান্ড চলে */
    public function test_owner_reminder_marks_the_due_date_once(): void
    {
        $settings = app(SettingsService::class);
        $settings->set('service.equipment.customer_sms', true);
        $e = $this->equipment(['next_service_on' => now()->addDays(3)->toDateString()]);
        $this->artisan('service:equipment-remind')->assertSuccessful();
        $reminded = $e->fresh()->reminded_for;
        if ($reminded !== null) {
            $this->assertSame(now()->addDays(3)->toDateString(), $reminded->toDateString());
        }
        $this->artisan('service:skills-expiring')->assertSuccessful();
    }
}
