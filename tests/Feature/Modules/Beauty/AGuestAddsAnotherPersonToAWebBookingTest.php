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
use Carbon\CarbonImmutable;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/**
 * Beauty plan row 32: on the brand's booking page a guest adds another person (a name and one service). The one Core
 * engine places them - "together" at the same start with two different professionals (parallel, the desk group booking's
 * own placing), or "one after another". One booking, one phone code; each line carries whose it is. A half-filled row,
 * or "together" with two services for the booker, is refused and holds nothing.
 */
final class AGuestAddsAnotherPersonToAWebBookingTest extends TestCase
{
    use RefreshDatabase;

    private Branch $branch;

    private Service $cut;

    private Service $colour;

    private Professional $nadia;

    private Professional $rumi;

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
        $this->colour = Service::query()->forceCreate(['company_id' => $company->id, 'code' => 'CLR', 'name_en' => 'Colour', 'duration_min' => 60, 'price' => '2500', 'online_bookable' => true]);
        $this->nadia = Professional::query()->forceCreate(['company_id' => $company->id, 'display_name' => 'Nadia', 'home_branch_id' => $this->branch->id, 'online_visible' => true]);
        $this->rumi = Professional::query()->forceCreate(['company_id' => $company->id, 'display_name' => 'Rumi', 'home_branch_id' => $this->branch->id, 'online_visible' => true]);
        $this->day = CarbonImmutable::now('Asia/Dhaka')->addDays(2)->startOfDay();
        foreach ([$this->nadia, $this->rumi] as $pro) {
            Shift::query()->forceCreate(['company_id' => $company->id, 'professional_id' => $pro->id, 'branch_id' => $this->branch->id,
                'date' => $this->day->toDateString(), 'start' => '10:00', 'end' => '13:00']);
        }
    }

    public function test_the_branch_page_offers_to_add_people_without_a_script(): void
    {
        $html = (string) $this->get(route('beauty.public.book.branch', ['glow', $this->branch->public_id]))->assertOk()->getContent();

        $this->assertStringContainsString('data-group', $html);
        $this->assertStringContainsString('name="g[0][n]"', $html);
        $this->assertStringContainsString('name="g[0][s]"', $html);
        $this->assertStringContainsString('name="gm" value="together"', $html);
        $this->assertStringContainsString(e(__('beauty::booking.group.title')), $html);
    }

    public function test_together_puts_both_at_the_same_start_with_two_professionals_on_one_booking(): void
    {
        $guests = [['n' => 'Mitu', 's' => $this->colour->public_id]];
        $html = $this->times([$this->cut], $guests, 'together');
        $this->assertStringContainsString('data-guest', $html);
        $this->assertStringContainsString('data-group-mode="together"', $html);
        $this->assertStringContainsString('Mitu', $html);

        $this->hold([$this->cut], $guests, 'together', $this->firstStart($html))->assertRedirect();

        $booking = Appointment::query()->sole();
        $this->assertSame('together', $booking->group_mode);
        $this->assertSame('Sadia', $booking->group_name);
        $lines = AppointmentLine::query()->where('appointment_id', $booking->id)->orderBy('id')->get();
        $this->assertCount(2, $lines);
        $this->assertSame(['Sadia', 'Mitu'], $lines->pluck('guest_name')->all());
        $this->assertSame([(int) $this->cut->id, (int) $this->colour->id], $lines->pluck('service_id')->map(fn ($v) => (int) $v)->all());
        $this->assertSame((string) $lines[0]->getRawOriginal('starts_at'), (string) $lines[1]->getRawOriginal('starts_at'), 'together = the same start');
        $this->assertNotEquals($lines[0]->professional_id, $lines[1]->professional_id, 'two people at once need two professionals');
        $this->assertSame(1, \Illuminate\Support\Facades\DB::table('sms_outbox')->where('source', 'beauty_booking_code')->count(), 'one phone code for the whole booking');
    }

    public function test_one_after_another_places_the_second_person_when_the_first_ends(): void
    {
        $guests = [['n' => 'Mitu', 's' => $this->colour->public_id]];
        $html = $this->times([$this->cut], $guests, 'after');
        $this->assertStringContainsString('data-group-mode="after"', $html);

        $this->hold([$this->cut], $guests, 'after', $this->firstStart($html))->assertRedirect();

        $booking = Appointment::query()->sole();
        $this->assertSame('sequential', $booking->group_mode);
        $lines = AppointmentLine::query()->where('appointment_id', $booking->id)->orderBy('id')->get();
        $this->assertSame(['Sadia', 'Mitu'], $lines->pluck('guest_name')->all());
        $this->assertSame((string) $lines[0]->getRawOriginal('ends_at'), (string) $lines[1]->getRawOriginal('starts_at'), 'the second starts when the first ends');
    }

    public function test_together_needs_two_free_professionals_at_that_start(): void
    {
        Shift::query()->where('professional_id', $this->rumi->id)->delete();

        $html = $this->times([$this->cut], [['n' => 'Mitu', 's' => $this->colour->public_id]], 'together');
        $this->assertStringContainsString('data-no-times', $html, 'one professional on shift cannot serve two people at once');
        // one after another, the same one professional can
        $this->assertStringNotContainsString('data-no-times', $this->times([$this->cut], [['n' => 'Mitu', 's' => $this->colour->public_id]], 'after'));
    }

    public function test_a_half_filled_person_or_together_with_two_own_services_is_refused_and_holds_nothing(): void
    {
        $starts = $this->firstStart($this->times([$this->cut], [], 'after'));

        $this->hold([$this->cut], [['n' => 'Mitu', 's' => '']], 'after', $starts)->assertSessionHasErrors('g.0');
        $this->hold([$this->cut], [['n' => '', 's' => $this->colour->public_id]], 'after', $starts)->assertSessionHasErrors('g.0');
        $this->hold([$this->cut, $this->colour], [['n' => 'Mitu', 's' => $this->cut->public_id]], 'together', $starts)->assertSessionHasErrors('gm');
        $this->assertSame(0, Appointment::query()->count());

        // an empty row is simply no one (the details box sends its blank rows)
        $this->hold([$this->cut], [['n' => '', 's' => '']], 'together', $starts)->assertRedirect();
        $booking = Appointment::query()->sole();
        $this->assertNull($booking->group_mode, 'no one brought along = an ordinary booking');
        $this->assertSame(1, AppointmentLine::query()->where('appointment_id', $booking->id)->count());
    }

    /**
     * @param  list<Service>  $services
     * @param  list<array{n: string, s: string}>  $guests
     */
    private function times(array $services, array $guests, string $mode): string
    {
        return (string) $this->get(route('beauty.public.book.times', ['glow', $this->branch->public_id,
            's' => array_map(fn (Service $s) => $s->public_id, $services), 'g' => $guests, 'gm' => $mode, 'day' => $this->day->toDateString()]))->assertOk()->getContent();
    }

    private function firstStart(string $html): string
    {
        $this->assertSame(1, preg_match('/name="starts" value="([^"]+)"/', $html, $m), 'no free time offered');

        return html_entity_decode($m[1]);
    }

    /**
     * @param  list<Service>  $services
     * @param  list<array{n: string, s: string}>  $guests
     */
    private function hold(array $services, array $guests, string $mode, string $starts): TestResponse
    {
        return $this->post(route('beauty.public.book.hold', ['glow', $this->branch->public_id]), [
            's' => array_map(fn (Service $s) => $s->public_id, $services), 'pro' => '', 'starts' => $starts, 'name' => 'Sadia', 'phone' => '01719800011',
            'policy' => '1', 'g' => $guests, 'gm' => $mode,
        ]);
    }
}
