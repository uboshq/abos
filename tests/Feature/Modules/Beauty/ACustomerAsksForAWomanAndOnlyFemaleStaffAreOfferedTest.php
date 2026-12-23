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
 * Beauty plan row 30: "a woman only" on the booking page offers the free times of the branch's female professionals
 * together (each from the one Core engine), never a time only a man or an unmarked professional has; the hold books the
 * woman free at that start. The choice is shown only when the branch has an online female professional.
 */
final class ACustomerAsksForAWomanAndOnlyFemaleStaffAreOfferedTest extends TestCase
{
    use RefreshDatabase;

    private Company $company;

    private Branch $branch;

    private Service $cut;

    private Professional $nadia;

    private Professional $lima;

    private CarbonImmutable $day;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DemoSeeder::class);
        $this->company = Company::query()->where('code', 'TDEPOT')->firstOrFail();
        $this->branch = Branch::query()->where('company_id', $this->company->id)->where('code', 'MMS')->firstOrFail();
        CompanyContext::set($this->company->id, $this->branch->id);
        app(SettingsService::class)->set('beauty.enabled', true);

        $brand = Brand::query()->forceCreate(['company_id' => $this->company->id, 'name_en' => 'Glow Studio', 'booking_slug' => 'glow', 'active' => true]);
        $week = array_fill_keys(array_map('strval', range(0, 6)), [['09:00', '18:00']]);
        BranchProfile::query()->forceCreate(['company_id' => $this->company->id, 'branch_id' => $this->branch->id, 'brand_id' => $brand->id,
            'opens' => json_encode($week), 'booking_lead_min' => 60, 'booking_horizon_days' => 30]);
        $this->cut = Service::query()->forceCreate(['company_id' => $this->company->id, 'code' => 'CUT', 'name_en' => 'Hair cut', 'duration_min' => 45, 'price' => '1000', 'online_bookable' => true]);
        $this->day = CarbonImmutable::now('Asia/Dhaka')->addDays(2)->startOfDay();

        $this->nadia = $this->pro('Nadia', 'female', '10:00', '11:00');
        $this->pro('Rahim', 'male', '11:00', '12:00');
        $this->pro('Sumi', null, '11:00', '12:00');
        $this->lima = $this->pro('Lima', 'female', '12:00', '13:00');
    }

    public function test_only_the_women_s_times_are_offered_and_the_hold_books_the_woman_free_then(): void
    {
        $this->get(route('beauty.public.book.branch', ['glow', $this->branch->public_id]))->assertOk()->assertSee('data-pro="women"', false);

        $html = (string) $this->get(route('beauty.public.book.times', ['glow', $this->branch->public_id,
            's' => [$this->cut->public_id], 'pro' => 'women', 'day' => $this->day->toDateString()]))->assertOk()->getContent();
        $this->assertStringContainsString(e(__('beauty::booking.any_woman')), $html);
        $this->assertStringContainsString('name="pro" value="women"', $html, 'the choice rides into the hold');
        preg_match_all('/name="starts" value="([^"]+)"/', $html, $m);
        $local = array_map(fn ($s) => CarbonImmutable::parse(html_entity_decode($s))->setTimezone('Asia/Dhaka')->format('H:i'), $m[1]);
        $this->assertContains('10:00', $local, 'Nadia');
        $this->assertContains('12:00', $local, 'Lima');
        foreach ($local as $t) {
            $this->assertFalse($t >= '11:00' && $t < '12:00', 'a time only Rahim or Sumi has is not offered to "a woman only": '.$t);
        }

        // a start only the men's side has is refused; Lima's start books Lima
        $eleven = CarbonImmutable::parse($this->day->toDateString().' 11:00', 'Asia/Dhaka')->utc()->toIso8601String();
        $this->hold('women', $eleven)->assertSessionHasErrors('starts');
        $this->assertSame(0, Appointment::query()->count());

        $noon = CarbonImmutable::parse($this->day->toDateString().' 12:00', 'Asia/Dhaka')->utc()->toIso8601String();
        $this->hold('women', $noon)->assertRedirect();
        $booking = Appointment::query()->sole();
        $this->assertSame((int) $this->lima->id, (int) AppointmentLine::query()->where('appointment_id', $booking->id)->value('professional_id'));
    }

    /** ⛔ অতিথির পাতার অডিট (২৪ ডিসেম্বর ২০২৬): খোলা বুকিং পাতায় ছাঁচ মেলা কিন্তু অসম্ভব দিন (`?day=2026-13-45`) আগে Carbon-এ ৫০০ — এখন প্রথম খোলা দিন */
    public function test_an_impossible_day_on_the_open_booking_page_shows_the_first_day_not_a_500(): void
    {
        $this->get(route('beauty.public.book.times', ['glow', $this->branch->public_id,
            's' => [$this->cut->public_id], 'day' => '2026-13-45']))->assertOk();
        $this->get(route('beauty.public.book.times', ['glow', $this->branch->public_id,
            's' => [$this->cut->public_id], 'day' => '2026-02-30']))->assertOk();
    }

    public function test_no_female_professional_no_choice_and_a_bad_pro_value_is_refused(): void
    {
        Professional::query()->whereIn('id', [$this->nadia->id, $this->lima->id])->update(['gender' => 'male']);
        $this->get(route('beauty.public.book.branch', ['glow', $this->branch->public_id]))->assertOk()->assertDontSee('data-pro="women"', false);

        $noon = CarbonImmutable::parse($this->day->toDateString().' 12:00', 'Asia/Dhaka')->utc()->toIso8601String();
        $this->hold('women', $noon)->assertSessionHasErrors('starts');
        $this->hold('men', $noon)->assertSessionHasErrors('pro');
        $this->assertSame(0, Appointment::query()->count());
    }

    private function pro(string $name, ?string $gender, string $start, string $end): Professional
    {
        $p = Professional::query()->forceCreate(['company_id' => $this->company->id, 'display_name' => $name, 'gender' => $gender, 'home_branch_id' => $this->branch->id, 'online_visible' => true]);
        Shift::query()->forceCreate(['company_id' => $this->company->id, 'professional_id' => $p->id, 'branch_id' => $this->branch->id,
            'date' => $this->day->toDateString(), 'start' => $start, 'end' => $end]);

        return $p;
    }

    private function hold(string $pro, string $starts): TestResponse
    {
        return $this->post(route('beauty.public.book.hold', ['glow', $this->branch->public_id]), [
            's' => [$this->cut->public_id], 'pro' => $pro, 'starts' => $starts, 'name' => 'Sadia', 'phone' => '01719800021', 'policy' => '1',
        ]);
    }
}
