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
 * ⭐ ১৯ ডিসেম্বর ২০২৬ — সার্ভিসের ফাঁক ৫৪: কাজ ধরে গ্রাহকের SMS-এর ভাষা ([[JobCard::smsLocale()]])।
 *
 * ⓘ যা ধরে: জমার SMS আর ধাপের SMS বাছা ভাষায়, কাউন্টারের পর্দার ভাষা যা-ই হোক; অচেনা ভাষা ফেরে।
 */
final class TheCustomerReadsTheirOwnLanguageTest extends TestCase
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
        $settings->set('service.sms.on_intake', true);
        SmsGatewayPhone::query()->create(['company_id' => $company->id, 'name' => 'Office phone', 'token_hash' => hash('sha256', 'svc-locale'),
            'daily_limit' => 500, 'is_active' => true]);
        $this->before = (int) SmsOutbox::query()->max('id');
    }

    public function test_the_chosen_language_wins_over_the_screen(): void
    {
        app()->setLocale('en');
        $this->post(route('service.job.store'), $this->form(['sms_locale' => 'bn']))->assertSessionHasNoErrors();
        $job = JobCard::query()->latest('id')->firstOrFail();
        $this->assertSame('bn', $job->sms_locale);
        $this->assertStringContainsString('জব', $this->lastSms(), '⛔ জমার SMS বাছা ভাষায় যায়নি।');

        app()->setLocale('bn');
        $other = JobCard::query()->create([
            'branch_id' => CompanyContext::branchId(), 'document_no' => 'JOB-L-'.uniqid(), 'received_at' => now(), 'sms_locale' => 'en',
            'intake_kind' => JobCard::OWN_PAID, 'status' => JobCard::RECEIVED, 'customer_name' => 'Tom', 'customer_phone' => '01711888999',
            'device_type' => 'phone', 'brand' => 'Test', 'model' => 'T1', 'problem' => 'screen', 'diagnosis_fee' => '0', 'stage_since' => now(),
        ]);
        app(JobWorkflow::class)->move($other, JobCard::CANCELLED, 'customer took it back');
        app(JobWorkflow::class)->text($other->fresh(), 'service::sms.ready');
        $this->assertStringContainsString('job', $this->lastSms(), '⛔ ধাপের SMS বাছা ভাষায় যায়নি।');
    }

    public function test_an_unknown_language_is_refused(): void
    {
        $this->post(route('service.job.store'), $this->form(['sms_locale' => 'fr']))->assertSessionHasErrors('sms_locale');
    }

    /** @param array<string, string> $with */
    private function form(array $with = []): array
    {
        return $with + ['customer_name' => 'Rahim', 'customer_phone' => '01711000997', 'device_type' => 'phone', 'brand' => 'Samsung',
            'model' => 'A15', 'problem' => 'No charging', 'terms_accepted' => '1', 'data_backup' => 'backed_up'];
    }

    private function lastSms(): string
    {
        return (string) SmsOutbox::query()->where('id', '>', $this->before)->latest('id')->value('body');
    }
}
