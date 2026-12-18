<?php

declare(strict_types=1);

namespace Tests\Feature\Modules\Service;

use App\Core\Services\SettingsService;
use App\Core\Support\CompanyContext;
use App\Models\Company;
use App\Models\SmsGatewayPhone;
use App\Models\SmsOutbox;
use App\Models\User;
use App\Modules\Service\Models\JobCard;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * ⭐ ১৯ ডিসেম্বর ২০২৬ — সার্ভিসের ফাঁক ২৬: দেওয়ার তারিখ বদল ([[JobWorkflow::promise()]])।
 *
 * ⓘ যা ধরে: কারণ ছাড়া নয়; বদলালে নতুন তারিখ রাখা আর গ্রাহককে SMS; শেষ হওয়া কাজে নয়।
 */
final class AMovedDateIsToldWithAReasonTest extends TestCase
{
    use RefreshDatabase;

    private int $before = 0;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DemoSeeder::class);
        $company = Company::query()->where('code', 'TDEPOT')->firstOrFail();
        CompanyContext::set($company->id, $company->defaultBranch()?->id);
        $this->actingAs(User::query()->where('email', 'owner@abos.test')->firstOrFail());
        $settings = app(SettingsService::class);
        $settings->set('service.enabled', true);
        $settings->set('service.sms.on_progress', true);
        $settings->set('service.sms.feedback', false);
        SmsGatewayPhone::query()->create(['company_id' => $company->id, 'name' => 'Office phone', 'token_hash' => hash('sha256', 'svc-promise'),
            'daily_limit' => 500, 'is_active' => true]);
        $this->before = (int) SmsOutbox::query()->max('id');
    }

    public function test_the_date_moves_only_with_a_reason_and_the_customer_hears(): void
    {
        $job = $this->job(JobCard::AWAITING_PARTS);
        $new = now()->addDays(5)->format('Y-m-d');

        $this->post(route('service.job.promise', ['job' => $job->id]), ['promised_on' => $new])->assertSessionHasErrors('promise_reason');
        $this->assertSame(now()->addDay()->toDateString(), $job->fresh()->promised_on->toDateString());

        $this->post(route('service.job.promise', ['job' => $job->id]), ['promised_on' => $new, 'promise_reason' => 'Part comes from Dhaka'])
            ->assertSessionHasNoErrors();
        $this->assertSame($new, $job->fresh()->promised_on->toDateString());
        $body = (string) SmsOutbox::query()->where('id', '>', $this->before)->latest('id')->value('body');
        $this->assertStringContainsString(now()->addDays(5)->format('d/m/Y'), $body, '⛔ নতুন তারিখ গ্রাহক পাননি।');

        $this->get(route('service.job.show', ['job' => $job->id]))->assertOk()->assertSee('data-promise-move', false);
    }

    public function test_a_finished_job_keeps_its_date(): void
    {
        $job = $this->job(JobCard::READY);
        $this->post(route('service.job.promise', ['job' => $job->id]), ['promised_on' => now()->addDays(3)->format('Y-m-d'), 'promise_reason' => 'late'])
            ->assertSessionHasErrors('promised_on');
        $this->assertSame(now()->addDay()->toDateString(), $job->fresh()->promised_on->toDateString());
    }

    private function job(string $status): JobCard
    {
        return JobCard::query()->create([
            'branch_id' => CompanyContext::branchId(), 'document_no' => 'JOB-D-'.uniqid(), 'received_at' => now()->subDay(),
            'intake_kind' => JobCard::OWN_PAID, 'status' => $status, 'customer_name' => 'Test', 'customer_phone' => '01711222666',
            'device_type' => 'phone', 'brand' => 'Test', 'model' => 'T1', 'problem' => 'screen', 'diagnosis_fee' => '0', 'stage_since' => now(),
            'promised_on' => now()->addDay()->toDateString(),
        ])->fresh();
    }
}
