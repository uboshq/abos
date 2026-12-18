<?php

declare(strict_types=1);

namespace Tests\Feature\Modules\Service;

use App\Core\Services\SettingsService;
use App\Core\Support\CompanyContext;
use App\Models\Company;
use App\Models\User;
use App\Modules\Service\Models\JobCard;
use App\Modules\Service\Services\JobBilling;
use App\Modules\Service\Services\JobWorkflow;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * ⭐ ১৯ ডিসেম্বর ২০২৬ — সার্ভিসের ফাঁক ২৫: কাজ শেষ হলে যন্ত্রের পাসকোড মোছা ([[JobCard::forgetPasscode()]])।
 *
 * ⓘ যা ধরে: চলতি কাজে পাসকোড থাকে; হাতে দিলে মোছে; বাতিল করলে মোছে।
 */
final class ThePasscodeIsForgottenWhenTheJobEndsTest extends TestCase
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
    }

    public function test_handover_forgets_it(): void
    {
        $job = $this->job(JobCard::IN_REPAIR);
        app(JobWorkflow::class)->move($job, JobCard::READY, null, JobCard::UNREPAIRABLE);
        $this->assertTrue($job->fresh()->hasPasscode(), 'চলতি কাজে পাসকোড থাকার কথা।');

        app(JobBilling::class)->deliver($job->fresh(), 'Test', null);
        $this->assertFalse($job->fresh()->hasPasscode(), '⛔ হাতে দেওয়ার পরেও পাসকোড রয়ে গেছে।');
    }

    public function test_cancelling_forgets_it(): void
    {
        $job = $this->job(JobCard::RECEIVED);
        app(JobWorkflow::class)->move($job, JobCard::CANCELLED, 'customer took it back');
        $this->assertFalse($job->fresh()->hasPasscode(), '⛔ বাতিলের পরেও পাসকোড রয়ে গেছে।');
    }

    private function job(string $status): JobCard
    {
        return JobCard::query()->create([
            'branch_id' => CompanyContext::branchId(), 'document_no' => 'JOB-K-'.uniqid(), 'received_at' => now()->subDay(),
            'intake_kind' => JobCard::OWN_PAID, 'status' => $status, 'customer_name' => 'Test', 'customer_phone' => '01700000000',
            'device_type' => 'phone', 'brand' => 'Test', 'model' => 'T1', 'problem' => 'screen', 'diagnosis_fee' => '0', 'stage_since' => now(),
            'passcode' => '1234', 'passcode_kind' => 'pin',
        ])->fresh();
    }
}
