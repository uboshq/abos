<?php

declare(strict_types=1);

namespace Tests\Feature\Modules\Service;

use App\Core\Services\SettingsService;
use App\Core\Support\CompanyContext;
use App\Models\Company;
use App\Models\User;
use App\Modules\Service\Models\JobCard;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * ⭐ ১৯ ডিসেম্বর ২০২৬ — সার্ভিসের ফাঁক ১৫৩: কাজের লেবেল।
 *
 * ⭐ ফাঁক ১৬৫ — ত্রুটির কোড ধরে মেরামতের ধাপ কাজের পাতায়।
 *
 * ⓘ যা ধরে: দোকানের তালিকার লেবেল বসে, তালিকার বাইরেরটা ফেরত; কাজের তালিকায় লেবেল দিয়ে ছাঁকা যায়; সব তুলে দিলে খালি।
 */
final class AJobCarriesLabelsTest extends TestCase
{
    use RefreshDatabase;

    private function job(string $no): JobCard
    {
        return JobCard::query()->create(['branch_id' => CompanyContext::branchId(), 'document_no' => $no, 'received_at' => now()->subDay(),
            'intake_kind' => JobCard::OWN_PAID, 'status' => JobCard::RECEIVED, 'customer_name' => 'Rahim', 'customer_phone' => '01711000153',
            'device_type' => 'phone', 'brand' => 'Test', 'model' => 'T1', 'problem' => 'no power', 'stage_since' => now()]);
    }

    public function test_a_job_takes_labels_from_the_shop_list_and_the_list_filters_by_them(): void
    {
        $this->seed(DemoSeeder::class);
        $company = Company::query()->where('code', 'TDEPOT')->firstOrFail();
        CompanyContext::set($company->id, $company->defaultBranch()?->id);
        app(SettingsService::class)->set('service.enabled', true);
        app(SettingsService::class)->set('service.job_labels', "VIP\nCorporate");
        $this->actingAs(User::query()->where('email', 'owner@abos.test')->firstOrFail());

        $vip = $this->job('JOB-LBL-1');
        $plain = $this->job('JOB-LBL-2');

        $this->get(route('service.job.show', ['job' => $vip->id]))->assertOk()->assertSee('data-job-labels', false);

        $this->post(route('service.job.labels', ['job' => $vip->id]), ['labels' => ['Gold']])->assertSessionHasErrors('labels.0');
        $this->assertNull($vip->fresh()->labels);

        $this->post(route('service.job.labels', ['job' => $vip->id]), ['labels' => ['VIP', 'VIP']])->assertSessionHasNoErrors();
        $this->assertSame(['VIP'], $vip->fresh()->labels);

        $this->get(route('service.job.index', ['label' => 'VIP']))->assertOk()
            ->assertSee('JOB-LBL-1')->assertDontSee('JOB-LBL-2')->assertSee('data-job-label', false);

        $this->post(route('service.job.labels', ['job' => $vip->id]), [])->assertSessionHasNoErrors();
        $this->assertNull($vip->fresh()->labels);
        $this->assertNull($plain->fresh()->labels);
    }

    public function test_the_repair_steps_of_the_fault_code_show_on_the_job(): void
    {
        $this->seed(DemoSeeder::class);
        $company = Company::query()->where('code', 'TDEPOT')->firstOrFail();
        CompanyContext::set($company->id, $company->defaultBranch()?->id);
        app(SettingsService::class)->set('service.enabled', true);
        app(SettingsService::class)->set('service.fault_codes', "SCR Broken screen\nBAT Weak battery");
        app(SettingsService::class)->set('service.fault_sop', "scr: Remove the frame | Heat the glue | Fit and test touch\nXYZ: never shown");
        $this->actingAs(User::query()->where('email', 'owner@abos.test')->firstOrFail());

        $job = $this->job('JOB-SOP-1');
        $this->assertSame([], $job->sopSteps());

        $job->forceFill(['fault_code' => 'SCR'])->save();
        $this->assertSame(['Remove the frame', 'Heat the glue', 'Fit and test touch'], $job->fresh()->sopSteps());
        $this->get(route('service.job.show', ['job' => $job->id]))->assertOk()->assertSee('data-fault-sop', false)->assertSee('Heat the glue');

        $job->forceFill(['fault_code' => 'BAT'])->save();
        $this->get(route('service.job.show', ['job' => $job->id]))->assertOk()->assertDontSee('data-fault-sop', false);
    }
}
