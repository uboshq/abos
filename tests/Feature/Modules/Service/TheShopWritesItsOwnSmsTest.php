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
use App\Modules\Service\Services\SmsTemplates;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * ⭐ ১৯ ডিসেম্বর ২০২৬ — সার্ভিসের ফাঁক ৫৯: গ্রাহক-SMS-এর লেখা কোম্পানির নিজের ([[SmsTemplates]])।
 *
 * ⓘ যা ধরে: পাতা খোলে, সব চাবি আর তাদের :ঘর দেখায়; অচেনা :ঘরে আটকায়; রাখা লেখা বাছা ভাষায় যায়, ঘর বসিয়ে;
 *   অন্য ভাষায় খালি হলে সাধারণ লেখা।
 */
final class TheShopWritesItsOwnSmsTest extends TestCase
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
        SmsGatewayPhone::query()->create(['company_id' => $company->id, 'name' => 'Office phone', 'token_hash' => hash('sha256', 'svc-templates'),
            'daily_limit' => 500, 'is_active' => true]);
        $this->before = (int) SmsOutbox::query()->max('id');
    }

    public function test_the_page_lists_every_sms_with_what_it_can_use(): void
    {
        $this->assertContains('ready', app(SmsTemplates::class)->keys());
        $this->assertContains('branch', app(SmsTemplates::class)->placeholders('ready'));
        $this->get(route('service.sms.templates'))->assertOk()->assertSee('data-sms-key="ready"', false)->assertSee(':branch');
    }

    public function test_an_unknown_placeholder_is_refused(): void
    {
        $this->put(route('service.sms.templates.update'), ['templates' => ['en' => ['ready' => 'Ready :no, pay :fee']]])
            ->assertSessionHasErrors('templates.en.ready');
        $this->assertSame([], app(SmsTemplates::class)->custom());
    }

    public function test_the_own_wording_goes_out_in_the_chosen_language(): void
    {
        $this->put(route('service.sms.templates.update'), ['templates' => ['en' => ['ready' => 'Hi! :device ready at :branch, job :no.']]])
            ->assertSessionHasNoErrors();

        $en = $this->job('en');
        app(JobWorkflow::class)->text($en, 'service::sms.ready');
        $body = $this->lastSms();
        $this->assertStringStartsWith('Hi! ', $body);
        $this->assertStringContainsString($en->document_no, $body);

        $bn = $this->job('bn');
        app(JobWorkflow::class)->text($bn, 'service::sms.ready');
        $this->assertStringNotContainsString('Hi!', $this->lastSms(), '⛔ বাংলার গ্রাহক ইংরেজির নিজের লেখা পেলেন।');
    }

    private function job(string $locale): JobCard
    {
        return JobCard::query()->create([
            'branch_id' => CompanyContext::branchId(), 'document_no' => 'JOB-T-'.uniqid(), 'received_at' => now(), 'sms_locale' => $locale,
            'intake_kind' => JobCard::OWN_PAID, 'status' => JobCard::READY, 'customer_name' => 'Test', 'customer_phone' => '01711999000',
            'device_type' => 'phone', 'brand' => 'Test', 'model' => 'T1', 'problem' => 'screen', 'diagnosis_fee' => '0', 'stage_since' => now(),
        ])->fresh();
    }

    private function lastSms(): string
    {
        return (string) SmsOutbox::query()->where('id', '>', $this->before)->latest('id')->value('body');
    }
}
