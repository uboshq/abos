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
use App\Modules\Service\Models\QuoteLine;
use App\Modules\Service\Services\JobWorkflow;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

/**
 * ⭐ ১৮ ডিসেম্বর ২০২৬ — ধাপের SMS আর কোটেশনে সই (ServiceTitan/Zoho FSM-এর মতো)।
 *
 * ⓘ যা ধরে: সেটিংয়ের ধাপে ঢুকলে SMS যায়, বাকিতে নয়; দোকানে "হ্যাঁ" সই আর নাম ছাড়া নয়; ফোনে সই লাগে না; "না" বলতে সই
 *   লাগে না; সইয়ের পরে কোটেশন বদলালে ছাপ মেলে না; লিংকের পাতায় সইয়ের ঘর আসে।
 */
final class TheCustomerHearsAndSignsTest extends TestCase
{
    use RefreshDatabase;

    /** ⓘ বীজের পরে outbox-এর শেষ সারি — এর পরেরগুলোই এই পরীক্ষার SMS */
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
        $settings->set('service.sms.stages', 'in_repair,qc');
        $settings->set('service.quote_signature', true);

        // ⓘ অফিসের ফোন — SMS-এর পথ খোলা; পাঠানো SMS আসল outbox সারি থেকে পড়া হয় ([[sent()]])
        SmsGatewayPhone::query()->create(['company_id' => $company->id, 'name' => 'Office phone', 'token_hash' => hash('sha256', 'svc-hears-test'),
            'daily_limit' => 500, 'is_active' => true]);
        $this->before = (int) SmsOutbox::query()->max('id');

    }

    public function test_the_customer_hears_only_the_chosen_stages(): void
    {
        $job = $this->job(JobCard::DIAGNOSING);
        $flow = app(JobWorkflow::class);

        $flow->enter(JobCard::query()->findOrFail($job->id), JobCard::AWAITING_PARTS);
        $this->assertSame([], $this->sent(), 'সেটিংয়ে নেই এমন ধাপে SMS নয়।');

        $flow->enter(JobCard::query()->findOrFail($job->id), JobCard::IN_REPAIR);
        $this->assertCount(1, $this->sent());
        $this->assertStringContainsString($job->document_no, $this->sent()[0]);
        $this->assertStringContainsString(__('service::field.state_is.in_repair'), $this->sent()[0]);
    }

    public function test_in_store_approval_needs_a_signature_and_a_name(): void
    {
        $job = $this->quoted();
        $flow = app(JobWorkflow::class);

        foreach ([[null, null], ['Rahim', null], [null, $this->png()], ['Rahim', 'data:image/svg+xml;base64,PHN2Zz4=']] as [$name, $png]) {
            try {
                $flow->consent($job, true, 'in_store', null, ['name' => $name, 'png' => $png]);
                $this->fail('সই বা নাম ছাড়া দোকানে "হ্যাঁ" হলো।');
            } catch (ValidationException $e) {
                $this->assertTrue(isset($e->errors()['signature']) || isset($e->errors()['signer_name']));
            }
        }

        $flow->consent($job, true, 'in_store', null, ['name' => 'Rahim', 'png' => $this->png(), 'ip' => '10.0.0.1']);
        $fresh = $job->fresh();
        $this->assertSame(JobCard::IN_REPAIR, $fresh->status);
        $this->assertSame('Rahim', $fresh->consent_signer);
        $this->assertSame('10.0.0.1', $fresh->consent_ip);
        $this->assertTrue(JobWorkflow::quoteMatches($fresh), 'সই করা কোটেশন এখনও একই।');

        QuoteLine::query()->where('job_card_id', $job->id)->update(['amount' => '2500']);
        $this->assertFalse(JobWorkflow::quoteMatches($fresh->fresh()), 'সইয়ের পরে বদলালে ছাপ মেলে না।');
    }

    public function test_phone_approval_and_any_decline_need_no_signature(): void
    {
        $flow = app(JobWorkflow::class);
        $flow->consent($this->quoted(), true, 'phone', 'Called at 3pm');
        $flow->consent($this->quoted(), false, 'in_store', null);
        $this->assertSame(2, JobCard::query()->whereNotNull('consent_hash')->count());
    }

    public function test_the_track_page_asks_for_a_signature(): void
    {
        $job = $this->quoted();
        $this->get(route('service.track.show', ['code' => $job->public_id]))->assertOk()
            ->assertSee('name="signature"', false)->assertSee(__('service::field.quote_sign_hint'));

        $this->post(route('service.track.consent', ['code' => $job->public_id]), ['answer' => 'yes'])->assertSessionHasErrors('signature');
        $this->post(route('service.track.consent', ['code' => $job->public_id]), ['answer' => 'yes', 'signer_name' => 'Rahim', 'signature' => $this->png()])
            ->assertRedirect();
        $this->assertSame(JobCard::IN_REPAIR, $job->fresh()->status);
    }

    private function quoted(): JobCard
    {
        $job = $this->job(JobCard::AWAITING_CONSENT, ['quote_version' => 1, 'quote_total' => '1500', 'diagnosis' => 'Broken screen']);
        QuoteLine::query()->create(['job_card_id' => $job->id, 'kind' => QuoteLine::PART, 'description' => 'Display', 'qty' => '1',
            'unit_price' => '1500', 'amount' => '1500', 'line_no' => 1]);

        return $job->fresh();
    }

    /** @param  array<string, mixed>  $extra */
    private function job(string $status, array $extra = []): JobCard
    {
        return JobCard::query()->create([
            'branch_id' => CompanyContext::branchId(), 'document_no' => 'JOB-T-'.uniqid(), 'received_at' => now()->subDay(),
            'intake_kind' => JobCard::OWN_PAID, 'status' => $status, 'customer_name' => 'Test', 'customer_phone' => '01700000000',
            'device_type' => 'phone', 'brand' => 'Test', 'model' => 'T1', 'problem' => 'screen', 'diagnosis_fee' => '0', 'stage_since' => now(),
            ...$extra,
        ])->fresh();
    }

    /** @return list<string> এই পরীক্ষায় outbox-এ জমা SMS-এর লেখা, আগেরটা আগে */
    private function sent(): array
    {
        return SmsOutbox::query()->where('id', '>', $this->before)->orderBy('id')->pluck('body')->all();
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
