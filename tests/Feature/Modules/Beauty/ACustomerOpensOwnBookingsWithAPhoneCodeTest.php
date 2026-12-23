<?php

declare(strict_types=1);

namespace Tests\Feature\Modules\Beauty;

use App\Core\Services\SettingsService;
use App\Core\Support\CompanyContext;
use App\Models\Branch;
use App\Models\Company;
use App\Models\SmsOutbox;
use App\Modules\Beauty\Models\Appointment;
use App\Modules\Beauty\Models\BranchProfile;
use App\Modules\Beauty\Models\Brand;
use App\Modules\Beauty\Models\Professional;
use App\Modules\Beauty\Models\Service;
use App\Modules\Beauty\Models\Shift;
use App\Modules\Beauty\Services\Digital\CustomerPortal;
use Carbon\CarbonImmutable;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Beauty digital D4: the customer's own page - sign in by a phone code sent only to a known phone (same answer for an unknown
 * one), own bookings only (another's = 404), balances from the Prepaid engine, cancel and a new time only inside the branch's
 * cancel window; a new time goes through the engine in one transaction (old = rescheduled, new = confirmed, same customer).
 */
final class ACustomerOpensOwnBookingsWithAPhoneCodeTest extends TestCase
{
    use RefreshDatabase;

    private Branch $branch;

    private Service $cut;

    private CarbonImmutable $day;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DemoSeeder::class);
        $company = Company::query()->where('code', 'TDEPOT')->firstOrFail();
        $this->branch = Branch::query()->where('company_id', $company->id)->where('code', 'MMS')->firstOrFail();
        CompanyContext::set($company->id, $this->branch->id);
        app(SettingsService::class)->set('beauty.enabled', true);

        $brand = Brand::query()->forceCreate(['company_id' => $company->id, 'name_en' => 'Glow Studio', 'booking_slug' => 'glow', 'active' => true]);
        $week = array_fill_keys(array_map('strval', range(0, 6)), [['09:00', '18:00']]);
        BranchProfile::query()->forceCreate(['company_id' => $company->id, 'branch_id' => $this->branch->id, 'brand_id' => $brand->id,
            'opens' => json_encode($week), 'booking_lead_min' => 60, 'booking_horizon_days' => 30, 'cancel_window_min' => 240]);
        $this->cut = Service::query()->forceCreate(['company_id' => $company->id, 'code' => 'CUT', 'name_en' => 'Hair cut', 'duration_min' => 45, 'price' => '1000', 'online_bookable' => true]);
        $pro = Professional::query()->forceCreate(['company_id' => $company->id, 'display_name' => 'Nadia', 'home_branch_id' => $this->branch->id, 'online_visible' => true]);
        $this->day = CarbonImmutable::now('Asia/Dhaka')->addDays(2)->startOfDay();
        Shift::query()->forceCreate(['company_id' => $company->id, 'professional_id' => $pro->id, 'branch_id' => $this->branch->id,
            'date' => $this->day->toDateString(), 'start' => '10:00', 'end' => '15:00']);
    }

    public function test_a_code_only_to_a_known_phone_then_own_bookings_and_balances(): void
    {
        $mine = $this->book('01719800021');
        $theirs = $this->book('01719800022');
        $this->flushSession();

        $this->get(route('beauty.public.me', 'glow'))->assertRedirect(route('beauty.public.me.sign_in', 'glow'));

        // unknown phone: the same answer, no SMS
        $this->post(route('beauty.public.me.ask', 'glow'), ['phone' => '01719899999'])->assertSessionHas('status', __('beauty::portal.code_sent'));
        $this->assertSame(0, SmsOutbox::query()->where('source', 'beauty_portal_code')->count());

        // known phone in another format
        $this->post(route('beauty.public.me.ask', 'glow'), ['phone' => '+880 1719-800021'])->assertSessionHas('status', __('beauty::portal.code_sent'));
        $this->post(route('beauty.public.me.prove', 'glow'), ['code' => '000000'])->assertSessionHasErrors('code');
        $this->post(route('beauty.public.me.prove', 'glow'), ['code' => $this->portalCode()])->assertRedirect(route('beauty.public.me', 'glow'));

        $this->get(route('beauty.public.me', 'glow'))->assertOk()
            ->assertSee('data-my-booking="'.$mine->public_id.'"', false)
            ->assertDontSee('data-my-booking="'.$theirs->public_id.'"', false)
            ->assertSee('data-balances', false)->assertSee('data-gift-cards', false)->assertSee('data-points', false);

        // another customer's booking is not found
        $this->post(route('beauty.public.me.cancel', ['glow', $theirs->public_id]))->assertNotFound();
        $this->get(route('beauty.public.me.move', ['glow', $theirs->public_id]))->assertNotFound();
        $this->assertSame('confirmed', $theirs->fresh()?->state);

        // own booking: cancelled through the flow
        $this->post(route('beauty.public.me.cancel', ['glow', $mine->public_id]))->assertRedirect(route('beauty.public.me', 'glow'));
        $this->assertSame('cancelled', $mine->fresh()?->state);

        $this->post(route('beauty.public.me.sign_out', 'glow'))->assertRedirect();
        $this->get(route('beauty.public.me', 'glow'))->assertRedirect(route('beauty.public.me.sign_in', 'glow'));
    }

    /** ⛔ অতিথির পাতার অডিট (২৪ ডিসেম্বর ২০২৬): ছাঁচ মেলা কিন্তু অসম্ভব দিন (`?day=2026-13-45`) আগে Carbon-এ ৫০০ — এখন বুকিংয়ের দিনটাই */
    public function test_an_impossible_day_on_the_move_page_shows_the_booking_day_not_a_500(): void
    {
        $mine = $this->book('01719800023');

        $this->get(route('beauty.public.me.move', ['glow', $mine->public_id, 'day' => '2026-13-45']))->assertOk();
        $this->get(route('beauty.public.me.move', ['glow', $mine->public_id]).'?day[]=2026-12-30')->assertOk();
    }

    public function test_a_new_time_moves_the_booking_in_one_step_and_the_window_closes_changes(): void
    {
        $mine = $this->book('01719800023');
        // the proved booking already signed this browser in
        $html = (string) $this->get(route('beauty.public.me.move', ['glow', $mine->public_id, 'day' => $this->day->toDateString()]))->assertOk()->getContent();
        $this->assertGreaterThan(0, (int) preg_match_all('/name="starts" value="([^"]+)"/', $html, $m), 'free times offered');
        $to = html_entity_decode(end($m[1]));

        $this->post(route('beauty.public.me.move_to', ['glow', $mine->public_id]), ['starts' => $to])->assertRedirect(route('beauty.public.me', 'glow'));
        $this->assertSame('rescheduled', $mine->fresh()?->state);
        $new = Appointment::query()->where('customer_id', $mine->customer_id)->where('state', 'confirmed')->sole();
        $this->assertTrue(CarbonImmutable::parse((string) $new->getRawOriginal('starts_at'), 'UTC')->equalTo(CarbonImmutable::parse($to)));

        // too close to the time: no cancel, no new time
        BranchProfile::query()->where('branch_id', $this->branch->id)->update(['cancel_window_min' => 60 * 24 * 10]);
        $this->post(route('beauty.public.me.cancel', ['glow', $new->public_id]))->assertSessionHasErrors('booking');
        $this->get(route('beauty.public.me.move', ['glow', $new->public_id]))->assertNotFound();
        $this->get(route('beauty.public.me', 'glow'))->assertOk()->assertSee('data-window-closed', false);
        $this->assertSame('confirmed', $new->fresh()?->state);
    }

    public function test_five_wrong_codes_use_the_code_up_and_another_company_session_does_not_open(): void
    {
        $this->book('01719800024');
        $this->flushSession();
        $this->post(route('beauty.public.me.ask', 'glow'), ['phone' => '01719800024']);
        $code = $this->portalCode();
        foreach (range(1, CustomerPortal::CODE_TRIES) as $i) {
            $this->post(route('beauty.public.me.prove', 'glow'), ['code' => '00000'.$i])->assertSessionHasErrors('code');
        }
        $this->post(route('beauty.public.me.prove', 'glow'), ['code' => $code])->assertSessionHasErrors('code');

        $this->withSession([CustomerPortal::SESSION => ['company' => 999999, 'customer' => 1, 'at' => now()->getTimestamp()]]);
        $this->get(route('beauty.public.me', 'glow'))->assertRedirect(route('beauty.public.me.sign_in', 'glow'));
    }

    private function book(string $phone): Appointment
    {
        $this->flushSession();
        $html = (string) $this->get(route('beauty.public.book.times', ['glow', $this->branch->public_id, 's' => [$this->cut->public_id], 'day' => $this->day->toDateString()]))->assertOk()->getContent();
        $this->assertSame(1, preg_match('/name="starts" value="([^"]+)"/', $html, $m));
        $this->post(route('beauty.public.book.hold', ['glow', $this->branch->public_id]), [
            's' => [$this->cut->public_id], 'pro' => '', 'starts' => html_entity_decode($m[1]), 'name' => 'Sadia', 'phone' => $phone, 'policy' => '1',
        ])->assertRedirect();
        $booking = Appointment::query()->latest('id')->firstOrFail();
        $body = (string) SmsOutbox::query()->where('source', 'beauty_booking_code')->where('source_id', $booking->id)->latest('id')->value('body');
        $this->assertSame(1, preg_match('/(\d{6})/', $body, $c));
        $this->post(route('beauty.public.book.prove', ['glow', $this->branch->public_id, $booking->public_id]), ['code' => $c[1]]);

        $fresh = $booking->fresh() ?? $booking;
        $this->assertSame('confirmed', $fresh->state);

        return $fresh;
    }

    private function portalCode(): string
    {
        $body = (string) SmsOutbox::query()->where('source', 'beauty_portal_code')->latest('id')->value('body');
        $this->assertSame(1, preg_match('/(\d{6})/', $body, $m), 'the sign-in code SMS went out');

        return $m[1];
    }
}
