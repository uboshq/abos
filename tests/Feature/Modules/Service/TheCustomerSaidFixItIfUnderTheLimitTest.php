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
use App\Modules\Service\Models\JobEvent;
use App\Modules\Service\Services\JobWorkflow;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

/**
 * ⭐ সার্ভিসের ফাঁক ৬৬ — জমার সময় "এত টাকার মধ্যে হলে ফোন না করেই সারান" ([[JobWorkflow::quote()]]), abos-64-এর রিভিউসহ।
 *
 * ⓘ যা ধরে: সীমা দিতে জমার সই লাগে, আর জমার SMS-এ সীমাটা লেখা যায়; সীমার ভেতরে (সমান হলেও) নিজে থেকে "হ্যাঁ", ইতিহাসে
 *   "পাঠানো" নয়, সীমার কথা; সীমা পেরোলে অপেক্ষা, কমে আবার ভেতরে এলে নিজে থেকে "হ্যাঁ"; সম্মতির পরে বেড়ে সীমার ভেতরে থাকলেও তাই;
 *   জমার সই না থাকলে সীমা খাটে না; ওয়ারেন্টির কাজে সম্মতিই লাগে না; কর্মী নিজে "সীমার মধ্যে" বাছতে পারেন না।
 */
final class TheCustomerSaidFixItIfUnderTheLimitTest extends TestCase
{
    use RefreshDatabase;

    private const SIGN = 'data:image/png;base64,iVBORw0KGgo=';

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
        $settings->set('service.sms.on_intake', true);
        $settings->set('service.quote_signature', true); // ⓘ সই চালু থাকলেও সীমার "হ্যাঁ"-তে নতুন সই লাগে না
        $settings->set('service.parts.reserve', false);
        SmsGatewayPhone::query()->create(['company_id' => $company->id, 'name' => 'Office phone', 'token_hash' => hash('sha256', 'svc-limit'),
            'daily_limit' => 500, 'is_active' => true]);
    }

    public function test_the_limit_needs_the_drop_off_signature_and_is_told_by_sms(): void
    {
        $this->post(route('service.job.store'), $this->form(['preapproved_limit' => '1500']))->assertSessionHasErrors('intake_signature');

        $before = (int) SmsOutbox::query()->max('id');
        $this->post(route('service.job.store'), $this->form(['preapproved_limit' => '1500', 'intake_signature' => $this->png(), 'intake_signer' => 'Rahim']))
            ->assertSessionHasNoErrors();
        $job = JobCard::query()->latest('id')->firstOrFail();
        $this->assertSame('1500.0000', (string) $job->preapproved_limit);
        $this->get(route('service.job.show', ['job' => $job->id]))->assertOk()->assertSee('data-job-preapproved', false);
        $sms = (string) SmsOutbox::query()->where('id', '>', $before)->latest('id')->value('body');
        $this->assertStringContainsString(\App\Core\Support\Money::format('1500.0000'), $sms, '⛔ জমার SMS-এ সীমা লেখা নেই।');
    }

    /** ⭐ ফাঁক ৬৬গ — দলের জমায়: সই ছাড়া সীমা নয়, সেটিং চালু থাকলে সই ছাড়া জমাই নয়; সই থাকলে প্রতিটা কাজে সীমা আর দলের SMS-এ লেখা */
    public function test_a_batch_takes_the_signature_and_the_limit(): void
    {
        $batch = ['customer_name' => 'Acme Office', 'customer_phone' => '01711000995', 'terms_accepted' => '1', 'data_backup' => 'no_data',
            'devices' => [['device_type' => 'phone', 'brand' => 'Samsung', 'problem' => 'No charging'], ['device_type' => 'phone', 'brand' => 'Nokia', 'problem' => 'Speaker']]];
        $this->post(route('service.batch.store'), $batch + ['preapproved_limit' => '900'])->assertSessionHasErrors('intake_signature');

        app(SettingsService::class)->set('service.intake_signature', true);
        $this->post(route('service.batch.store'), $batch)->assertSessionHasErrors('intake_signature');

        $before = (int) SmsOutbox::query()->max('id');
        $this->post(route('service.batch.store'), $batch + ['preapproved_limit' => '900', 'intake_signature' => $this->png(), 'intake_signer' => 'Office manager'])
            ->assertSessionHasNoErrors();
        $jobs = JobCard::query()->where('source', JobCard::FROM_BATCH)->get();
        $this->assertCount(2, $jobs);
        foreach ($jobs as $job) {
            $this->assertSame('900.0000', (string) $job->preapproved_limit);
            $this->assertSame('Office manager', $job->intake_signer);
        }
        $sms = (string) SmsOutbox::query()->where('id', '>', $before)->latest('id')->value('body');
        $this->assertStringContainsString(\App\Core\Support\Money::format('900.0000'), $sms, '⛔ দলের SMS-এ সীমা লেখা নেই।');
    }

    /** ⛔ CRM-এর রিভিউ — দরকারি নিজস্ব ঘরওয়ালা ধরন দলে নয়, স্পষ্ট বার্তা; অন্য ধরন দলে চলে; দলের SMS-এ "প্রতিটা যন্ত্রে" */
    public function test_a_batch_refuses_a_type_with_required_fields_and_says_each(): void
    {
        \App\Models\CustomField::query()->create(['company_id' => CompanyContext::id(), 'entity' => \App\Modules\Service\Services\JobFields::entity('laptop'),
            'key' => 'charger_watt', 'label_en' => 'Charger watt', 'label_bn' => 'চার্জার ওয়াট', 'type' => 'text', 'is_required' => true, 'is_active' => true, 'sort' => 1]);
        $batch = ['customer_name' => 'Acme Office', 'customer_phone' => '01711000994', 'terms_accepted' => '1', 'data_backup' => 'no_data'];

        $this->post(route('service.batch.store'), $batch + ['devices' => [
            ['device_type' => 'phone', 'brand' => 'Samsung', 'problem' => 'No charging'], ['device_type' => 'laptop', 'brand' => 'HP', 'problem' => 'Fan'],
        ]])->assertSessionHasErrors('devices.1.device_type');
        $this->assertSame(0, JobCard::query()->where('source', JobCard::FROM_BATCH)->count());

        $before = (int) SmsOutbox::query()->max('id');
        $this->post(route('service.batch.store'), $batch + ['preapproved_limit' => '700', 'intake_signature' => $this->png(), 'intake_signer' => 'Boss', 'devices' => [
            ['device_type' => 'phone', 'brand' => 'Samsung', 'problem' => 'No charging'], ['device_type' => 'phone', 'brand' => 'Nokia', 'problem' => 'Speaker'],
        ]])->assertSessionHasNoErrors();
        $sms = (string) SmsOutbox::query()->where('id', '>', $before)->latest('id')->value('body');
        $this->assertStringContainsString(app(\App\Modules\Service\Services\SmsTemplates::class)->render('preapproved_told_each',
            ['limit' => \App\Core\Support\Money::format('700.0000')], null), $sms);
    }

    public function test_a_quote_inside_or_equal_to_the_limit_goes_ahead(): void
    {
        $job = $this->quoted('1500', '800');
        $this->assertSame(JobCard::IN_REPAIR, $job->status);
        $this->assertSame('approved', $job->consent_state);
        $this->assertSame(JobCard::PREAPPROVED, $job->consent_via);
        $this->assertSame($job->quote_version, $job->consent_version);
        $note = (string) JobEvent::query()->where('job_card_id', $job->id)->where('to_state', JobCard::AWAITING_CONSENT)->value('note');
        $this->assertSame(__('service::message.quote_within_limit', ['total' => \App\Core\Support\Money::format('800.0000'), 'limit' => \App\Core\Support\Money::format('1500.0000')]), $note);

        $equal = $this->quoted('800', '800');
        $this->assertSame(JobCard::IN_REPAIR, $equal->status, '⛔ সীমার সমান কোটেশনে নিজে থেকে "হ্যাঁ" হয়নি।');
    }

    public function test_over_the_limit_waits_and_back_inside_goes_ahead(): void
    {
        $job = $this->quoted('1500', '2000');
        $this->assertSame(JobCard::AWAITING_CONSENT, $job->status);
        $this->assertSame('pending', $job->consent_state);

        $revised = $this->requote($job, '1200');
        $this->assertSame(JobCard::IN_REPAIR, $revised->status);
        $this->assertSame(JobCard::PREAPPROVED, $revised->consent_via);
    }

    public function test_a_rise_after_the_yes_that_stays_inside_goes_ahead_again(): void
    {
        $job = $this->quoted('1500', '800');
        $risen = $this->requote($job, '1400');
        $this->assertSame(JobCard::IN_REPAIR, $risen->status);
        $this->assertSame(2, (int) $risen->quote_version);
        $this->assertSame(2, (int) $risen->consent_version);

        $over = $this->requote($risen, '1600');
        $this->assertSame(JobCard::AWAITING_CONSENT, $over->status);
    }

    public function test_no_drop_off_signature_means_no_limit(): void
    {
        $job = $this->quoted('1500', '800', signed: false);
        $this->assertSame(JobCard::AWAITING_CONSENT, $job->status);
    }

    public function test_a_warranty_job_is_not_approved_by_the_limit(): void
    {
        $job = $this->quoted('1500', '800', kind: JobCard::OWN_REPAIR);
        $this->assertNotSame(JobCard::PREAPPROVED, $job->consent_via);
        $this->assertNotSame('approved', $job->consent_state);
    }

    public function test_staff_cannot_pick_the_limit_themselves(): void
    {
        $job = $this->quoted('500', '800');
        $this->expectException(ValidationException::class);
        app(JobWorkflow::class)->consent($job, true, JobCard::PREAPPROVED, null);
    }

    private function quoted(?string $limit, string $price, bool $signed = true, string $kind = JobCard::OWN_PAID): JobCard
    {
        $job = JobCard::query()->create([
            'branch_id' => CompanyContext::branchId(), 'document_no' => 'JOB-P-'.uniqid(), 'received_at' => now(), 'preapproved_limit' => $limit,
            'intake_signature' => $signed ? self::SIGN : null, 'intake_signer' => $signed ? 'Test' : null,
            'intake_kind' => $kind, 'status' => JobCard::DIAGNOSING, 'customer_name' => 'Test', 'customer_phone' => '01711222998',
            'device_type' => 'phone', 'brand' => 'Test', 'model' => 'T1', 'problem' => 'screen', 'diagnosis_fee' => '0', 'stage_since' => now(),
        ])->fresh();

        return $this->requote($job, $price);
    }

    private function requote(JobCard $job, string $price): JobCard
    {
        return app(JobWorkflow::class)->quote($job, 'Screen broken', '0', [
            ['kind' => 'labour', 'description' => 'Screen fit', 'qty' => '1', 'unit_price' => $price],
        ])->fresh();
    }

    /** @param array<string, string> $with */
    private function form(array $with = []): array
    {
        return $with + ['customer_name' => 'Rahim', 'customer_phone' => '01711000996', 'device_type' => 'phone', 'brand' => 'Samsung',
            'model' => 'A15', 'problem' => 'No charging', 'terms_accepted' => '1', 'data_backup' => 'backed_up'];
    }

    private function png(): string
    {
        $image = imagecreatetruecolor(20, 20);
        imagefill($image, 0, 0, imagecolorallocate($image, 255, 255, 255));
        imageline($image, 2, 2, 18, 18, imagecolorallocate($image, 0, 0, 0));
        ob_start();
        imagepng($image, null, 0);

        return 'data:image/png;base64,'.base64_encode((string) ob_get_clean());
    }
}
