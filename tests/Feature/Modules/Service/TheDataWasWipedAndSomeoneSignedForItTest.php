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
 * ⭐ সার্ভিসের ফাঁক ১১৬ — ডেটা মোছা: পদ্ধতি আর কী দেখে নিশ্চিত বাধ্যতামূলক, একবারই, হাতে দেওয়ার পরে নয়;
 *    সনদ ছাপা হয় কেবল মোছা লেখা থাকলে।
 */
final class TheDataWasWipedAndSomeoneSignedForItTest extends TestCase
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

    public function test_the_wipe_is_recorded_once_and_its_certificate_prints(): void
    {
        $job = $this->job(JobCard::DIAGNOSING);
        $this->get(route('service.job.wipe.print', ['job' => $job->id]))->assertNotFound();
        $this->get(route('service.job.show', ['job' => $job->id]))->assertOk()->assertSee('data-job-wipe', false);

        $this->post(route('service.job.wipe', ['job' => $job->id]), ['wipe_method' => 'shred'])->assertSessionHasErrors(['wipe_method', 'wipe_note']);
        $this->post(route('service.job.wipe', ['job' => $job->id]), ['wipe_method' => 'factory_reset', 'wipe_note' => 'Setup screen shown, no account'])
            ->assertSessionHasNoErrors();
        $job->refresh();
        $this->assertSame('factory_reset', $job->wipe_method);
        $this->assertNotNull($job->wipe_at);

        $this->post(route('service.job.wipe', ['job' => $job->id]), ['wipe_method' => 'overwrite', 'wipe_note' => 'again'])->assertSessionHasErrors('wipe_method');
        $this->assertSame('factory_reset', $job->fresh()->wipe_method);
        $this->get(route('service.job.wipe.print', ['job' => $job->id]))->assertOk()->assertHeader('Content-Type', 'application/pdf');

        $gone = $this->job(JobCard::DELIVERED);
        $this->post(route('service.job.wipe', ['job' => $gone->id]), ['wipe_method' => 'factory_reset', 'wipe_note' => 'late'])->assertForbidden(); // ⓘ হাতে দেওয়া কাজ বদলানো যায় না
    }

    private function job(string $status): JobCard
    {
        return JobCard::query()->create([
            'branch_id' => CompanyContext::branchId(), 'document_no' => 'JOB-W-'.uniqid(), 'received_at' => now(),
            'intake_kind' => JobCard::OWN_PAID, 'status' => $status, 'customer_name' => 'Test', 'customer_phone' => '01700000001',
            'device_type' => 'phone', 'brand' => 'Test', 'model' => 'T1', 'problem' => 'dead', 'diagnosis_fee' => '0', 'stage_since' => now(),
        ])->fresh();
    }
}
