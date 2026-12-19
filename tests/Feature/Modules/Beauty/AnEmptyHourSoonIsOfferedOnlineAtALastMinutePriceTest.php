<?php

declare(strict_types=1);

namespace Tests\Feature\Modules\Beauty;

use App\Core\Services\SettingsService;
use App\Core\Support\CompanyContext;
use App\Models\Branch;
use App\Models\Company;
use App\Modules\Beauty\Models\Appointment;
use App\Modules\Beauty\Models\AppointmentLine;
use App\Modules\Beauty\Models\BranchProfile;
use App\Modules\Beauty\Models\Brand;
use App\Modules\Beauty\Models\Professional;
use App\Modules\Beauty\Models\Service;
use App\Modules\Beauty\Models\Shift;
use App\Modules\Beauty\Services\Digital\LastMinuteOffers;
use Carbon\CarbonImmutable;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Beauty plan row 74: off by default; when on, the free times within the last-minute hours are tagged on the times page and
 * a hold there carries the lower price on its lines (once - the same hold asked again is not lowered twice) and keeps the
 * percent on the booking; a later time keeps the full price.
 */
final class AnEmptyHourSoonIsOfferedOnlineAtALastMinutePriceTest extends TestCase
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

        $this->day = CarbonImmutable::now('Asia/Dhaka')->addDay()->startOfDay();
        $this->travelTo($this->day->setTime(9, 0));

        $brand = Brand::query()->forceCreate(['company_id' => $company->id, 'name_en' => 'Glow Studio', 'booking_slug' => 'glow', 'active' => true]);
        $week = array_fill_keys(array_map('strval', range(0, 6)), [['09:00', '18:00']]);
        BranchProfile::query()->forceCreate(['company_id' => $company->id, 'branch_id' => $this->branch->id, 'brand_id' => $brand->id,
            'opens' => json_encode($week), 'booking_lead_min' => 30, 'booking_horizon_days' => 30]);
        $this->cut = Service::query()->forceCreate(['company_id' => $company->id, 'code' => 'CUT', 'name_en' => 'Hair cut', 'duration_min' => 45, 'price' => '1000', 'online_bookable' => true]);
        $pro = Professional::query()->forceCreate(['company_id' => $company->id, 'display_name' => 'Nadia', 'home_branch_id' => $this->branch->id, 'online_visible' => true]);
        Shift::query()->forceCreate(['company_id' => $company->id, 'professional_id' => $pro->id, 'branch_id' => $this->branch->id,
            'date' => $this->day->toDateString(), 'start' => '10:00', 'end' => '16:00']);
    }

    public function test_off_by_default_nothing_is_tagged_and_the_price_is_full(): void
    {
        $this->assertStringNotContainsString('data-last-minute', $this->times());
        $this->hold('10:00')->assertRedirect();
        $this->assertSame(0, bccomp('1000', (string) AppointmentLine::query()->sole()->price, 2));
        $this->assertNull(Appointment::query()->sole()->last_minute_percent);
    }

    public function test_a_soon_time_is_tagged_and_held_at_the_lower_price_once_and_a_later_one_is_not(): void
    {
        app(SettingsService::class)->set('beauty.last_minute_percent', '20');
        app(SettingsService::class)->set('beauty.last_minute_hours', 3);

        $html = $this->times();
        $this->assertStringContainsString('data-last-minute-note', $html);
        $tagged = [];
        $plain = [];
        foreach (array_slice(explode('data-start>', $html), 1) as $chunk) {
            $label = strstr($chunk, '</label>', true);
            $this->assertSame(1, preg_match('/\b(\d\d:\d\d)\b/', (string) preg_replace('/<input[^>]*>/', '', (string) $label), $t));
            str_contains((string) $label, 'data-last-minute') ? $tagged[] = $t[1] : $plain[] = $t[1];
        }
        $this->assertContains('10:00', $tagged);
        $this->assertContains('12:00', $tagged, 'now 09:00 + 3 h, the edge included');
        $this->assertContains('14:00', $plain);
        foreach ($tagged as $t) {
            $this->assertLessThanOrEqual('12:00', $t, 'only starts up to now + 3 h are tagged');
        }

        $this->hold('10:00')->assertRedirect();
        $soon = Appointment::query()->sole();
        $this->assertSame(0, bccomp('20', (string) $soon->last_minute_percent, 2));
        $this->assertSame(0, bccomp('800', (string) AppointmentLine::query()->where('appointment_id', $soon->id)->value('price'), 2));
        $this->assertNull(app(LastMinuteOffers::class)->apply($soon), 'never lowered twice');
        $this->assertSame(0, bccomp('800', (string) AppointmentLine::query()->where('appointment_id', $soon->id)->value('price'), 2));
        $this->get(route('beauty.public.book.booking', ['glow', $this->branch->public_id, $soon->public_id]))->assertOk()->assertSee('data-last-minute-given', false);

        $this->flushSession();
        $this->hold('14:00')->assertRedirect();
        $later = Appointment::query()->latest('id')->firstOrFail();
        $this->assertNull($later->last_minute_percent);
        $this->assertSame(0, bccomp('1000', (string) AppointmentLine::query()->where('appointment_id', $later->id)->value('price'), 2));
    }

    public function test_the_percent_is_clamped_and_the_rounding_is_to_the_paisa(): void
    {
        app(SettingsService::class)->set('beauty.last_minute_percent', '150');
        $this->assertSame(LastMinuteOffers::MAX_PERCENT, app(LastMinuteOffers::class)->percent());
        app(SettingsService::class)->set('beauty.last_minute_percent', '12.5');
        $this->assertSame('874.13', app(LastMinuteOffers::class)->lower('999'));
        app(SettingsService::class)->set('beauty.last_minute_percent', 'abc');
        $this->assertSame('0', app(LastMinuteOffers::class)->percent());
        $this->assertNull(app(LastMinuteOffers::class)->until());
    }

    private function times(): string
    {
        return (string) $this->get(route('beauty.public.book.times', ['glow', $this->branch->public_id, 's' => [$this->cut->public_id], 'day' => $this->day->toDateString()]))
            ->assertOk()->getContent();
    }

    private function hold(string $local): \Illuminate\Testing\TestResponse
    {
        $starts = CarbonImmutable::parse($this->day->toDateString().' '.$local, 'Asia/Dhaka')->utc()->toIso8601String();

        return $this->post(route('beauty.public.book.hold', ['glow', $this->branch->public_id]), [
            's' => [$this->cut->public_id], 'pro' => '', 'starts' => $starts, 'name' => 'Sadia', 'phone' => '0171980004'.random_int(0, 9), 'policy' => '1',
        ]);
    }
}
