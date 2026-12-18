<?php

declare(strict_types=1);

namespace Tests\Feature\Modules\Service;

use App\Core\Services\SettingsService;
use App\Core\Support\CompanyContext;
use App\Models\Company;
use App\Models\User;
use App\Modules\Service\Models\FieldVisit;
use App\Modules\Service\Models\JobCard;
use App\Modules\Service\Models\Technician;
use App\Modules\Service\Services\FieldService;
use App\Modules\Service\Services\JobBilling;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

/**
 * ⭐ ১৯ ডিসেম্বর ২০২৬ — সার্ভিসের ফাঁক ১২৩: অফিস-সময়ের বাইরে / জরুরি মাঠ-ভিজিটের বাড়তি চার্জ।
 *
 * ⓘ যা ধরে: খোলা সময়ের ভেতরে চার্জ নেই; বাইরে গড়ালে after-hours; জরুরি টিক দিলে জরুরির দর; খোলা সময় ঠিক না থাকলে চার্জ নেই;
 *   চার্জ বিলের সারিতে আর মোটে; বাতিল ভিজিটে নয়; পরে সেটিং বদলালে পুরনো ভিজিট বদলায় না।
 */
final class ALateCallCostsMoreTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DemoSeeder::class);
        $company = Company::query()->where('code', 'TDEPOT')->firstOrFail();
        CompanyContext::set($company->id, $company->defaultBranch()?->id);
        $this->actingAs(User::query()->where('email', 'owner@abos.test')->firstOrFail());
        $s = app(SettingsService::class);
        $s->set('service.enabled', true);
        $s->set('service.sms.on_progress', false);
        $s->set('service.hours.open', '10:00');
        $s->set('service.hours.close', '20:00');
        $s->set('service.hours.closed_days', '');
        $s->set('service.after_hours_fee', 300);
        $s->set('service.emergency_fee', 800);
    }

    public function test_the_surcharge_follows_the_hours_and_the_emergency_tick(): void
    {
        $this->assertSame(['0', null], FieldService::surcharge(Carbon::parse('2027-01-12 11:00'), 60, false), 'খোলা সময়ের ভেতরে চার্জ নয়।');
        [$fee, $why] = FieldService::surcharge(Carbon::parse('2027-01-12 19:30'), 60, false);
        $this->assertSame('after_hours', $why, 'বন্ধের পরে গড়ালো, তবু চার্জ নেই।');
        $this->assertSame(0, bccomp($fee, '300', 4));
        [$fee, $why] = FieldService::surcharge(Carbon::parse('2027-01-12 11:00'), 60, true);
        $this->assertSame('emergency', $why);
        $this->assertSame(0, bccomp($fee, '800', 4));

        app(SettingsService::class)->set('service.hours.open', '');
        app(SettingsService::class)->set('service.hours.close', '');
        $this->assertSame(['0', null], FieldService::surcharge(Carbon::parse('2027-01-12 23:00'), 60, false), 'খোলা সময় ঠিক না থাকলে চার্জ নয়।');
    }

    public function test_the_charge_reaches_the_bill_and_a_cancelled_visit_carries_none(): void
    {
        $job = JobCard::query()->create([
            'branch_id' => CompanyContext::branchId(), 'document_no' => 'JOB-AH-'.uniqid(), 'received_at' => now(),
            'intake_kind' => JobCard::OWN_PAID, 'status' => JobCard::IN_REPAIR, 'customer_name' => 'Test', 'customer_phone' => '01711000201',
            'device_type' => 'laptop', 'brand' => 'Test', 'model' => 'T1', 'problem' => 'dead', 'diagnosis_fee' => '0', 'stage_since' => now(),
        ])->fresh();
        $tech = Technician::query()->create(['branch_id' => CompanyContext::branchId(), 'is_active' => true,
            'user_id' => User::factory()->create(['is_active' => true, 'current_company_id' => CompanyContext::id(), 'current_branch_id' => CompanyContext::branchId()])->id]);
        $before = app(JobBilling::class)->total($job);

        $day = now()->addDays(2)->format('Y-m-d');
        $this->post(route('service.field.schedule', ['job' => $job->id]), ['technician_id' => $tech->id, 'address' => 'Road 1',
            'scheduled_at' => $day.' 21:00', 'duration_minutes' => 60])->assertSessionHasNoErrors();
        $this->post(route('service.field.schedule', ['job' => $job->id]), ['technician_id' => $tech->id, 'address' => 'Road 1',
            'scheduled_at' => $day.' 12:00', 'duration_minutes' => 60, 'emergency' => 1])->assertSessionHasNoErrors();
        $visits = FieldVisit::query()->where('job_card_id', $job->id)->orderBy('id')->get();
        $this->assertSame(['after_hours', 'emergency'], $visits->pluck('surcharge_reason')->all());

        app(SettingsService::class)->set('service.after_hours_fee', 999);
        $this->assertSame(0, bccomp(app(JobBilling::class)->total($job->fresh()), bcadd($before, '1100', 4), 4), '⛔ বাড়তি চার্জ বিলের মোটে নেই, বা পরে বদলানো দর বসল।');

        $visits[1]->forceFill(['state' => FieldVisit::CANCELLED])->save();
        $this->assertSame(0, bccomp(app(JobBilling::class)->total($job->fresh()), bcadd($before, '300', 4), 4), '⛔ বাতিল ভিজিটের চার্জ বিলে।');
    }

    /** ⭐ ফাঁক ১২৫ — গ্রাহকের কারণে ব্যর্থ ভিজিটে ফি; আগে জানিয়ে বাতিলে নয়, দেরিতে বাতিলে হ্যাঁ; টিক না দিলে কিছুই নয় */
    public function test_a_missed_or_late_cancelled_visit_is_charged_only_when_it_is_the_customers_doing(): void
    {
        $s = app(SettingsService::class);
        $s->set('service.after_hours_fee', 0);
        $s->set('service.emergency_fee', 0);
        $s->set('service.no_show_fee', 250);
        $s->set('service.late_cancel_fee', 150);
        $s->set('service.late_cancel_hours', 24);
        $job = JobCard::query()->create([
            'branch_id' => CompanyContext::branchId(), 'document_no' => 'JOB-NS-'.uniqid(), 'received_at' => now(),
            'intake_kind' => JobCard::OWN_PAID, 'status' => JobCard::IN_REPAIR, 'customer_name' => 'Test', 'customer_phone' => '01711000202',
            'device_type' => 'laptop', 'brand' => 'Test', 'model' => 'T1', 'problem' => 'dead', 'diagnosis_fee' => '0', 'stage_since' => now(),
        ])->fresh();
        $tech = Technician::query()->create(['branch_id' => CompanyContext::branchId(), 'is_active' => true,
            'user_id' => User::factory()->create(['is_active' => true, 'current_company_id' => CompanyContext::id(), 'current_branch_id' => CompanyContext::branchId()])->id]);
        $visit = fn (string $at) => app(FieldService::class)->schedule($job->fresh(), ['technician_id' => $tech->id, 'address' => 'Road 1', 'scheduled_at' => $at, 'duration_minutes' => 60]);
        $before = app(JobBilling::class)->total($job->fresh());

        $missed = $visit(now()->addDays(1)->setTime(12, 0)->toDateTimeString());
        app(FieldService::class)->fail($missed, 'not home', false, true);
        $early = $visit(now()->addDays(5)->setTime(12, 0)->toDateTimeString());
        app(FieldService::class)->fail($early, 'customer called', true, true);
        $late = $visit(now()->addHours(5)->toDateTimeString());
        app(FieldService::class)->fail($late, 'customer called', true, true);
        $ours = $visit(now()->addDays(2)->setTime(12, 0)->toDateTimeString());
        app(FieldService::class)->fail($ours, 'van broke', false, false);

        $this->assertSame('no_show', $missed->fresh()->penalty_reason);
        $this->assertNull($early->fresh()->penalty_reason, '⛔ আগে জানিয়ে বাতিলেও ফি।');
        $this->assertSame('late_cancel', $late->fresh()->penalty_reason);
        $this->assertNull($ours->fresh()->penalty_reason, '⛔ আমাদের কারণেও গ্রাহকের ফি।');
        $this->assertSame(0, bccomp(app(JobBilling::class)->total($job->fresh()), bcadd($before, '400', 4), 4));
    }
}
