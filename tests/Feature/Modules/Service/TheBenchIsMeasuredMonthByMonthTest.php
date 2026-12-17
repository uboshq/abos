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
