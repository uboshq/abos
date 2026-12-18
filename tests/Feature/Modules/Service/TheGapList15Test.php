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
use App\Modules\Service\Models\Tool;
use App\Modules\Service\Models\ToolCalibration;
use App\Modules\Service\Models\ToolLoan;
use App\Modules\Service\Services\OpsReports;
use App\Modules\Service\Services\ServiceKpis;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Tests\TestCase;

/**
 * ⭐ সার্ভিসের পঞ্চদশ তালিকা (ফাঁক ৩২১–৩৩৫): ক্যালিব্রেশন বাকির ছাঁকনি আর খবর, ক্যালিব্রেশনের খাতা আর CSV, যন্ত্রের পাতা, যন্ত্র বাদ,
 *   ভিজিটের সার্ভিস রিপোর্ট, ঢোকার কথা, নিরাপত্তা যাচাই আর বিপদের খাতা, দুজনের ভিজিট আর দিনের কাগজ, যন্ত্রের নিচে যন্ত্র,
 *   KPI-তে নিরাপত্তা, টেকনিশিয়ানের হাতে থাকা যন্ত্র।
 */
final class TheGapList15Test extends TestCase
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

    private function job(): JobCard
    {
        return JobCard::query()->create([
            'branch_id' => CompanyContext::branchId(), 'document_no' => 'JOB-L15-'.uniqid(), 'received_at' => now(),
            'intake_kind' => JobCard::OWN_PAID, 'status' => JobCard::DIAGNOSING, 'customer_name' => 'L15', 'customer_phone' => '01700000321',
            'device_type' => 'phone', 'brand' => 'Test', 'model' => 'X1', 'problem' => 'x', 'diagnosis_fee' => '0', 'stage_since' => now(),
        ]);
    }

    private function technician(?User $user = null): Technician
    {
        $user ??= User::factory()->create(['is_active' => true, 'current_company_id' => CompanyContext::id(), 'current_branch_id' => CompanyContext::branchId()]);

        return Technician::query()->create(['branch_id' => CompanyContext::branchId(), 'user_id' => $user->id, 'is_active' => true]);
    }

    private function visit(Technician $tech, string $state, ?JobCard $job = null): FieldVisit
    {
        return FieldVisit::query()->create(['branch_id' => CompanyContext::branchId(), 'job_card_id' => ($job ?? $this->job())->id, 'technician_id' => $tech->id,
            'address' => 'Road 15', 'scheduled_at' => now()->startOfDay()->addHours(10), 'duration_minutes' => 60, 'state' => $state]);
    }

    private function equipment(array $with = []): Equipment
    {
        return Equipment::query()->create($with + ['customer_name' => 'Site Co', 'customer_phone' => '01711000330', 'name' => 'Chiller',
            'serial_no' => 'C-'.uniqid(), 'interval_months' => 3, 'next_service_on' => now()->addMonth()->toDateString(), 'is_active' => true]);
    }

    /** ⭐ ৩২১ + ৩২২ + ৩২৩ + ৩২৪ + ৩২৫ + ৩৩৩ + ৩৩৫ — যন্ত্রপাতির ক্যালিব্রেশন, খাতা, পাতা, বাদ, CSV, হাতে থাকা */
    public function test_tool_calibration_record_page_write_off_and_holder(): void
    {
        $due = Tool::query()->create(['code' => 'MM-321', 'name' => 'Multimeter', 'is_active' => true, 'calibration_months' => 12, 'calibration_due' => now()->subDay()->toDateString()]);
        $fine = Tool::query()->create(['code' => 'SD-321', 'name' => 'Screwdriver', 'is_active' => true, 'calibration_months' => 12, 'calibration_due' => now()->addMonths(6)->toDateString()]);
        $this->get(route('service.tool.index', ['calibration' => 1]))->assertOk()->assertSee('MM-321')->assertDontSee('SD-321');

        Artisan::call('service:tool-calibration');
        $this->assertStringContainsString('told=0', Artisan::output());
        app(SettingsService::class)->set('service.tool.calibration_notice', true);
        Artisan::call('service:tool-calibration');
        $this->assertDoesNotMatchRegularExpression('/told=0\b/', Artisan::output());

        $this->post(route('service.tool.calibrated', ['tool' => $due->id]), ['lab' => 'BSTI Lab', 'cert_no' => 'CAL-323'])->assertRedirect();
        $cal = ToolCalibration::query()->where('tool_id', $due->id)->firstOrFail();
        $this->assertSame('CAL-323', $cal->cert_no);
        $this->assertSame(now()->addMonthsNoOverflow(12)->toDateString(), $cal->next_due->toDateString());
        $this->get(route('service.tool.show', ['tool' => $due->id]))->assertOk()->assertSee('CAL-323')->assertSee('data-tool-calibrations', false);
        $this->get(route('service.tool.calibrations_csv'))->assertOk();
        $this->assertStringContainsString('CAL-323', $this->get(route('service.tool.calibrations_csv'))->streamedContent());

        $tech = $this->technician();
        $this->post(route('service.tool.lend', ['tool' => $fine->id]), ['technician_id' => $tech->id])->assertRedirect();
        $this->get(route('service.technician.index'))->assertOk()->assertSee('SD-321');
        $this->post(route('service.tool.retire', ['tool' => $fine->id]), ['retired_reason' => 'lost'])->assertSessionHasErrors('retired_reason');
        $this->post(route('service.tool.back', ['tool' => $fine->id]), [])->assertRedirect();
        $this->post(route('service.tool.retire', ['tool' => $fine->id]), [])->assertSessionHasErrors('retired_reason');
        $this->post(route('service.tool.retire', ['tool' => $fine->id]), ['retired_reason' => 'lost on site'])->assertRedirect();
        $fine->refresh();
        $this->assertFalse($fine->is_active);
        $this->assertSame('lost on site', $fine->retired_reason);
        $this->post(route('service.tool.lend', ['tool' => $fine->id]), ['technician_id' => $tech->id])->assertSessionHasErrors('technician_id');
        $this->assertSame(1, ToolLoan::query()->where('tool_id', $fine->id)->count());
        $this->get(route('service.tool.show', ['tool' => $fine->id]))->assertOk()->assertSee('data-tool-loan', false);
    }

    /** ⭐ ৩২৬ + ৩২৭ + ৩২৮ + ৩৩২ + ৩৩৪ — ঢোকার কথা, নিরাপত্তা যাচাই, বিপদের খাতা, KPI, সার্ভিস রিপোর্ট */
    public function test_access_note_safety_check_hazard_log_and_visit_report(): void
    {
        $tech = $this->technician($this->owner);
        $job = $this->job();
        $e = $this->equipment(['access_note' => 'Gate code 4321']);
        $job->forceFill(['equipment_id' => $e->id])->save();
        $v = $this->visit($tech, FieldVisit::PLANNED, $job);
        $this->get(route('service.field.show', ['visit' => $v->id]))->assertOk()->assertSee('Gate code 4321')->assertSee('data-visit-access', false);

        app(SettingsService::class)->set('service.field.safety_checks', "Power isolated\nLadder sound");
        $this->get(route('service.field.show', ['visit' => $v->id]))->assertOk()->assertSee('data-visit-safety', false);
        $this->post(route('service.field.arrive', ['visit' => $v->id]), ['safety' => [0 => '1']])->assertSessionHasErrors('safety.1');
        $this->assertSame(FieldVisit::PLANNED, $v->fresh()->state);
        $this->post(route('service.field.arrive', ['visit' => $v->id]), ['safety' => [0 => '1', 1 => '1'], 'hazard_note' => 'Loose wiring'])->assertRedirect();
        $v->refresh();
        $this->assertSame(FieldVisit::ARRIVED, $v->state);
        $this->assertSame(['Power isolated', 'Ladder sound'], $v->safety);
        $this->assertSame('Loose wiring', $v->hazard_note);

        $this->assertCount(1, app(OpsReports::class)->hazards(now()->subDay(), now()->addDay()));
        $this->get(route('service.report.hazards'))->assertOk()->assertSee('Loose wiring');
        $s = app(ServiceKpis::class)->fieldSafety(now()->subDay(), now()->addDay());
        $this->assertSame([1, 1, 1, 0], [$s['arrived'], $s['checked'], $s['hazards'], $s['crew']]);
        $this->get(route('service.report.kpi'))->assertOk()->assertSee('data-kpi-safety', false);

        $this->get(route('service.field.report', ['visit' => $v->id]))->assertNotFound();
        $v->forceFill(['state' => FieldVisit::DONE, 'finished_at' => now(), 'work_done' => 'Fixed', 'signer_name' => 'Mr Site'])->save();
        $this->get(route('service.field.report', ['visit' => $v->id]))->assertOk()->assertHeader('Content-Type', 'application/pdf');
        $this->get(route('service.field.show', ['visit' => $v->id]))->assertOk()->assertSee('data-visit-report', false);
    }

    /** ⭐ ৩২৯ + ৩৩১ — দুজনের ভিজিট: সহকারী বাছাইয়ের নিয়ম, তাঁর সময় আটকে, দিনের কাগজে */
    public function test_second_technician_on_a_visit_and_the_day_sheet(): void
    {
        $lead = $this->technician($this->owner);
        $helper = $this->technician();
        $at = now()->addDay()->setTime(10, 0);
        $base = ['technician_id' => $lead->id, 'address' => 'Road 329', 'scheduled_at' => $at->format('Y-m-d\TH:i'), 'duration_minutes' => 60];

        $this->post(route('service.field.schedule', ['job' => $this->job()->id]), $base + ['helper_technician_id' => $lead->id])->assertSessionHasErrors('helper_technician_id');
        $busy = FieldVisit::query()->create(['branch_id' => CompanyContext::branchId(), 'job_card_id' => $this->job()->id, 'technician_id' => $helper->id,
            'address' => 'Elsewhere', 'scheduled_at' => $at->copy()->addMinutes(30), 'duration_minutes' => 60, 'state' => FieldVisit::PLANNED]);
        $this->post(route('service.field.schedule', ['job' => $this->job()->id]), $base + ['helper_technician_id' => $helper->id])->assertSessionHasErrors('helper_technician_id');
        $busy->forceFill(['state' => FieldVisit::CANCELLED])->save();

        $job = $this->job();
        $this->post(route('service.field.schedule', ['job' => $job->id]), $base + ['helper_technician_id' => $helper->id])->assertSessionHasNoErrors();
        $v = FieldVisit::query()->where('job_card_id', $job->id)->firstOrFail();
        $this->assertSame($helper->id, (int) $v->helper_technician_id);
        $this->get(route('service.field.show', ['visit' => $v->id]))->assertOk()->assertSee('data-visit-helper', false);
        $this->get(route('service.field.day_sheet', ['date' => $at->toDateString()]))->assertOk()
            ->assertSee('data-day-sheet-helping', false)->assertSee('data-day-sheet-help="'.$v->id.'"', false);

        // ⓘ সহকারী এখন ব্যস্ত — একই সময়ে তাঁকে প্রধান করে আরেকটা ভিজিট নয়
        $this->post(route('service.field.schedule', ['job' => $this->job()->id]), ['technician_id' => $helper->id] + $base)->assertSessionHasErrors('scheduled_at');
    }

    /** ⭐ ৩৩০ — যন্ত্রের নিচে যন্ত্র: একই গ্রাহকের, এক ধাপ */
    public function test_machine_under_a_bigger_machine(): void
    {
        $big = $this->equipment(['name' => 'Chiller plant']);
        $small = $this->equipment(['name' => 'Pump 330']);
        $other = $this->equipment(['name' => 'Other site', 'customer_name' => 'Other Co', 'customer_phone' => '01711000999']);

        $this->put(route('service.equipment.update', ['equipment' => $small->id]), ['name' => 'Pump 330', 'parent_id' => $other->id])->assertSessionHasErrors('parent_id');
        $this->put(route('service.equipment.update', ['equipment' => $small->id]), ['name' => 'Pump 330', 'parent_id' => $big->id])->assertSessionHasNoErrors();
        $this->assertSame($big->id, (int) $small->fresh()->parent_id);
        $this->get(route('service.equipment.show', ['equipment' => $big->id]))->assertOk()->assertSee('data-equipment-children', false)->assertSee('Pump 330');
        $this->get(route('service.equipment.show', ['equipment' => $small->id]))->assertOk()->assertSee('data-equipment-parent', false);

        $third = $this->equipment(['name' => 'Tower']);
        $this->put(route('service.equipment.update', ['equipment' => $big->id]), ['name' => 'Chiller plant', 'parent_id' => $third->id])->assertSessionHasErrors('parent_id');
    }
}
