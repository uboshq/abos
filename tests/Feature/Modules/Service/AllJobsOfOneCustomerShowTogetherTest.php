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
 * ⭐ ১৯ ডিসেম্বর ২০২৬ — সার্ভিসের ফাঁক ১৬৯: এক গ্রাহকের সব কাজ এক পাতায়।
 *
 * ⓘ যা ধরে: একই ফোনের কাজগুলোই আসে (অন্য ফোনের নয়), ফেরত কাজ গোনা হয়, কাজের পাতা থেকে লিংক; ফোন ছাড়া খোলে না।
 */
final class AllJobsOfOneCustomerShowTogetherTest extends TestCase
{
    use RefreshDatabase;

    private function job(string $no, string $phone, string $status, ?int $reworkOf = null): JobCard
    {
        return JobCard::query()->create(['branch_id' => CompanyContext::branchId(), 'document_no' => $no, 'received_at' => now()->subDays(5),
            'intake_kind' => JobCard::OWN_PAID, 'status' => $status, 'customer_name' => 'Karim', 'customer_phone' => $phone,
            'device_type' => 'phone', 'brand' => 'Test', 'model' => 'T1', 'problem' => 'no power', 'stage_since' => now(), 'rework_of_id' => $reworkOf]);
    }

    public function test_one_customers_jobs_come_together(): void
    {
        $this->seed(DemoSeeder::class);
        $company = Company::query()->where('code', 'TDEPOT')->firstOrFail();
        CompanyContext::set($company->id, $company->defaultBranch()?->id);
        app(SettingsService::class)->set('service.enabled', true);
        $this->actingAs(User::query()->where('email', 'owner@abos.test')->firstOrFail());

        $first = $this->job('JOB-CU-1', '01711000169', JobCard::DELIVERED);
        $this->job('JOB-CU-2', '01711000169', JobCard::RECEIVED, $first->id);
        $this->job('JOB-CU-3', '01811000999', JobCard::RECEIVED);

        $this->get(route('service.job.show', ['job' => $first->id]))->assertOk()
            ->assertSee(route('service.customer.jobs', ['phone' => '01711000169']), false);

        $page = $this->get(route('service.customer.jobs', ['phone' => '01711000169']))->assertOk()
            ->assertSee('data-customer-jobs', false)->assertSee('JOB-CU-1')->assertSee('JOB-CU-2')->assertDontSee('JOB-CU-3')->getContent();
        $this->assertSame(2, substr_count($page, 'data-customer-job '));

        $this->get(route('service.customer.jobs'))->assertSessionHasErrors('phone');
    }
}
