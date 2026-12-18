<?php

declare(strict_types=1);

namespace Tests\Feature\Modules\Service;

use App\Core\Services\SettingsService;
use App\Core\Support\CompanyContext;
use App\Models\Company;
use App\Models\SmsGatewayPhone;
use App\Models\SmsOutbox;
use App\Modules\Service\Models\Booking;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * ⭐ ১৯ ডিসেম্বর ২০২৬ — সার্ভিসের ফাঁক ৪১: অনুরোধের আগের দিন মনে করানো ([[ServiceBookingRemind]]).
 *
 * ⓘ যা ধরে: কালকের খোলা অনুরোধে একবারই SMS (লিংকসহ); বাতিল বা অন্য দিনের নয়; সেটিং বন্ধ থাকলে কিছুই নয়।
 */
final class TheCustomerIsRemindedTheDayBeforeTest extends TestCase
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
        $settings->set('service.booking.enabled', true);
        SmsGatewayPhone::query()->create(['company_id' => $company->id, 'name' => 'Office phone', 'token_hash' => hash('sha256', 'svc-remind'),
            'daily_limit' => 500, 'is_active' => true]);
        $this->before = (int) SmsOutbox::query()->max('id');
    }

    public function test_tomorrows_open_request_is_reminded_once(): void
    {
        $due = $this->booking('8801711000011', now()->addDay(), Booking::NEW);
        $this->booking('8801711000012', now()->addDay(), Booking::CANCELLED);
        $this->booking('8801711000013', now()->addDays(3), Booking::NEW);

        $this->artisan('service:booking-remind')->assertSuccessful();
        $this->artisan('service:booking-remind')->assertSuccessful();

        $sent = SmsOutbox::query()->where('id', '>', $this->before)->get();
        $this->assertCount(1, $sent);
        $this->assertStringContainsString((string) $due->manage_token, (string) $sent->first()->body);
        $this->assertNotNull($due->fresh()->reminded_at);
    }

    public function test_switched_off_sends_nothing(): void
    {
        app(SettingsService::class)->set('service.sms.booking_reminder', false);
        $this->booking('8801711000014', now()->addDay(), Booking::NEW);

        $this->artisan('service:booking-remind')->assertSuccessful();

        $this->assertSame(0, SmsOutbox::query()->where('id', '>', $this->before)->count());
    }

    private function booking(string $phone, \DateTimeInterface $on, string $state): Booking
    {
        return Booking::query()->create([
            'branch_id' => CompanyContext::branchId(), 'name' => 'Rahim', 'phone' => $phone, 'problem' => 'No charging',
            'preferred_on' => $on->format('Y-m-d'), 'preferred_slot' => 'morning', 'state' => $state, 'manage_token' => Str::random(40),
        ]);
    }
}
