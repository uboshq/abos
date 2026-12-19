<?php

declare(strict_types=1);

namespace Tests\Feature\Modules\Beauty;

use App\Core\Services\SettingsService;
use App\Core\Support\CompanyContext;
use App\Models\Branch;
use App\Models\Company;
use App\Models\User;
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
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/**
 * Beauty plan row 51: a branch keeps regular off-peak hours (weekdays, from-until in its own time, a percent). Online
 * those starts are tagged and held at the lower price, the same way as the row 74 last-minute price; when a start is both,
 * the bigger percent is given - never the two added. The desk edits the rules; a half-filled rule is refused.
 */
final class AQuietHourIsCheaperOnlineAndTheBiggerOfferWinsTest extends TestCase
{
    use RefreshDatabase;

    private Branch $branch;

    private BranchProfile $profile;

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
        $this->profile = BranchProfile::query()->forceCreate(['company_id' => $company->id, 'branch_id' => $this->branch->id, 'brand_id' => $brand->id,
            'opens' => json_encode($week), 'booking_lead_min' => 30, 'booking_horizon_days' => 30, 'timezone' => 'Asia/Dhaka']);
        $this->cut = Service::query()->forceCreate(['company_id' => $company->id, 'code' => 'CUT', 'name_en' => 'Hair cut', 'duration_min' => 45, 'price' => '1000', 'online_bookable' => true]);
        $pro = Professional::query()->forceCreate(['company_id' => $company->id, 'display_name' => 'Nadia', 'home_branch_id' => $this->branch->id, 'online_visible' => true]);
        Shift::query()->forceCreate(['company_id' => $company->id, 'professional_id' => $pro->id, 'branch_id' => $this->branch->id,
            'date' => $this->day->toDateString(), 'start' => '10:00', 'end' => '16:00']);
    }

    public function test_the_quiet_hours_of_that_weekday_are_tagged_and_held_at_the_off_peak_price(): void
    {
        // another weekday's rule gives nothing today
        $this->rules([['days' => [($this->day->dayOfWeek + 1) % 7], 'from' => '14:00', 'to' => '15:00', 'percent' => '15']]);
        $this->assertStringNotContainsString('data-off-peak', $this->times());

        $this->rules([['days' => [$this->day->dayOfWeek], 'from' => '14:00', 'to' => '15:00', 'percent' => '15']]);
        $html = $this->times();
        $this->assertStringContainsString('data-off-peak-note', $html);
        [$tagged, $plain] = $this->tagged($html, 'data-off-peak');
        $this->assertContains('14:00', $tagged);
        $this->assertContains('14:45', $tagged, 'until is not included, 14:45 still is');
        $this->assertContains('15:00', $plain);
        $this->assertContains('10:00', $plain);
        $this->assertStringNotContainsString('data-last-minute', $html, 'no last-minute price is set');

        $this->hold('14:00')->assertRedirect();
        $booking = Appointment::query()->sole();
        $this->assertSame(LastMinuteOffers::OFF_PEAK, $booking->offer_kind);
        $this->assertSame(0, bccomp('15', (string) $booking->last_minute_percent, 2));
        $this->assertSame(0, bccomp('850', (string) AppointmentLine::query()->where('appointment_id', $booking->id)->value('price'), 2));
        $this->assertNull(app(LastMinuteOffers::class)->apply($booking), 'never lowered twice');
        $this->get(route('beauty.public.book.booking', ['glow', $this->branch->public_id, $booking->public_id]))->assertOk()->assertSee('data-off-peak-given', false);
    }

    public function test_when_both_offers_cover_a_start_the_bigger_percent_is_given_never_the_sum(): void
    {
        app(SettingsService::class)->set('beauty.last_minute_percent', '20');
        app(SettingsService::class)->set('beauty.last_minute_hours', 3);

        // off-peak 30 beats last-minute 20 at 10:00
        $this->rules([['days' => [$this->day->dayOfWeek], 'from' => '10:00', 'to' => '12:00', 'percent' => '30']]);
        [$offPeak] = $this->tagged($this->times(), 'data-off-peak');
        $this->assertContains('10:00', $offPeak);
        $this->hold('10:00')->assertRedirect();
        $first = Appointment::query()->sole();
        $this->assertSame(LastMinuteOffers::OFF_PEAK, $first->offer_kind);
        $this->assertSame(0, bccomp('700', (string) AppointmentLine::query()->where('appointment_id', $first->id)->value('price'), 2));

        // off-peak 10 loses to last-minute 20 at 11:00: 20 off, not 30
        $this->rules([['days' => [$this->day->dayOfWeek], 'from' => '10:00', 'to' => '12:00', 'percent' => '10']]);
        [$lastMinute] = $this->tagged($this->times(), 'data-last-minute');
        $this->assertContains('11:00', $lastMinute);
        $this->flushSession();
        $this->hold('11:00')->assertRedirect();
        $second = Appointment::query()->latest('id')->firstOrFail();
        $this->assertSame(LastMinuteOffers::LAST_MINUTE, $second->offer_kind);
        $this->assertSame(0, bccomp('20', (string) $second->last_minute_percent, 2));
        $this->assertSame(0, bccomp('800', (string) AppointmentLine::query()->where('appointment_id', $second->id)->value('price'), 2));
    }

    public function test_a_rule_that_is_not_whole_is_never_read_into_a_price(): void
    {
        $this->rules([
            ['days' => [$this->day->dayOfWeek], 'from' => '15:00', 'to' => '14:00', 'percent' => '15'],
            ['days' => [], 'from' => '10:00', 'to' => '16:00', 'percent' => '15'],
            ['days' => [$this->day->dayOfWeek], 'from' => '10:00', 'to' => '16:00', 'percent' => 'abc'],
            ['days' => [$this->day->dayOfWeek], 'from' => '10:00', 'to' => '16:00', 'percent' => '150'],
        ]);
        $rules = LastMinuteOffers::rules($this->profile->fresh());
        $this->assertCount(1, $rules, 'only the whole rule is kept');
        $this->assertSame(LastMinuteOffers::MAX_PERCENT, $rules[0]['percent'], 'clamped to the most allowed');
    }

    public function test_the_desk_keeps_the_rules_and_refuses_a_half_filled_one(): void
    {
        $this->actingAs(User::query()->where('email', 'owner@abos.test')->firstOrFail());
        $this->get(route('beauty.off_peak', ['branch' => $this->branch->public_id]))->assertOk()->assertSee('data-off-peak-form', false);

        $url = route('beauty.off_peak.update', $this->branch->public_id);
        $this->put($url, ['rule' => [['days' => [1, 2], 'from' => '10:00', 'to' => '', 'percent' => '15']]])->assertSessionHasErrors('rule.0');
        $this->put($url, ['rule' => [['days' => [1], 'from' => '12:00', 'to' => '11:00', 'percent' => '15']]])->assertSessionHasErrors('rule.0');
        $this->put($url, ['rule' => [['days' => [1], 'from' => '10:00', 'to' => '11:00', 'percent' => '95']]])->assertSessionHasErrors('rule.0.percent');
        $this->assertNull($this->profile->fresh()->getRawOriginal('off_peak'), 'nothing kept from a refused rule');

        $this->put($url, ['rule' => [
            ['days' => [3, 1], 'from' => '10:00', 'to' => '12:30', 'percent' => '12.5'],
            ['days' => [], 'from' => '', 'to' => '', 'percent' => ''],
        ]])->assertRedirect(route('beauty.off_peak', ['branch' => $this->branch->public_id]));
        $this->assertSame([['days' => [1, 3], 'from' => '10:00', 'to' => '12:30', 'percent' => '12.50']], LastMinuteOffers::rules($this->profile->fresh()));

        // all rows empty = no off-peak
        $this->put($url, ['rule' => [['days' => [], 'from' => '', 'to' => '', 'percent' => '']]])->assertRedirect();
        $this->assertSame([], LastMinuteOffers::rules($this->profile->fresh()));
    }

    /** @param  list<array<string, mixed>>  $rules */
    private function rules(array $rules): void
    {
        $this->profile->forceFill(['off_peak' => json_encode($rules)])->save();
    }

    /** @return array{0: list<string>, 1: list<string>} the local start times with this tag, and the rest */
    private function tagged(string $html, string $attribute): array
    {
        $tagged = [];
        $plain = [];
        foreach (array_slice(explode('data-start>', $html), 1) as $chunk) {
            $label = (string) strstr($chunk, '</label>', true);
            $this->assertSame(1, preg_match('/\b(\d\d:\d\d)\b/', (string) preg_replace('/<input[^>]*>/', '', $label), $t));
            str_contains($label, $attribute) ? $tagged[] = $t[1] : $plain[] = $t[1];
        }

        return [$tagged, $plain];
    }

    private function times(): string
    {
        return (string) $this->get(route('beauty.public.book.times', ['glow', $this->branch->public_id, 's' => [$this->cut->public_id], 'day' => $this->day->toDateString()]))
            ->assertOk()->getContent();
    }

    private function hold(string $local): TestResponse
    {
        $starts = CarbonImmutable::parse($this->day->toDateString().' '.$local, 'Asia/Dhaka')->utc()->toIso8601String();

        return $this->post(route('beauty.public.book.hold', ['glow', $this->branch->public_id]), [
            's' => [$this->cut->public_id], 'pro' => '', 'starts' => $starts, 'name' => 'Sadia', 'phone' => '0171980004'.random_int(0, 9), 'policy' => '1',
        ]);
    }
}
