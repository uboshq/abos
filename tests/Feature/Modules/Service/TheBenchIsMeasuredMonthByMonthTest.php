<?php

declare(strict_types=1);

namespace Tests\Feature\Modules\Service;

use App\Core\Services\SettingsService;
use App\Core\Support\CompanyContext;
use App\Models\Company;
use App\Models\User;
use App\Modules\Service\Models\JobCard;
use App\Modules\Service\Models\Technician;
use App\Modules\Service\Services\ServiceReports;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * ⭐ সার্ভিসের ফাঁক ১৬৬ — টেকনিশিয়ানের মাসে মাসে KPI ([[ServiceReports::technicianMonths()]], [[TechTrendController]])।
 *
 * ⓘ যা ধরে: প্রতি মাসের কাজ নিজের মাসের ঘরে; যে মাসে কিছু নেই সেখানে ফাঁকা; মাসের সংখ্যা ২–১২-এর ভেতরে; পাতা খোলে,
 *   অচেনা মাপ ফেরে।
 */
final class TheBenchIsMeasuredMonthByMonthTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DemoSeeder::class);
        $company = Company::query()->where('code', 'TDEPOT')->firstOrFail();
        CompanyContext::set($company->id, $company->defaultBranch()?->id);
        $this->actingAs(User::query()->where('email', 'owner@abos.test')->firstOrFail());
        $settings = app(SettingsService::class);
        $settings->set('service.enabled', true);
        $settings->set('service.sms.on_progress', false);
    }

    private function done(Technician $tech, string $when): void
    {
        $job = JobCard::query()->create([
            'branch_id' => CompanyContext::branchId(), 'document_no' => 'JOB-TT-'.uniqid(), 'received_at' => $when,
            'intake_kind' => JobCard::OWN_PAID, 'status' => JobCard::READY, 'customer_name' => 'Test', 'customer_phone' => '01700000166',
            'device_type' => 'phone', 'brand' => 'Test', 'model' => 'T1', 'problem' => 'x', 'diagnosis_fee' => '0', 'stage_since' => $when,
            'technician_id' => $tech->id,
        ]);
        DB::table('svc_job_cards')->where('id', $job->id)->update(['updated_at' => $when]);
    }

    /** ⭐ ফাঁক ১৬৮ — মাসে মাসে কী আসছে: ধরন বা ব্র্যান্ড ধরে, ব্র্যান্ডের বড়-ছোট হাতের অক্ষর এক */
    public function test_the_intake_mix_is_counted_by_month_and_brand(): void
    {
        $this->travelTo(now()->startOfMonth()->addDays(14));
        $thisMonth = now()->format('Y-m');
        $lastMonth = now()->subMonthNoOverflow()->format('Y-m');
        foreach ([['apple', 'phone', 0], ['Apple', 'phone', 0], ['APPLE', 'laptop', 1], ['Samsung', 'phone', 1]] as [$brand, $type, $back]) {
            JobCard::query()->create([
                'branch_id' => CompanyContext::branchId(), 'document_no' => 'JOB-MX-'.uniqid(), 'received_at' => now()->subMonthsNoOverflow($back),
                'intake_kind' => JobCard::OWN_PAID, 'status' => JobCard::RECEIVED, 'customer_name' => 'Test', 'customer_phone' => '01700000168',
                'device_type' => $type, 'brand' => $brand, 'model' => 'M1', 'problem' => 'x', 'diagnosis_fee' => '0', 'stage_since' => now(),
            ]);
        }

        $brands = collect(app(ServiceReports::class)->intakeMonths(2, 'brand')['rows'])->keyBy('key');
        $this->assertSame(3, $brands['Apple']['total'], '⛔ apple/Apple/APPLE আলাদা গোনা হয়েছে।');
        $this->assertSame(2, $brands['Apple']['months'][$thisMonth]);
        $this->assertSame(1, $brands['Apple']['months'][$lastMonth]);
        $this->assertSame(1, $brands['Samsung']['months'][$lastMonth]);

        $types = collect(app(ServiceReports::class)->intakeMonths(2, 'nonsense')['rows'])->keyBy('key');
        $this->assertGreaterThanOrEqual(3, $types['phone']['total']);
        $this->assertGreaterThanOrEqual(1, $types['laptop']['months'][$lastMonth]);

        $this->get(route('service.report.tech_trend', ['by' => 'brand', 'months' => 3]))->assertOk()
            ->assertSee('data-intake-mix="brand"', false)->assertSee('data-mix-row="Apple"', false);
        $this->get(route('service.report.tech_trend', ['by' => 'colour']))->assertSessionHasErrors('by');
    }

    public function test_each_month_holds_its_own_work(): void
    {
        $tech = Technician::query()->create(['branch_id' => CompanyContext::branchId(), 'user_id' => auth()->id(), 'skills' => ['phone'], 'is_active' => true]);
        $this->travelTo(now()->startOfMonth()->addDays(14));
        $thisMonth = now()->format('Y-m');
        $lastMonth = now()->subMonthNoOverflow()->format('Y-m');
        $twoBack = now()->subMonthsNoOverflow(2)->format('Y-m');
        $this->done($tech, now()->toDateTimeString());
        $this->done($tech, now()->subDay()->toDateTimeString());
        $this->done($tech, now()->subMonthNoOverflow()->toDateTimeString());

        $trend = app(ServiceReports::class)->technicianMonths(3);
        $this->assertSame([$twoBack, $lastMonth, $thisMonth], $trend['months']);
        $row = $trend['rows']->firstWhere('technician', $tech->name());
        $this->assertNotNull($row);
        $this->assertSame(2, $row['months'][$thisMonth]['done']);
        $this->assertSame(1, $row['months'][$lastMonth]['done']);
        $this->assertArrayNotHasKey($twoBack, $row['months'], '⛔ যে মাসে কাজ নেই সেখানে সংখ্যা ঢুকেছে।');

        $this->assertCount(12, app(ServiceReports::class)->technicianMonths(40)['months']);
        $this->assertCount(2, app(ServiceReports::class)->technicianMonths(1)['months']);

        $this->get(route('service.report.tech_trend', ['months' => 3, 'metric' => 'done']))->assertOk()
            ->assertSee('data-tech-trend="done"', false)->assertSee('data-month="'.$thisMonth.'"', false);
        $this->get(route('service.report.tech_trend', ['metric' => 'salary']))->assertSessionHasErrors('metric');
    }
}
