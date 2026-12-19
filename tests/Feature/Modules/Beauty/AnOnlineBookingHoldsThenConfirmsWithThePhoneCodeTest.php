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
use App\Modules\Customer\Models\Customer;
use Carbon\CarbonImmutable;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Beauty digital D2: times come from the one Core engine; "hold" books a requested appointment with no customer; the phone
 * code (only at the last step) makes or finds the one company customer and confirms; a clinical service stays a request;
 * a taken time is refused; another browser cannot open the booking; wrong codes run out.
 */
final class AnOnlineBookingHoldsThenConfirmsWithThePhoneCodeTest extends TestCase
{
    use RefreshDatabase;

    private Branch $branch;

    private Service $cut;

    private Service $laser;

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
            'opens' => json_encode($week), 'booking_lead_min' => 60, 'booking_horizon_days' => 30]);

        $this->cut = Service::query()->forceCreate(['company_id' => $company->id, 'code' => 'CUT', 'name_en' => 'Hair cut', 'duration_min' => 45, 'price' => '1000', 'online_bookable' => true]);
        $this->laser = Service::query()->forceCreate(['company_id' => $company->id, 'code' => 'LSR', 'name_en' => 'Laser session', 'duration_min' => 30, 'price' => '5000', 'online_bookable' => true, 'clinical' => true]);

        $pro = Professional::query()->forceCreate(['company_id' => $company->id, 'display_name' => 'Nadia', 'home_branch_id' => $this->branch->id, 'online_visible' => true]);
        $this->day = CarbonImmutable::now('Asia/Dhaka')->addDays(2)->startOfDay();
        Shift::query()->forceCreate(['company_id' => $company->id, 'professional_id' => $pro->id, 'branch_id' => $this->branch->id,
            'date' => $this->day->toDateString(), 'start' => '10:00', 'end' => '13:00']);
    }

    public function test_hold_then_the_code_confirms_and_makes_one_customer(): void
    {
        $times = $this->times([$this->cut]);
        $this->assertStringContainsString('data-start', $times);
        $starts = $this->firstStart($times);
        $this->assertSame('10:00', CarbonImmutable::parse($starts)->setTimezone('Asia/Dhaka')->format('H:i'), 'the shift starts the day');

        $this->hold([$this->cut], $starts, '01719800001')->assertRedirect();
        $booking = Appointment::query()->sole();
        $this->assertSame('requested', $booking->state);
        $this->assertNull($booking->customer_id, 'no customer before the code');
        $this->assertSame('web', $booking->channel);

        $page = route('beauty.public.book.booking', ['glow', $this->branch->public_id, $booking->public_id]);
        $this->get($page)->assertOk()->assertSee('name="code"', false);

        // another taker of the same time is refused while it is held
        $this->flushSession();
        $this->hold([$this->cut], $starts, '01719800002')->assertSessionHasErrors('starts');
        $this->get($page)->assertNotFound();

        $this->withSession([\App\Modules\Beauty\Http\Controllers\Digital\BookingPageController::MINE => [(string) $booking->public_id]]);
        $this->post($page, ['code' => '000000'])->assertSessionHasErrors('code');
        $this->post($page, ['code' => $this->code($booking)])->assertRedirect($page);

        $booking->refresh();
        $this->assertSame('confirmed', $booking->state);
        $customer = Customer::query()->findOrFail($booking->customer_id);
        $this->assertStringEndsWith('719800001', (string) $customer->phone);
        $this->get($page)->assertOk()->assertSee('data-confirmed', false);

        // the same phone again finds the same customer (one per company)
        $second = $this->firstStart($this->times([$this->cut]));
        $this->hold([$this->cut], $second, '+880 1719-800001')->assertRedirect();
        $next = Appointment::query()->latest('id')->firstOrFail();
        $this->post(route('beauty.public.book.booking', ['glow', $this->branch->public_id, $next->public_id]), ['code' => $this->code($next)]);
        $this->assertSame((int) $customer->id, (int) $next->fresh()?->customer_id);
        $this->assertSame(1, Customer::query()->where('phone', 'like', '%719800001')->count());
    }

    public function test_a_clinical_service_stays_a_request_and_wrong_codes_run_out(): void
    {
        $starts = $this->firstStart($this->times([$this->laser]));
        $this->hold([$this->laser], $starts, '01719800003')->assertRedirect();
        $booking = Appointment::query()->sole();
        $page = route('beauty.public.book.booking', ['glow', $this->branch->public_id, $booking->public_id]);

        $this->post($page, ['code' => $this->code($booking)])->assertRedirect($page);
        $this->assertSame('requested', $booking->fresh()?->state, 'clinical = request only');
        $this->assertNotNull($booking->fresh()?->customer_id);
        $this->get($page)->assertOk()->assertSee('data-requested', false);

        $other = $this->firstStart($this->times([$this->cut]));
        $this->hold([$this->cut], $other, '01719800004')->assertRedirect();
        $held = Appointment::query()->latest('id')->firstOrFail();
        $heldPage = route('beauty.public.book.booking', ['glow', $this->branch->public_id, $held->public_id]);
        foreach (range(1, 5) as $i) {
            $this->post($heldPage, ['code' => '11111'.$i])->assertSessionHasErrors('code');
        }
        $this->post($heldPage, ['code' => $this->code($held)])->assertSessionHasErrors('code');
        $this->assertSame('requested', $held->fresh()?->state);
        $this->assertNull($held->fresh()?->customer_id);
    }

    public function test_a_day_past_the_horizon_or_a_service_not_sold_online_shows_no_time(): void
    {
        $far = CarbonImmutable::now('Asia/Dhaka')->addDays(40)->toDateString();
        $this->get(route('beauty.public.book.times', ['glow', $this->branch->public_id, 's' => [$this->cut->public_id], 'day' => $far]))
            ->assertOk()->assertSee('data-no-times', false);

        $this->cut->forceFill(['online_bookable' => false])->save();
        $this->get(route('beauty.public.book.times', ['glow', $this->branch->public_id, 's' => [$this->cut->public_id]]))->assertNotFound();
    }

    /** @param list<Service> $services */
    private function times(array $services): string
    {
        return (string) $this->get(route('beauty.public.book.times', ['glow', $this->branch->public_id,
            's' => array_map(fn (Service $s) => $s->public_id, $services), 'day' => $this->day->toDateString()]))->assertOk()->getContent();
    }

    private function firstStart(string $html): string
    {
        $this->assertSame(1, preg_match('/name="starts" value="([^"]+)"/', $html, $m), 'no free time offered');

        return html_entity_decode($m[1]);
    }

    /** @param list<Service> $services */
    private function hold(array $services, string $starts, string $phone): \Illuminate\Testing\TestResponse
    {
        return $this->post(route('beauty.public.book.hold', ['glow', $this->branch->public_id]), [
            's' => array_map(fn (Service $s) => $s->public_id, $services), 'pro' => '', 'starts' => $starts, 'name' => 'Sadia', 'phone' => $phone, 'policy' => '1',
        ]);
    }

    private function code(Appointment $booking): string
    {
        $body = (string) SmsOutbox::query()->where('source', 'beauty_booking_code')->where('source_id', $booking->id)->latest('id')->value('body');
        $this->assertSame(1, preg_match('/(\d{6})/', $body, $m), 'the code SMS went out');

        return $m[1];
    }
}
