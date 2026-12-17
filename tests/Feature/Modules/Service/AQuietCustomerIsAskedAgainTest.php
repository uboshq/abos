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
 * ⭐ ১৯ ডিসেম্বর ২০২৬ — সার্ভিসের ফাঁক ১৭: কোটেশনে চুপ থাকা গ্রাহককে একবার মনে করানো (`service:quote-waiting`)।
 *
 * ⓘ যা ধরে: সময় না পেরোলে নয়; পেরোলে একবারই; নতুন কোটেশন গেলে (ধাপের সময় বদলালে) আবার; সেটিং ০ হলে বন্ধ।
 */
final class AQuietCustomerIsAskedAgainTest extends TestCase
{
    use RefreshDatabase;

    private int $before = 0;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DemoSeeder::class);
        $company = Company::query()->where('code', 'TDEPOT')->firstOrFail();
        CompanyContext::set($company->id, $company->defaultBranch()?->id);
        $settings = app(SettingsService::class);
        $settings->set('service.enabled', true);
        $settings->set('service.sms.on_progress', true);
        SmsGatewayPhone::query()->create(['company_id' => $company->id, 'name' => 'Office phone', 'token_hash' => hash('sha256', 'svc-quote-wait'),
            'daily_limit' => 500, 'is_active' => true]);
        $this->before = (int) SmsOutbox::query()->max('id');
    }

    public function test_once_after_the_wait_and_again_for_a_new_quote(): void
    {
        $fresh = $this->waiting(now()->subHours(2));
        $old = $this->waiting(now()->subHours(30));

        $this->artisan('service:quote-waiting')->assertSuccessful();
        $this->artisan('service:quote-waiting')->assertSuccessful();
        $this->assertSame(1, $this->sent(), '⛔ সময় পেরোনো কোটেশনে একবারই যাওয়ার কথা, নতুনটায় নয়।');
        $this->assertNull($fresh->fresh()->consent_reminded_at);

        // নতুন কোটেশন — ধাপের সময় বদলায়
        $this->travel(5)->minutes();
        $old->forceFill(['stage_since' => now()])->save();
        $this->travel(25)->hours();
        $this->artisan('service:quote-waiting')->assertSuccessful();
        $this->assertSame(3, $this->sent(), '⛔ নতুন কোটেশনেও একবার মনে করানোর কথা (আর তখন প্রথম কাজেরও সময় পেরিয়েছে)।');
    }

    public function test_zero_turns_it_off(): void
    {
        app(SettingsService::class)->set('service.quote_remind_hours', 0);
        $this->waiting(now()->subDays(3));
        $this->artisan('service:quote-waiting')->assertSuccessful();
        $this->assertSame(0, $this->sent());
    }

    private function sent(): int
    {
        return SmsOutbox::query()->where('id', '>', $this->before)->count();
    }

    private function waiting(\Illuminate\Support\Carbon $since): JobCard
    {
        return JobCard::query()->create([
            'branch_id' => CompanyContext::branchId(), 'document_no' => 'JOB-Q-'.uniqid(), 'received_at' => now()->subDays(4),
            'intake_kind' => JobCard::OWN_PAID, 'status' => JobCard::AWAITING_CONSENT, 'quote_total' => '1500',
            'customer_name' => 'Test', 'customer_phone' => '01711222444', 'device_type' => 'phone', 'brand' => 'Test', 'model' => 'T1',
            'problem' => 'screen', 'diagnosis_fee' => '0', 'stage_since' => $since,
        ])->fresh();
    }
}
