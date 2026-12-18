<?php

declare(strict_types=1);

namespace Tests\Feature\Modules\Service;

use App\Core\Services\SettingsService;
use App\Core\Support\CompanyContext;
use App\Models\Company;
use App\Models\Notification;
use App\Models\User;
use App\Modules\Service\Models\Equipment;
use App\Modules\Service\Models\FieldVisit;
use App\Modules\Service\Models\JobCard;
use App\Modules\Service\Models\Technician;
use App\Modules\Service\Services\OpsReports;
use App\Modules\Service\Services\ServiceKpis;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Tests\TestCase;

/**
 * ⭐ সার্ভিসের দশম তালিকা (ফাঁক ২৪৬–২৬০): কাজের বয়স ও তার খবর, দিনের কাগজ, মডেল ধরে যন্ত্রাংশ, ভিজিটের সময়, যন্ত্রের ওয়ারেন্টি/চুক্তি/
 *   CSV/স্টিকার/পাতা, দক্ষতার ছক, "পথে" SMS, "না"-র কারণ।
 */
final class TheGapList10Test extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    private Technician $tech;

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
        $this->tech = Technician::query()->create(['branch_id' => CompanyContext::branchId(), 'user_id' => $this->owner->id, 'is_active' => true,
            'skills' => ['phone', 'laptop'], 'skill_valid_until' => ['laptop' => now()->subDay()->toDateString()]]);
    }

    private function job(array $with = []): JobCard
    {
        return JobCard::query()->create($with + [
            'branch_id' => CompanyContext::branchId(), 'document_no' => 'JOB-L10-'.uniqid(), 'received_at' => now(),
            'intake_kind' => JobCard::OWN_PAID, 'status' => JobCard::DIAGNOSING, 'customer_name' => 'L10 '.uniqid(), 'customer_phone' => '01700000246',
            'device_type' => 'phone', 'brand' => 'Test', 'model' => 'X1', 'problem' => 'x', 'diagnosis_fee' => '0', 'stage_since' => now(),
        ]);
    }

    /** ⭐ ২৪৬ + ২৫৭ — বয়সের ঘরে গোনা, পাতা খোলে; চালু থাকলে পুরনো কাজের খবর একবার */
    public function test_open_jobs_fall_into_age_buckets_and_old_ones_are_told(): void
    {
        $this->job(['received_at' => now()->subDays(20)]);
        $this->job();
        $this->job(['status' => JobCard::DELIVERED, 'received_at' => now()->subDays(40)]);
        $a = app(OpsReports::class)->aging();
        $this->assertSame(2, $a['total']);
        $this->assertSame(1, $a['cols']['15_30']);
        $this->assertSame(1, $a['cols']['0_2']);
        $this->get(route('service.report.aging'))->assertOk()->assertSee('data-aging-total', false);

        app(SettingsService::class)->set('service.aging.notice', true);
        \Illuminate\Support\Facades\Auth::forgetUser();
        $this->artisan('service:aging-notice')->assertSuccessful();
        $this->artisan('service:aging-notice')->assertSuccessful();
        $this->assertSame(1, Notification::query()->where('user_id', $this->owner->id)->where('type', 'service.aging_notice')->count());
    }

    /** ⭐ ২৪৭ + ২৪৯ — দিনের কাগজে আজকের ভিজিট; আসল বনাম ধরা সময় */
    public function test_the_day_sheet_lists_todays_visits_and_the_kpi_compares_time(): void
    {
        $v = FieldVisit::query()->create(['branch_id' => CompanyContext::branchId(), 'job_card_id' => $this->job()->id, 'technician_id' => $this->tech->id,
            'address' => 'Road 247', 'scheduled_at' => now()->startOfDay()->addHours(10), 'duration_minutes' => 30, 'state' => FieldVisit::DONE]);
        $v->forceFill(['arrived_at' => now()->subMinutes(90), 'finished_at' => now()->subMinutes(30)])->save();
        $this->get(route('service.field.day_sheet'))->assertOk()->assertSee('Road 247')->assertSee('data-day-sheet-visit', false);

        $d = app(ServiceKpis::class)->visitDuration(now()->subDay(), now()->addMinute());
        $this->assertSame(1, $d['visits']);
        $this->assertSame(60, $d['actual_avg']);
        $this->assertSame(1, $d['overran']);
    }

    /** ⭐ ২৪৮ — দেওয়া কাজের যন্ত্রাংশ মডেল ধরে, টাকা bcmath লেখা */
    public function test_parts_usage_groups_delivered_part_lines_by_model(): void
    {
        foreach ([1, 2] as $i) {
            $job = $this->job(['status' => JobCard::DELIVERED, 'delivered_at' => now()->subHour(), 'model' => 'A54']);
            \App\Modules\Service\Models\QuoteLine::query()->create(['job_card_id' => $job->id, 'kind' => 'part', 'description' => 'Screen',
                'qty' => '1', 'unit_price' => '1500.50', 'amount' => '1500.50', 'line_no' => 1]);
        }
        $u = app(OpsReports::class)->partsByModel(now()->subDay(), now()->addMinute());
        $this->assertCount(1, $u['rows']);
        $this->assertSame(2, $u['rows'][0]['jobs']);
        $this->assertSame(0, bccomp($u['amount'], '3001.00', 2));
        $this->get(route('service.report.parts_by_model'))->assertOk()->assertSee('data-parts-amount', false);
    }

    /** ⭐ ২৫০–২৫৪ + ২৫৯ — ওয়ারেন্টি, CSV রপ্তানি/আমদানি, স্টিকারের নম্বর দিয়ে খোঁজা, যন্ত্রের পাতা */
    public function test_equipment_warranty_csv_tag_and_page(): void
    {
        $e = Equipment::query()->create(['customer_name' => 'Acme', 'name' => 'Generator', 'serial_no' => 'GEN-1', 'warranty_until' => now()->addMonth()->toDateString(), 'is_active' => true]);
        $this->assertTrue($e->underWarranty());
        $this->assertFalse($e->underContract());
        $this->get(route('service.equipment.index'))->assertOk()->assertSee('data-equipment-warranty', false);
        $this->get(route('service.equipment.index', ['q' => 'EQ-'.$e->id]))->assertOk()->assertSee('GEN-1');

        $csv = $this->get(route('service.equipment.export'))->assertOk()->streamedContent();
        $this->assertStringStartsWith("\xEF\xBB\xBF", $csv);
        $this->assertStringContainsString('GEN-1', $csv);

        $file = UploadedFile::fake()->createWithContent('eq.csv', "customer,mobile,equipment\nBeta Ltd,01711000253,AC,Gree,X,AC-9,,2026-01-01,6,\nAcme,,Generator,,,GEN-1,,,,\n");
        $this->post(route('service.equipment.import.store'), ['file' => $file])->assertRedirect()->assertSessionHasNoErrors();
        $this->assertTrue(Equipment::query()->where('serial_no', 'AC-9')->whereNotNull('next_service_on')->exists());
        $this->assertSame(1, Equipment::query()->where('serial_no', 'GEN-1')->count());
        $bad = UploadedFile::fake()->createWithContent('bad.csv', "h\n,01711000253,AC\n");
        $this->post(route('service.equipment.import.store'), ['file' => $bad])->assertSessionHasErrors('file');

        $job = $this->job(['equipment_id' => $e->id]);
        $this->get(route('service.equipment.show', ['equipment' => $e->id]))->assertOk()->assertSee($job->document_no)->assertSee('data-equipment-history', false);
    }

    /** ⭐ ২৫৬ — শেষ হওয়া সনদ "শেষ", আছে "আছে", কাজ পাওয়ার মতো গোনা */
    public function test_the_skills_matrix_marks_expired_certificates(): void
    {
        $this->get(route('service.report.skills'))->assertOk()
            ->assertSee('data-skill-cell="phone:ok"', false)
            ->assertSee('data-skill-cell="laptop:expired"', false)
            ->assertSee('data-skill-cell="tablet:none"', false);
    }

    /** ⭐ ২৬০ — "না" বললে কারণ থাকে, KPI-তে গোনা */
    public function test_a_declined_quote_keeps_its_reason(): void
    {
        $job = $this->job(['decline_code' => 'price']);
        $this->job(['decline_code' => 'price']);
        $this->job(['decline_code' => 'buy_new']);
        $r = app(ServiceKpis::class)->declineReasons(now()->subDay(), now()->addMinute());
        $this->assertSame(['price' => 2, 'buy_new' => 1], $r);
        $this->assertContains('price', JobCard::DECLINE_CODES);
        $this->assertSame('price', $job->fresh()->decline_code);
        $this->get(route('service.report.kpi'))->assertOk()->assertSee('data-kpi-declines', false)->assertSee('data-kpi-duration', false);
    }
}
