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

    /** ⭐ abos-64 ৫৪ক — জমার পরে কাজের পাতা থেকে ভাষা বদলায়; বন্ধ কাজে নয় */
    public function test_the_language_changes_from_the_job_page(): void
    {
        $this->post(route('service.job.store'), $this->form())->assertSessionHasNoErrors();
        $job = JobCard::query()->latest('id')->firstOrFail();
        $this->get(route('service.job.show', ['job' => $job->id]))->assertOk()->assertSee('data-job-sms-locale', false);
        $this->post(route('service.job.sms_locale', ['job' => $job->id]), ['sms_locale' => 'en'])->assertSessionHasNoErrors();
        $this->assertSame('en', $job->fresh()->sms_locale);
        $this->post(route('service.job.sms_locale', ['job' => $job->id]), ['sms_locale' => 'fr'])->assertSessionHasErrors('sms_locale');
        $this->assertSame('en', $job->fresh()->sms_locale);
    }

    /** ⭐ abos-64 ৫৬ — ইতিহাস গ্রাহকের ভাষায় ছাপা যায়, কর্মীর পর্দার ভাষা পরে ফেরে */
    public function test_the_history_prints_in_the_customer_s_language(): void
    {
        app()->setLocale('bn');
        $this->post(route('service.job.store'), $this->form(['sms_locale' => 'en']))->assertSessionHasNoErrors();
        $job = JobCard::query()->latest('id')->firstOrFail();
        $this->get(route('service.job.show', ['job' => $job->id]))->assertOk()->assertSee(__('service::field.print_history_customer'));
        $this->get(route('service.job.history', ['job' => $job->id, 'for' => 'customer']))->assertOk()->assertHeader('Content-Type', 'application/pdf');
        $this->assertSame('bn', app()->getLocale(), '⛔ ছাপার পরে কর্মীর ভাষা ফেরেনি।');
    }

    /** ⭐ abos-64 ৫৪খ — একসাথে জমার SMS আর প্রতিটি কাজ বাছা ভাষা পায় */
    public function test_the_batch_speaks_the_chosen_language(): void
    {
        app()->setLocale('bn');
        $this->post(route('service.batch.store'), ['customer_name' => 'Acme Office', 'customer_phone' => '01711000000', 'terms_accepted' => '1',
            'data_backup' => 'no_data', 'sms_locale' => 'en', 'devices' => [
                ['device_type' => 'phone', 'brand' => 'Samsung', 'model' => 'A15', 'problem' => 'No charging'],
                ['device_type' => 'phone', 'brand' => 'Nokia', 'model' => 'G21', 'problem' => 'Speaker'],
            ]])->assertSessionHasNoErrors();
        $this->assertSame(['en'], JobCard::query()->where('source', JobCard::FROM_BATCH)->pluck('sms_locale')->unique()->values()->all());
        $this->assertTrue(SmsOutbox::query()->where('id', '>', $this->before)->where('body', 'like', '%devices received%')->exists(),
            '⛔ একসাথে জমার SMS বাছা ভাষায় যায়নি।');
    }

    /** ⭐ abos-64 ৫৪খ — বুকিং থেকে আসা কাজ বুকিংয়ের ভাষা নেয় */
    public function test_a_job_from_a_booking_keeps_the_booking_s_language(): void
    {
        $booking = \App\Modules\Service\Models\Booking::query()->latest('id')->first();
        if ($booking === null) {
            app()->setLocale('en');
            $booking = app(\App\Modules\Service\Services\BookingDesk::class)->submit(['name' => 'Guest', 'phone' => '01711004321', 'brand' => 'Samsung',
                'model' => 'A15', 'problem' => 'No charging', 'preferred_on' => now()->addDays(2)->toDateString(), 'preferred_slot' => 'morning'], null);
        }
        $booking->forceFill(['sms_locale' => 'en'])->save();
        app()->setLocale('bn');
        $job = app(\App\Modules\Service\Services\JobCardService::class)->receive($this->form([
            'source' => JobCard::FROM_BOOKING, 'source_ref' => (string) $booking->public_id,
        ]));
        $this->assertSame('en', $job->sms_locale);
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
