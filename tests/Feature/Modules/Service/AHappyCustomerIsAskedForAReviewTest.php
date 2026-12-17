<?php

declare(strict_types=1);

namespace Tests\Feature\Modules\Service;

use App\Core\Services\SettingsService;
use App\Core\Support\CompanyContext;
use App\Models\Company;
use App\Models\SmsGatewayPhone;
use App\Models\SmsOutbox;
use App\Modules\Service\Models\JobCard;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * ⭐ ১৯ ডিসেম্বর ২০২৬ — সার্ভিসের ফাঁক ৪৭: মতামতের পরে অনলাইন রিভিউর লিংক ([[ReviewAsk]]).
 *
 * ⓘ যা ধরে: লিংক না থাকলে কিছুই নয়; থাকলে ডিফল্টে সবাই (Google-এর নিয়ম) SMS আর পাতায় লিংক পান; সীমা বাড়ালে কম তারায় নয়;
 *   https ছাড়া লিংক নেওয়া হয় না।
 */
final class AHappyCustomerIsAskedForAReviewTest extends TestCase
{
    use RefreshDatabase;

    private int $before = 0;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DemoSeeder::class);
        $company = Company::query()->where('code', 'TDEPOT')->firstOrFail();
        CompanyContext::set($company->id, $company->defaultBranch()?->id);
        app(SettingsService::class)->set('service.enabled', true);
        app(SettingsService::class)->set('service.csat.alert_below', 0);
        SmsGatewayPhone::query()->create(['company_id' => $company->id, 'name' => 'Office phone', 'token_hash' => hash('sha256', 'svc-review'),
            'daily_limit' => 500, 'is_active' => true]);
        $this->before = (int) SmsOutbox::query()->max('id');
    }

    public function test_no_link_set_asks_nothing(): void
    {
        $job = $this->delivered();
        $this->post(route('service.track.rate', ['code' => $job->public_id]), ['score' => 5])->assertRedirect();

        $this->assertSame(0, SmsOutbox::query()->where('id', '>', $this->before)->where('body', 'like', '%g.page%')->count());
    }

    public function test_everyone_is_asked_by_default_and_sees_the_link(): void
    {
        app(SettingsService::class)->set('service.review_url', 'https://g.page/r/test-shop/review');
        $job = $this->delivered();

        $this->post(route('service.track.rate', ['code' => $job->public_id]), ['score' => 2])->assertRedirect();

        $this->assertSame(1, SmsOutbox::query()->where('id', '>', $this->before)->where('body', 'like', '%g.page/r/test-shop%')->count());
        $this->get(route('service.track.show', ['code' => $job->public_id]))->assertOk()->assertSee('data-track-review', false);
    }

    public function test_a_raised_bar_and_a_plain_http_link_ask_nothing(): void
    {
        app(SettingsService::class)->set('service.review_url', 'https://g.page/r/test-shop/review');
        app(SettingsService::class)->set('service.review_min_score', 4);
        $low = $this->delivered();
        $this->post(route('service.track.rate', ['code' => $low->public_id]), ['score' => 3])->assertRedirect();
        $this->assertSame(0, SmsOutbox::query()->where('id', '>', $this->before)->where('body', 'like', '%g.page%')->count());

        app(SettingsService::class)->set('service.review_url', 'http://g.page/plain');
        $high = $this->delivered();
        $this->post(route('service.track.rate', ['code' => $high->public_id]), ['score' => 5])->assertRedirect();
        $this->assertSame(0, SmsOutbox::query()->where('id', '>', $this->before)->where('body', 'like', '%g.page%')->count());
    }

    /** ⛔ abos-64 — "বার্তা নয়" বলা খাতার গ্রাহককে SMS নয়, পাতায় লিংক থাকে */
    public function test_a_customer_who_said_no_messages_gets_no_sms(): void
    {
        app(SettingsService::class)->set('service.review_url', 'https://g.page/r/test-shop/review');
        $customer = \App\Modules\Customer\Models\Customer::query()->firstOrFail();
        \App\Models\PartyMessageOptout::query()->create(['party_type' => 'customer', 'party_id' => $customer->id, 'party_name' => 'x', 'reason' => 'asked']);
        $job = $this->delivered();
        $job->forceFill(['customer_id' => $customer->id])->save();

        $this->post(route('service.track.rate', ['code' => $job->public_id]), ['score' => 5])->assertRedirect();

        $this->assertSame(0, SmsOutbox::query()->where('id', '>', $this->before)->where('body', 'like', '%g.page%')->count());
        $this->get(route('service.track.show', ['code' => $job->public_id]))->assertOk()->assertSee('data-track-review', false);
    }

    private function delivered(): JobCard
    {
        return JobCard::query()->create([
            'branch_id' => CompanyContext::branchId(), 'document_no' => 'JOB-R-'.uniqid(), 'received_at' => now()->subDays(3),
            'intake_kind' => JobCard::OWN_PAID, 'status' => JobCard::DELIVERED, 'customer_name' => 'Rahim', 'customer_phone' => '01700000001',
            'device_type' => 'phone', 'brand' => 'Test', 'model' => 'T1', 'problem' => 'charging', 'diagnosis_fee' => '0', 'stage_since' => now(),
            'outcome' => JobCard::REPAIRED, 'delivered_at' => now()->subDay(),
        ])->fresh();
    }
}
