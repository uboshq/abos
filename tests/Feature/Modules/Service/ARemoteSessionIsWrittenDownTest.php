<?php

declare(strict_types=1);

namespace Tests\Feature\Modules\Service;

use App\Core\Services\SettingsService;
use App\Core\Support\CompanyContext;
use App\Models\Company;
use App\Models\User;
use App\Modules\Service\Models\JobCard;
use App\Modules\Service\Models\RemoteSession;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * ⭐ সার্ভিসের ফাঁক ১৫০ — দূর থেকে সাপোর্টের সেশন ([[JobActionController::remote()]])।
 *
 * ⓘ যা ধরে: ভবিষ্যতের শুরু আর অচেনা উপায় ফেরে; ঠিকটা লেখা হয়, পাতায় মোট মিনিট; প্রস্তুত কাজে আর লেখা যায় না।
 */
final class ARemoteSessionIsWrittenDownTest extends TestCase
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

    public function test_sessions_are_logged_while_the_job_is_worked_on(): void
    {
        $job = JobCard::query()->create([
            'branch_id' => CompanyContext::branchId(), 'document_no' => 'JOB-RMT-'.uniqid(), 'received_at' => now(),
            'intake_kind' => JobCard::OWN_PAID, 'status' => JobCard::IN_REPAIR, 'customer_name' => 'Test', 'customer_phone' => '01700000150',
            'device_type' => 'laptop', 'brand' => 'Test', 'model' => 'L1', 'problem' => 'Windows will not start', 'diagnosis_fee' => '0', 'stage_since' => now(),
        ]);
        $url = route('service.job.remote', ['job' => $job->id]);
        $ok = ['via' => 'anydesk', 'started_at' => now()->subHour()->format('Y-m-d H:i'), 'minutes' => 25, 'outcome' => 'partly', 'note' => 'Drivers reinstalled'];

        $this->post($url, [...$ok, 'started_at' => now()->addHour()->format('Y-m-d H:i')])->assertSessionHasErrors('started_at');
        $this->post($url, [...$ok, 'via' => 'telepathy'])->assertSessionHasErrors('via');
        $this->post($url, $ok)->assertSessionHasNoErrors();
        $this->post($url, [...$ok, 'minutes' => 15, 'outcome' => 'fixed'])->assertSessionHasNoErrors();
        $this->assertSame(40, (int) RemoteSession::query()->where('job_card_id', $job->id)->sum('minutes'));
        $this->get(route('service.job.show', ['job' => $job->id]))->assertOk()->assertSee('data-remote-total', false)->assertSee('Drivers reinstalled');

        $job->forceFill(['status' => JobCard::READY])->save();
        $this->post($url, $ok)->assertSessionHasErrors('via');
    }
}
