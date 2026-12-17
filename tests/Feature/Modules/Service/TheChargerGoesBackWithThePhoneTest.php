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
use Tests\TestCase;

/**
 * ⭐ ১৯ ডিসেম্বর ২০২৬ — সার্ভিসের ফাঁক ৩১: হাতে দেওয়ার সময় জমার জিনিস ফেরতের টিক ([[JobBilling::deliver()]])।
 *
 * ⓘ যা ধরে: সব টিক থাকলে হাতে আর লেখা থাকে কী ফেরত গেল; কোনোটা বাদ পড়লে নোট ছাড়া হাতে নয়, নোট দিলে হয়;
 *   জমায় কিছু না থাকলে কিছু জিজ্ঞেস নেই; পাতায় টিকগুলো দেখায়।
 */
final class TheChargerGoesBackWithThePhoneTest extends TestCase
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
        $settings->set('service.sms.feedback', false);
        $settings->set('service.pickup_code', false);
    }

    public function test_everything_ticked_goes_and_is_written_down(): void
    {
        $job = $this->readyJob(['charger', 'cover']);
        $this->get(route('service.job.show', ['job' => $job->id]))->assertOk()->assertSee('name="accessories_returned[]"', false);

        $this->post(route('service.job.deliver', ['job' => $job->id]), ['accessories_returned' => ['charger', 'cover']])->assertSessionHasNoErrors();

        $this->assertSame(JobCard::DELIVERED, $job->fresh()->status);
        $this->assertSame(['charger', 'cover'], $job->fresh()->accessories_returned);
    }

    public function test_a_missing_thing_needs_a_reason(): void
    {
        $job = $this->readyJob(['charger', 'cover']);

        $this->post(route('service.job.deliver', ['job' => $job->id]), ['accessories_returned' => ['cover']])->assertSessionHasErrors('accessories_returned');
        $this->assertSame(JobCard::READY, $job->fresh()->status);

        $this->post(route('service.job.deliver', ['job' => $job->id]), ['accessories_returned' => ['cover'], 'note' => 'Customer keeps charger with us for next visit'])
            ->assertSessionHasNoErrors();
        $this->assertSame(['cover'], $job->fresh()->accessories_returned);
    }

    public function test_nothing_handed_in_asks_nothing(): void
    {
        $job = $this->readyJob([]);

        $this->post(route('service.job.deliver', ['job' => $job->id]), [])->assertSessionHasNoErrors();
        $this->assertSame(JobCard::DELIVERED, $job->fresh()->status);
    }

    /** @param  list<string>  $accessories */
    private function readyJob(array $accessories): JobCard
    {
        $job = JobCard::query()->create([
            'branch_id' => CompanyContext::branchId(), 'document_no' => 'JOB-A-'.uniqid(), 'received_at' => now()->subDay(),
            'intake_kind' => JobCard::OWN_PAID, 'status' => JobCard::IN_REPAIR, 'customer_name' => 'Test', 'customer_phone' => '01711222444',
            'device_type' => 'phone', 'brand' => 'Test', 'model' => 'T1', 'problem' => 'screen', 'diagnosis_fee' => '0', 'stage_since' => now(),
            'accessories' => $accessories,
        ])->fresh();
        app(JobWorkflow::class)->move($job, JobCard::READY, null, JobCard::UNREPAIRABLE);

        return $job->fresh();
    }
}
