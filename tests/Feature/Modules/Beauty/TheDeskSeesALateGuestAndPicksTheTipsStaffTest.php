<?php

declare(strict_types=1);

namespace Tests\Feature\Modules\Beauty;

use App\Core\Engines\Booking\BookingFlow;
use App\Core\Support\CompanyContext;
use App\Models\Company;
use App\Models\User;
use App\Modules\Beauty\Models\Appointment;
use App\Modules\Beauty\Models\Professional;
use App\Modules\Customer\Models\Customer;
use Carbon\CarbonImmutable;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

/**
 * ⭐ সেলুনের ডেস্ক (গভীর অডিট, ২১ ডিসেম্বর ২০২৬): সময় পেরোনো "নিশ্চিত" বুকিং ১৫ মিনিট পরে লাল ("দেরি — এসেছেন?"), আর টিপের কর্মী
 *   তালিকা থেকে বাছা যায় — বাছা কর্মীর নাম নিজে বসে।
 */
final class TheDeskSeesALateGuestAndPicksTheTipsStaffTest extends TestCase
{
    use RefreshDatabase;

    private int $branch;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DemoSeeder::class);
        $company = Company::query()->where('code', 'TDEPOT')->firstOrFail();
        $this->branch = (int) $company->defaultBranch()?->id;
        CompanyContext::set($company->id, $this->branch);
        app(\App\Core\Services\SettingsService::class)->set('beauty.enabled', true);
        $this->actingAs(User::query()->where('email', 'owner@abos.test')->firstOrFail());
        // ⓘ দুপুর ২টা, ঢাকা — দিনের সীমার কাছে নয়
        Carbon::setTestNow(Carbon::parse('2028-02-02 14:00', 'Asia/Dhaka'));
        CarbonImmutable::setTestNow(CarbonImmutable::parse('2028-02-02 14:00', 'Asia/Dhaka'));
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        CarbonImmutable::setTestNow();
        parent::tearDown();
    }

    /** ⓘ starts_at UTC-র দেয়ালঘড়িতে রাখা ([[FrontDeskController::day()]]) */
    private function booking(string $localTime, string $state): Appointment
    {
        $at = CarbonImmutable::parse('2028-02-02 '.$localTime, 'Asia/Dhaka')->utc();

        return Appointment::query()->forceCreate([
            'company_id' => CompanyContext::id(), 'branch_id' => $this->branch, 'channel' => 'desk', 'state' => $state,
            'customer_id' => Customer::acrossDealers()->where('company_id', CompanyContext::id())->value('id'),
            'starts_at' => $at->format('Y-m-d H:i:s'), 'ends_at' => $at->addHour()->format('Y-m-d H:i:s'),
        ]);
    }

    public function test_a_confirmed_booking_past_its_time_shows_late(): void
    {
        $late = $this->booking('12:00', BookingFlow::CONFIRMED);
        $soon = $this->booking('13:55', BookingFlow::CONFIRMED);

        $html = (string) $this->get(route('beauty.today'))->assertOk()->getContent();
        $row = fn (Appointment $a) => (string) substr($html, (int) strpos($html, 'data-today-booking="'.$a->id.'"'), 2500);

        $this->assertStringContainsString('data-today-late', $row($late), '⛔ দুই ঘণ্টা আগের বুকিং এখনো কেবল "নিশ্চিত"');
        $this->assertStringNotContainsString('data-today-late', $row($soon), '⛔ পাঁচ মিনিটের দেরিতেই লাল');
    }

    public function test_the_tip_staff_is_picked_from_the_list(): void
    {
        $booking = $this->booking('13:00', BookingFlow::IN_SERVICE);
        $pro = Professional::query()->create(['display_name' => 'Rima', 'engagement' => 'staff']);

        $this->get(route('beauty.checkout.booking', $booking->public_id))->assertOk()
            ->assertSee('name="tips[0][professional_id]"', false)->assertSee('Rima');
        $this->assertSame((int) $pro->id, (int) Professional::query()->where('display_name', 'Rima')->value('id'));
    }
}
