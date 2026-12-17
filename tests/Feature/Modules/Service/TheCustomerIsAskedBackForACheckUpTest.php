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
 * ⭐ সার্ভিসের ফাঁক ৭০ — মেরামতের কিছুদিন পরে একবার "দেখিয়ে নিন" SMS (`service:follow-up`)।
 *
 * ⓘ যা ধরে: সেটিং বন্ধে কিছু নয়; দিন পেরোনো "সারানো" কাজে একবারই; দিন না পেরোনো, না-সারানো, অনেক পুরনো, অন্য যন্ত্রের ধরন
 *   বা এর মধ্যে আবার আসা গ্রাহক — SMS নয় (আবার আসা গ্রাহকের কাজে কেবল দাগ পড়ে)।
 */
final class TheCustomerIsAskedBackForACheckUpTest extends TestCase
{
    use RefreshDatabase;

    private int $before = 0;

    private int $n = 0;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DemoSeeder::class);
        $company = Company::query()->where('code', 'TDEPOT')->firstOrFail();
        CompanyContext::set($company->id, $company->defaultBranch()?->id);
        $settings = app(SettingsService::class);
        $settings->set('service.enabled', true);
        $settings->set('service.sms.on_progress', true);
        SmsGatewayPhone::query()->create(['company_id' => $company->id, 'name' => 'Office phone', 'token_hash' => hash('sha256', 'svc-follow-up'),
            'daily_limit' => 500, 'is_active' => true]);
        $this->before = (int) SmsOutbox::query()->max('id');
    }

    public function test_once_for_a_repaired_device_after_the_days(): void
    {
        $due = $this->delivered(95);
        $early = $this->delivered(20);
        $old = $this->delivered(200);
        $declined = $this->delivered(95, ['outcome' => JobCard::DECLINED]);

        $this->artisan('service:follow-up')->assertSuccessful();
        $this->assertSame(0, $this->sent(), '⛔ সেটিং বন্ধ থাকতেও SMS গেছে।');

        CompanyContext::set($due->company_id, $due->branch_id);
        app(SettingsService::class)->set('service.followup_days', 90);
        $this->artisan('service:follow-up')->assertSuccessful();
        $this->artisan('service:follow-up')->assertSuccessful();

        $this->assertSame(1, $this->sent(), '⛔ দিন পেরোনো সারানো কাজে একবারই যাওয়ার কথা।');
        $this->assertNotNull($due->fresh()->followup_sent_at);
        $this->assertNull($early->fresh()->followup_sent_at);
        $this->assertNull($old->fresh()->followup_sent_at);
        $this->assertNull($declined->fresh()->followup_sent_at);
    }

    public function test_only_the_chosen_device_types_and_not_a_customer_who_came_back(): void
    {
        $settings = app(SettingsService::class);
        $settings->set('service.followup_days', 90);
        $settings->set('service.followup_types', 'laptop');
        $phone = $this->delivered(95);
        $laptop = $this->delivered(95, ['device_type' => 'laptop']);
        $returned = $this->delivered(95, ['device_type' => 'laptop', 'customer_phone' => '01711999000']);
        $this->delivered(10, ['device_type' => 'laptop', 'customer_phone' => '01711999000']); // ⓘ পরে আবার এসেছেন

        $this->artisan('service:follow-up')->assertSuccessful();
        $this->assertSame(1, $this->sent());
        $this->assertNull($phone->fresh()->followup_sent_at);
        $this->assertNotNull($laptop->fresh()->followup_sent_at);
        $this->assertNotNull($returned->fresh()->followup_sent_at, 'ⓘ আবার আসা গ্রাহকের কাজে দাগ পড়ে, SMS নয়');
    }

    public function test_a_customer_who_said_no_messages_is_not_texted(): void
    {
        app(SettingsService::class)->set('service.followup_days', 90);
        $customer = \App\Modules\Customer\Models\Customer::query()->firstOrFail();
        \App\Models\PartyMessageOptout::query()->create(['party_type' => 'customer', 'party_id' => $customer->id, 'party_name' => 'x', 'reason' => 'asked']);
        $quiet = $this->delivered(95, ['customer_id' => $customer->id]);

        $this->artisan('service:follow-up')->assertSuccessful();
        $this->assertSame(0, $this->sent(), '⛔ "বার্তা নয়" বলা গ্রাহককে SMS গেছে।');
        $this->assertNotNull($quiet->fresh()->followup_sent_at);
    }

    private function sent(): int
    {
        return SmsOutbox::query()->where('id', '>', $this->before)->count();
    }

    /** @param array<string, mixed> $with */
    private function delivered(int $daysAgo, array $with = []): JobCard
    {
        return JobCard::query()->create($with + [
            'branch_id' => CompanyContext::branchId(), 'document_no' => 'JOB-F-'.uniqid(), 'received_at' => now()->subDays($daysAgo + 3),
            'intake_kind' => JobCard::OWN_PAID, 'status' => JobCard::DELIVERED, 'outcome' => JobCard::REPAIRED,
            'customer_name' => 'Test', 'customer_phone' => '0171122'.str_pad((string) ++$this->n, 4, '0', STR_PAD_LEFT), 'device_type' => 'phone',
            'brand' => 'Test', 'model' => 'T1', 'problem' => 'screen', 'diagnosis_fee' => '0', 'stage_since' => now(),
            'delivered_at' => now()->subDays($daysAgo),
        ])->fresh();
    }
}
