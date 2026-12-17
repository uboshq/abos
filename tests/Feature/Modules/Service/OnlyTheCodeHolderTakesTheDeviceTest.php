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
use App\Modules\Service\Services\JobWorkflow;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * ⭐ ১৯ ডিসেম্বর ২০২৬ — সার্ভিসের ফাঁক ১৯: নেওয়ার কোড ([[JobWorkflow::readyText()]], [[JobBilling::deliver()]])।
 *
 * ⓘ যা ধরে: সেটিং বন্ধ থাকলে আগের মতোই; চালু হলে "প্রস্তুত" SMS-এ ৬ অঙ্কের কোড, কেবল hash রাখা; ভুল কোডে হাতে নয়;
 *   ঠিক কোডে হাতে; কোড ছাড়া কেবল চাবিওয়ালা আর টীকায় কারণ লিখে।
 */
final class OnlyTheCodeHolderTakesTheDeviceTest extends TestCase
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
        $settings->set('service.pickup_code', true);
        SmsGatewayPhone::query()->create(['company_id' => $company->id, 'name' => 'Office phone', 'token_hash' => hash('sha256', 'svc-pickup'),
            'daily_limit' => 500, 'is_active' => true]);
        $this->before = (int) SmsOutbox::query()->max('id');
    }

    public function test_the_code_goes_by_sms_and_must_match_at_handover(): void
    {
        $job = $this->readyJob();
        $body = (string) SmsOutbox::query()->where('id', '>', $this->before)->latest('id')->value('body');
        $this->assertSame(1, preg_match('/\b(\d{6})\b/', $body, $m), '⛔ "প্রস্তুত" SMS-এ নেওয়ার কোড নেই।');
        $this->assertNotNull($job->fresh()->pickup_code_hash);
        $this->assertStringNotContainsString($m[1], (string) $job->fresh()->pickup_code_hash, '⛔ কোড খোলা অবস্থায় রাখা।');

        $wrong = $m[1] === '111111' ? '222222' : '111111';
        $this->post(route('service.job.deliver', ['job' => $job->id]), ['pickup_code' => $wrong])->assertSessionHasErrors('pickup_code');
        $this->assertSame(JobCard::READY, $job->fresh()->status);

        $this->post(route('service.job.deliver', ['job' => $job->id]), ['pickup_code' => $m[1]])->assertSessionHasNoErrors();
        $this->assertSame(JobCard::DELIVERED, $job->fresh()->status);
        $this->assertSame('code', $job->fresh()->pickup_checked_by);
    }

    public function test_without_the_code_only_with_a_reason(): void
    {
        $job = $this->readyJob();

        $this->post(route('service.job.deliver', ['job' => $job->id]), ['pickup_override' => '1'])->assertSessionHasErrors('pickup_code');
        $this->post(route('service.job.deliver', ['job' => $job->id]), ['pickup_override' => '1', 'note' => 'NID checked, phone lost'])->assertSessionHasNoErrors();
        $this->assertSame('override', $job->fresh()->pickup_checked_by);
    }

    /** ⛔ abos-64 (১৯ ডিসেম্বর) — hash অ্যাপের চাবি ছাড়া বানানো যায় না; ৫ বার ভুলের পরে ঠিক কোডও চলে না */
    public function test_the_hash_needs_the_app_key_and_five_misses_lock_the_code(): void
    {
        $job = $this->readyJob();
        $body = (string) SmsOutbox::query()->where('id', '>', $this->before)->latest('id')->value('body');
        preg_match('/\b(\d{6})\b/', $body, $m);
        $this->assertNotSame(hash('sha256', 'svc-pickup:'.$job->id.':'.$m[1]), $job->fresh()->pickup_code_hash, '⛔ চাবি ছাড়া hash।');

        $wrong = $m[1] === '111111' ? '222222' : '111111';
        for ($i = 0; $i < JobCard::PICKUP_TRIES; $i++) {
            $this->post(route('service.job.deliver', ['job' => $job->id]), ['pickup_code' => $wrong])->assertSessionHasErrors('pickup_code');
        }
        $this->post(route('service.job.deliver', ['job' => $job->id]), ['pickup_code' => $m[1]])->assertSessionHasErrors('pickup_code');
        $this->assertSame(JobCard::READY, $job->fresh()->status, '⛔ ৫ বার ভুলের পরেও কোডে হাতে দেওয়া হলো।');

        $this->post(route('service.job.deliver', ['job' => $job->id]), ['pickup_override' => '1', 'note' => 'NID checked'])->assertSessionHasNoErrors();
        $this->assertSame('override', $job->fresh()->pickup_checked_by);
    }

    private function readyJob(): JobCard
    {
        $job = JobCard::query()->create([
            'branch_id' => CompanyContext::branchId(), 'document_no' => 'JOB-P-'.uniqid(), 'received_at' => now()->subDay(),
            'intake_kind' => JobCard::OWN_PAID, 'status' => JobCard::IN_REPAIR, 'customer_name' => 'Test', 'customer_phone' => '01711222555',
            'device_type' => 'phone', 'brand' => 'Test', 'model' => 'T1', 'problem' => 'screen', 'diagnosis_fee' => '0', 'stage_since' => now(),
        ])->fresh();
        app(JobWorkflow::class)->move($job, JobCard::READY, null, JobCard::UNREPAIRABLE);

        return $job->fresh();
    }
}
