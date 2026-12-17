<?php

declare(strict_types=1);

namespace Tests\Feature\Modules\Service;

use App\Core\Services\SettingsService;
use App\Core\Support\CompanyContext;
use App\Models\Company;
use App\Models\User;
use App\Modules\Service\Models\JobCard;
use App\Modules\Service\Services\JobWorkflow;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

/**
 * ⭐ সার্ভিসের ফাঁক ৬৬ — জমার সময় "এত টাকার মধ্যে হলে ফোন না করেই সারান" ([[JobWorkflow::quote()]])।
 *
 * ⓘ যা ধরে: জমার ফর্মে সীমা রাখা যায়; সীমার ভেতরের কোটেশন নিজে থেকে "হ্যাঁ" পেয়ে মেরামতে যায় (সই ছাড়াই, কারণ জমার সই আছে);
 *   সীমার বেশি হলে সাধারণ সম্মতির অপেক্ষা; সীমা না থাকলে আগের মতোই; কর্মী নিজে "সীমার মধ্যে" বেছে সম্মতি দিতে পারেন না।
 */
final class TheCustomerSaidFixItIfUnderTheLimitTest extends TestCase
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
        $settings->set('service.sms.on_intake', false);
        $settings->set('service.quote_signature', true); // ⓘ সই চালু থাকলেও সীমার "হ্যাঁ"-তে সই লাগে না
        $settings->set('service.parts.reserve', false);
    }

    public function test_the_limit_is_taken_at_drop_off(): void
    {
        $this->post(route('service.job.store'), ['customer_name' => 'Rahim', 'customer_phone' => '01711000996', 'device_type' => 'phone',
            'brand' => 'Samsung', 'model' => 'A15', 'problem' => 'No charging', 'terms_accepted' => '1', 'data_backup' => 'backed_up',
            'preapproved_limit' => '1500'])->assertSessionHasNoErrors();
        $job = JobCard::query()->latest('id')->firstOrFail();
        $this->assertSame('1500.0000', (string) $job->preapproved_limit);
        $this->get(route('service.job.show', ['job' => $job->id]))->assertOk()->assertSee('data-job-preapproved', false);
    }

    public function test_a_quote_inside_the_limit_goes_ahead(): void
    {
        $job = $this->quoted('1500', '800');
        $this->assertSame(JobCard::IN_REPAIR, $job->status);
        $this->assertSame('approved', $job->consent_state);
        $this->assertSame(JobCard::PREAPPROVED, $job->consent_via);
        $this->assertSame($job->quote_version, $job->consent_version);
    }

    public function test_a_quote_over_the_limit_waits_for_the_customer(): void
    {
        $job = $this->quoted('500', '800');
        $this->assertSame(JobCard::AWAITING_CONSENT, $job->status);
        $this->assertSame('pending', $job->consent_state);

        $plain = $this->quoted(null, '800');
        $this->assertSame(JobCard::AWAITING_CONSENT, $plain->status);
    }

    public function test_staff_cannot_pick_the_limit_themselves(): void
    {
        $job = $this->quoted('500', '800');
        $this->expectException(ValidationException::class);
        app(JobWorkflow::class)->consent($job, true, JobCard::PREAPPROVED, null);
    }

    private function quoted(?string $limit, string $price): JobCard
    {
        $job = JobCard::query()->create([
            'branch_id' => CompanyContext::branchId(), 'document_no' => 'JOB-P-'.uniqid(), 'received_at' => now(), 'preapproved_limit' => $limit,
            'intake_kind' => JobCard::OWN_PAID, 'status' => JobCard::DIAGNOSING, 'customer_name' => 'Test', 'customer_phone' => '01711222998',
            'device_type' => 'phone', 'brand' => 'Test', 'model' => 'T1', 'problem' => 'screen', 'diagnosis_fee' => '0', 'stage_since' => now(),
        ])->fresh();

        return app(JobWorkflow::class)->quote($job, 'Screen broken', '0', [
            ['kind' => 'labour', 'description' => 'Screen fit', 'qty' => '1', 'unit_price' => $price],
        ])->fresh();
    }
}
