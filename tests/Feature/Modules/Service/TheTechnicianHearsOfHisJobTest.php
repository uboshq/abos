<?php

declare(strict_types=1);

namespace Tests\Feature\Modules\Service;

use App\Core\Services\SettingsService;
use App\Core\Support\CompanyContext;
use App\Models\Company;
use App\Models\Notification;
use App\Models\User;
use App\Modules\Service\Models\JobCard;
use App\Modules\Service\Models\Technician;
use App\Modules\Service\Services\JobWorkflow;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * ⭐ ১৯ ডিসেম্বর ২০২৬ — সার্ভিসের ফাঁক ২৮: টেকনিশিয়ানকে ঘণ্টি ([[JobWorkflow::tellTechnician()]])।
 *
 * ⓘ যা ধরে: কাজ হাতে দিলে ঘণ্টি; একই জনকে আবার দিলে নতুন ঘণ্টি নয়; নিজেকে দিলে নয়; গ্রাহক "হ্যাঁ" বললে "শুরু করুন" ঘণ্টি।
 */
final class TheTechnicianHearsOfHisJobTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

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
        $settings->set('service.quote_signature', false);
    }

    public function test_the_assigned_technician_is_told_once(): void
    {
        $tech = $this->tech(User::factory()->create(['is_active' => true, 'current_company_id' => CompanyContext::id()]));
        $job = $this->job(JobCard::RECEIVED);

        app(JobWorkflow::class)->assign($job, $tech);
        app(JobWorkflow::class)->assign($job->fresh(), $tech);

        $this->assertSame(1, Notification::query()->where('type', 'service.technician')->where('user_id', $tech->user_id)->count());
    }

    public function test_assigning_yourself_rings_nothing(): void
    {
        $job = $this->job(JobCard::RECEIVED);
        app(JobWorkflow::class)->assign($job, $this->tech($this->owner));

        $this->assertSame(0, Notification::query()->where('type', 'service.technician')->count());
    }

    public function test_a_yes_from_the_customer_tells_the_technician_to_start(): void
    {
        $tech = $this->tech(User::factory()->create(['is_active' => true, 'current_company_id' => CompanyContext::id()]));
        $job = $this->job(JobCard::AWAITING_CONSENT, $tech->id);

        app(JobWorkflow::class)->consent($job, true, 'phone', 'said yes on the phone');

        $this->assertSame(1, Notification::query()->where('type', 'service.technician')->where('user_id', $tech->user_id)->count());
    }

    private function tech(User $user): Technician
    {
        return Technician::query()->create([
            'branch_id' => CompanyContext::branchId(), 'user_id' => $user->id, 'skills' => ['phone'], 'is_active' => true,
        ]);
    }

    private function job(string $status, ?int $technicianId = null): JobCard
    {
        return JobCard::query()->create([
            'branch_id' => CompanyContext::branchId(), 'document_no' => 'JOB-N-'.uniqid(), 'received_at' => now(),
            'intake_kind' => JobCard::OWN_PAID, 'status' => $status, 'customer_name' => 'Test', 'customer_phone' => '01711222888',
            'device_type' => 'phone', 'brand' => 'Test', 'model' => 'T1', 'problem' => 'screen', 'diagnosis_fee' => '0', 'stage_since' => now(),
            'technician_id' => $technicianId,
        ])->fresh();
    }
}
