<?php

declare(strict_types=1);

namespace Tests\Feature\Modules\Service;

use App\Core\Services\SettingsService;
use App\Core\Support\CompanyContext;
use App\Models\Company;
use App\Modules\Service\Models\Booking;
use App\Modules\Service\Services\BookingDesk;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

/**
 * ⭐ ১৮ ডিসেম্বর ২০২৬ — সার্ভিসের ফাঁক ১০: অনলাইনে এক দিনের এক বেলায় কতজন ([[BookingDesk::submit()]])।
 *
 * ⓘ যা ধরে: সীমা ০ হলে যত খুশি; সীমা ভরলে ওই বেলা আর নেয় না কিন্তু অন্য বেলা/দিন নেয়; না-করা অনুরোধ জায়গা ছেড়ে দেয়।
 */
final class AFullTimeSlotSaysSoTest extends TestCase
{
    use RefreshDatabase;

    private int $phone = 0;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DemoSeeder::class);
        $company = Company::query()->where('code', 'TDEPOT')->firstOrFail();
        CompanyContext::set($company->id, $company->defaultBranch()?->id);
        $settings = app(SettingsService::class);
        $settings->set('service.enabled', true);
        $settings->set('service.booking.enabled', true);
        $settings->set('service.sms.on_intake', false);
    }

    public function test_no_limit_takes_everyone(): void
    {
        foreach (range(1, 4) as $i) {
            $this->ask('morning');
        }
        $this->assertSame(4, Booking::query()->count());
    }

    public function test_a_full_slot_refuses_but_other_slots_and_days_still_take(): void
    {
        app(SettingsService::class)->set('service.booking.per_slot', 2);
        $this->ask('morning');
        $first = $this->ask('morning');

        try {
            $this->ask('morning');
            $this->fail('⛔ ভরা বেলায় তৃতীয় অনুরোধ জমা হলো।');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('preferred_slot', $e->errors());
        }

        $this->ask('evening');
        $this->ask('morning', now()->addDays(3)->toDateString());

        // না-করা অনুরোধ জায়গা ছেড়ে দেয়
        $first->forceFill(['state' => Booking::DECLINED])->save();
        $this->ask('morning');
        $this->assertSame(3, Booking::query()->whereDate('preferred_on', now()->addDays(2)->toDateString())->where('preferred_slot', 'morning')->count());
    }

    private function ask(string $slot, ?string $on = null): Booking
    {
        $this->phone++;

        return app(BookingDesk::class)->submit([
            'name' => 'Guest '.$this->phone, 'phone' => '0171100'.str_pad((string) $this->phone, 4, '0', STR_PAD_LEFT),
            'brand' => 'Samsung', 'model' => 'A15', 'problem' => 'No charging',
            'preferred_on' => $on ?? now()->addDays(2)->toDateString(), 'preferred_slot' => $slot,
        ], null);
    }
}
