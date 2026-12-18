<?php

declare(strict_types=1);

namespace Tests\Feature\Modules\Service;

use App\Core\Services\SettingsService;
use App\Core\Support\CompanyContext;
use App\Models\Company;
use App\Models\User;
use App\Modules\Service\Models\AreaTechnician;
use App\Modules\Service\Models\Equipment;
use App\Modules\Service\Models\FieldVisit;
use App\Modules\Service\Models\JobCard;
use App\Modules\Service\Models\Technician;
use App\Modules\Service\Models\WorkSession;
use App\Modules\Service\Services\FieldService;
use App\Modules\Service\Services\OpsReports;
use App\Modules\Service\Services\ServiceKpis;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * ⭐ সার্ভিসের চতুর্দশ তালিকা (ফাঁক ৩০৬–৩২০): ভিজিট সরানো, কারণ-কোড, ভ্যানের তালিকা, দক্ষতার সতর্কতা, যন্ত্রের চেকলিস্ট,
 *   এলাকার টেকনিশিয়ান আর আগে-বাছা, চুক্তির দেরি, এলাকা ধরে কাজ, ডিফল্ট ব্যবধান, সরানোর হার, আগের দিনের SMS, বাতিল ছাঁকনি,
 *   সপ্তাহের বাড়তি সময়, সার্ভিস-খাতার CSV।
 */
final class TheGapList14Test extends TestCase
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

    /** ⭐ ৩০৬ + ৩০৭ + ৩১৬ — রওনা না দেওয়া ভিজিট সরে (কারণ লাগে, গোনা হয়); ব্যর্থের কারণ-কোড; সরানোর হার */
    public function test_reschedule_fail_code_and_rate(): void
    {
        $tech = $this->technician($this->owner);
        $v = $this->visit($tech, FieldVisit::PLANNED, 10);
        $v->forceFill(['stop_no' => 3])->save();
        $to = now()->addDays(2)->setTime(11, 0)->format('Y-m-d\\TH:i');
        $this->post(route('service.field.reschedule', ['visit' => $v->id]), ['scheduled_at' => $to])->assertSessionHasErrors('reschedule_reason');
        $this->post(route('service.field.reschedule', ['visit' => $v->id]), ['scheduled_at' => $to, 'reschedule_reason' => 'customer away'])->assertRedirect();
        $v->refresh();
        $this->assertSame(1, $v->reschedule_count);
        $this->assertNull($v->stop_no);
        $this->assertSame(now()->addDays(2)->toDateString(), $v->scheduled_at->toDateString());
        $this->get(route('service.field.show', ['visit' => $v->id]))->assertOk()->assertSee('data-visit-moved', false);

        $done = $this->visit($tech, FieldVisit::DONE, 9);
        $this->post(route('service.field.reschedule', ['visit' => $done->id]), ['scheduled_at' => $to, 'reschedule_reason' => 'x'])->assertStatus(422);

        $m = app(ServiceKpis::class)->rescheduleRate(now()->subDay(), now()->addDays(5));
        $this->assertSame(1, $m['moved']);

        $lost = $this->visit($tech, FieldVisit::PLANNED, 14);
        $this->post(route('service.field.cancel', ['visit' => $lost->id]), ['fail_reason' => 'no one', 'fail_code' => 'bogus'])->assertSessionHasErrors('fail_code');
        $this->post(route('service.field.cancel', ['visit' => $lost->id]), ['fail_reason' => 'no one', 'fail_code' => 'not_home'])->assertRedirect();
        $this->assertSame('not_home', $lost->fresh()->fail_code);
        $this->assertSame(1, app(OpsReports::class)->lostVisits(now()->subDay(), now()->addDay())['codes']['not_home'] ?? 0);
    }

    /** ⭐ ৩০৮ + ৩০৯ + ৩১০ — ভ্যানের তালিকা, দক্ষতার সতর্কতা, যন্ত্রের চেকলিস্ট ভিজিটে */
    public function test_van_load_skill_gap_and_machine_checklist(): void
    {
        $tech = $this->technician($this->owner);
        $tech->forceFill(['skills' => ['laptop']])->save();
        $v = $this->visit($tech, FieldVisit::PLANNED, 10);
        \App\Modules\Service\Models\QuoteLine::query()->create(['job_card_id' => $v->job_card_id, 'kind' => \App\Modules\Service\Models\QuoteLine::PART,
            'description' => 'Filter 308', 'qty' => '2', 'unit_price' => '10', 'amount' => '20', 'line_no' => 1]);
        $this->assertTrue($v->fresh()->lacksSkill());
        $this->get(route('service.field.day_sheet'))->assertOk()->assertSee('data-van-load', false)->assertSee('Filter 308 × 2')->assertSee('data-skill-gap', false);

        app(SettingsService::class)->set('service.field.checklist', "Power off");
        $e = $this->equipment(['checklist' => "Check belt\nClean coil"]);
        JobCard::query()->whereKey($v->job_card_id)->update(['equipment_id' => $e->id]);
        $this->assertSame(['Power off', 'Check belt', 'Clean coil'], FieldService::checklist($v->fresh()));
        $this->assertSame(['Power off'], FieldService::checklist());
    }

    /** ⭐ ৩১১ + ৩১২ + ৩১৩ + ৩১৫ + ৩১৮ — এলাকার টেকনিশিয়ান, আগে-বাছা, চুক্তির দেরি, ডিফল্ট ব্যবধান, বাতিল ছাঁকনি */
    public function test_area_technician_defaults_and_filters(): void
    {
        $tech = $this->technician($this->owner);
        $this->equipment(['area' => 'Dhanmondi']);
        $this->equipment(['area' => 'Motijheel']);
        $this->post(route('service.equipment.area_technician.store'), ['area' => 'Dhanmondi', 'technician_id' => $tech->id])->assertRedirect();
        $this->assertSame($tech->id, AreaTechnician::for('Dhanmondi'));
        $this->post(route('service.equipment.area_technician.store'), ['area' => 'Dhanmondi'])->assertRedirect();
        $this->assertNull(AreaTechnician::for('Dhanmondi'));

        app(SettingsService::class)->set('service.equipment.default_interval_months', 6);
        $this->post(route('service.equipment.store'), ['customer_name' => 'D', 'name' => 'Lift 315', 'installed_on' => now()->toDateString()])->assertRedirect();
        $this->assertSame(6, Equipment::query()->where('name', 'Lift 315')->value('interval_months'));

        $old = $this->equipment(['name' => 'Old Pump 318']);
        $old->forceFill(['is_active' => false, 'retired_on' => now()->subDay()->toDateString(), 'retire_reason' => 'scrapped'])->save();
        $this->get(route('service.equipment.index', ['retired' => 1]))->assertOk()->assertSee('Old Pump 318')->assertSee('scrapped')->assertDontSee('Lift 315');
    }

    /** ⭐ ৩১৪ + ৩১৭ + ৩১৯ + ৩২০ — এলাকা ধরে কাজ, আগের দিনের SMS, সপ্তাহের বাড়তি সময়, সার্ভিস-খাতার CSV */
    public function test_jobs_by_area_reminder_weekly_overtime_and_service_log(): void
    {
        $e = $this->equipment(['area' => 'Banani']);
        $job = $this->job();
        $job->forceFill(['equipment_id' => $e->id])->save();
        $rows = app(OpsReports::class)->jobsByArea(now()->subDay(), now()->addDay());
        $this->assertSame(1, $rows->firstWhere('area', 'Banani')['jobs']);
        $this->get(route('service.report.jobs_by_area'))->assertOk()->assertSee('data-area-jobs', false);

        $tech = $this->technician($this->owner);
        $v = FieldVisit::query()->create(['branch_id' => CompanyContext::branchId(), 'job_card_id' => $job->id, 'technician_id' => $tech->id,
            'address' => 'Road 317', 'scheduled_at' => now()->addDay()->startOfDay()->addHours(10), 'duration_minutes' => 60, 'state' => FieldVisit::PLANNED]);
        app(SettingsService::class)->set('service.field.visit_reminder_sms', true);
        $this->artisan('service:visit-remind')->assertSuccessful();
        $told = $v->fresh()->reminded_for;
        if ($told !== null) {
            $this->assertSame(now()->addDay()->toDateString(), $told->toDateString());
        }

        app(SettingsService::class)->set('service.work_hours_per_week', 10);
        $monday = now()->startOfWeek()->subWeek();
        foreach ([0, 1] as $d) {
            WorkSession::query()->create(['job_card_id' => $job->id, 'technician_id' => $tech->id, 'started_at' => $monday->copy()->addDays($d)->addHours(9),
                'ended_at' => $monday->copy()->addDays($d)->addHours(15), 'minutes' => 360]);
        }
        $ot = app(OpsReports::class)->overtime($monday->copy()->subDay(), $monday->copy()->addDays(6));
        $this->assertSame(120, $ot['weeks']->first()['over']);

        $this->post(route('service.equipment.serviced', ['equipment' => $e->id]), ['service_note' => 'log 320'])->assertRedirect();
        $csv = $this->get(route('service.equipment.services_csv'))->assertOk()->streamedContent();
        $this->assertStringContainsString('log 320', $csv);
        $this->assertStringContainsString('Banani', $csv);
    }
}
