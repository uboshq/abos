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
 * ⭐ ১৯ ডিসেম্বর ২০২৬ — সার্ভিসের ফাঁক ৪৮: জমার পরে জরুরি করা ([[JobActionController::express()]])।
 *
 * ⓘ যা ধরে: কারণ ছাড়া নয়; জরুরি হয়, আবার সাধারণে ফেরে; তালিকায় "জরুরি আগে" সাজানো; শেষ হওয়া কাজে নয়।
 */
final class TheUrgencyCanChangeAfterIntakeTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DemoSeeder::class);
        $company = Company::query()->where('code', 'TDEPOT')->firstOrFail();
        CompanyContext::set($company->id, $company->defaultBranch()?->id);
        $this->actingAs(User::query()->where('email', 'owner@abos.test')->firstOrFail());
        app(SettingsService::class)->set('service.enabled', true);
    }

    public function test_express_on_and_off_with_a_reason(): void
    {
        $plain = $this->job(JobCard::IN_REPAIR);
        $job = $this->job(JobCard::DIAGNOSING);
        $this->get(route('service.job.show', ['job' => $job->id]))->assertOk()->assertSee('data-job-express', false);

        $this->post(route('service.job.express', ['job' => $job->id]), ['express' => '1'])->assertSessionHasErrors('express_reason');
        $this->post(route('service.job.express', ['job' => $job->id]), ['express' => '1', 'express_reason' => 'Customer flies tomorrow'])
            ->assertSessionHasNoErrors();
        $this->assertTrue($job->fresh()->express);

        $this->get(route('service.job.index', ['sort' => 'express']))->assertOk()->assertSeeInOrder([$job->document_no, $plain->document_no]);

        $this->post(route('service.job.express', ['job' => $job->id]), ['express' => '0', 'express_reason' => 'Ticked by mistake'])
            ->assertSessionHasNoErrors();
        $this->assertFalse($job->fresh()->express);
    }

    public function test_not_on_a_finished_job(): void
    {
        $job = $this->job(JobCard::DELIVERED);
        $this->post(route('service.job.express', ['job' => $job->id]), ['express' => '1', 'express_reason' => 'too late'])->assertForbidden();
        $this->assertFalse($job->fresh()->express);
    }

    private function job(string $status): JobCard
    {
        return JobCard::query()->create([
            'branch_id' => CompanyContext::branchId(), 'document_no' => 'JOB-E-'.uniqid(), 'received_at' => now()->subDay(),
            'intake_kind' => JobCard::OWN_PAID, 'status' => $status, 'customer_name' => 'Test', 'customer_phone' => '01711555666',
            'device_type' => 'phone', 'brand' => 'Test', 'model' => 'T1', 'problem' => 'screen', 'diagnosis_fee' => '0', 'stage_since' => now(),
        ])->fresh();
    }
}
