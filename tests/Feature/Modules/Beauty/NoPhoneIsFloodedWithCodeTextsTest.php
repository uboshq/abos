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
use Carbon\CarbonImmutable;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/**
 * ⛔ কোনো নম্বর কোডের SMS-এ ডোবে না — নিরাপত্তা নিরীক্ষা, ২৩ ডিসেম্বর ২০২৬ ([[PhoneCodeGate]])।
 *
 * সাইটের দরজাগুলো লগইন ছাড়াই নম্বরে কোড পাঠায়, আর সীমা ছিল কেবল IP ধরে: অনেক IP থেকে একই নম্বরে অগুনতি SMS যেত (খরচ আমাদের SMS-এর
 * টাকায়)। দাবি: প্রতি IP থেকে একবার করে চাইলেও এক নম্বরে এক দরজা থেকে ঘণ্টায় পাঁচটার বেশি কোড যায় না — নিজের পাতায় ঢোকার দরজা
 * চুপচাপ থামে (উত্তর একই), সময় ধরার দরজা বুক না করেই "অনেক কোড" বলে থামে; ⓘ বুক করেই নিজের পাতায় ঢোকা আটকায় না।
 */
final class NoPhoneIsFloodedWithCodeTextsTest extends TestCase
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
        $week = array_fill_keys(array_map('strval', range(0, 6)), [['08:00', '21:00']]);
        BranchProfile::query()->forceCreate(['company_id' => $company->id, 'branch_id' => $this->branch->id, 'brand_id' => $brand->id,
            'opens' => json_encode($week), 'booking_lead_min' => 60, 'booking_horizon_days' => 30, 'cancel_window_min' => 240]);
        $this->cut = Service::query()->forceCreate(['company_id' => $company->id, 'code' => 'CUT', 'name_en' => 'Hair cut', 'duration_min' => 30, 'price' => '1000', 'online_bookable' => true]);
        $this->day = CarbonImmutable::now('Asia/Dhaka')->addDays(2)->startOfDay();
        foreach (['Nadia', 'Rumi', 'Tania'] as $name) {
            $pro = Professional::query()->forceCreate(['company_id' => $company->id, 'display_name' => $name, 'home_branch_id' => $this->branch->id, 'online_visible' => true]);
            Shift::query()->forceCreate(['company_id' => $company->id, 'professional_id' => $pro->id, 'branch_id' => $this->branch->id,
                'date' => $this->day->toDateString(), 'start' => '09:00', 'end' => '20:00']);
        }
    }

    public function test_the_sign_in_door_sends_one_number_at_most_five_codes_an_hour_from_any_number_of_ips(): void
    {
        // ⓘ চেনা গ্রাহক — সময় ধরে কোডে পাকা
        $this->hold('01719800031', '10.0.0.1')->assertRedirect();
        $booking = Appointment::query()->latest('id')->firstOrFail();
        $body = (string) SmsOutbox::query()->where('source', 'beauty_booking_code')->where('source_id', $booking->id)->latest('id')->value('body');
        $this->assertSame(1, preg_match('/(\d{6})/', $body, $c));
        $this->withServerVariables(['REMOTE_ADDR' => '10.0.0.1'])
            ->post(route('beauty.public.book.prove', ['glow', $this->branch->public_id, $booking->public_id]), ['code' => $c[1]]);
        $this->assertSame('confirmed', $booking->fresh()?->state);
        $this->flushSession();

        // ⓘ বুক করেই নিজের পাতায় ঢোকা — আটকায় না
        foreach (range(1, 12) as $i) {
            $this->withServerVariables(['REMOTE_ADDR' => '10.1.0.'.$i])
                ->post(route('beauty.public.me.ask', 'glow'), ['phone' => '01719800031'])
                ->assertSessionHas('status', __('beauty::portal.code_sent'));
        }

        $this->assertSame(5, SmsOutbox::query()->where('source', 'beauty_portal_code')->count(),
            '⛔ বারোটা IP থেকে বারোবার চেয়ে এক নম্বরে পাঁচটার বেশি কোড গেল — SMS-এর বন্যা।');
    }

    public function test_the_booking_door_stops_before_it_books_once_a_number_had_five_codes(): void
    {
        foreach (range(1, 5) as $i) {
            $this->hold('01719800032', '10.2.0.'.$i)->assertRedirect()->assertSessionHasNoErrors();
        }
        $booked = Appointment::query()->count();

        $this->hold('01719800032', '10.2.0.99')->assertSessionHasErrors(['phone' => __('beauty::booking.refuse.too_many_codes')]);

        $this->assertSame($booked, Appointment::query()->count(), '⛔ কোড না পাঠিয়েও সময় ধরা হলো — সময়টা আটকে থাকল।');
        $this->assertSame(5, SmsOutbox::query()->where('source', 'beauty_booking_code')->count(),
            '⛔ ছয়টা IP থেকে এক নম্বরে ছয়টা কোড গেল — SMS-এর বন্যা।');

        // ⓘ অন্য নম্বর আগের মতোই
        $this->hold('01719800033', '10.2.0.100')->assertRedirect()->assertSessionHasNoErrors();
    }

    private function hold(string $phone, string $ip): TestResponse
    {
        $this->flushSession();
        $html = (string) $this->withServerVariables(['REMOTE_ADDR' => $ip])
            ->get(route('beauty.public.book.times', ['glow', $this->branch->public_id, 's' => [$this->cut->public_id], 'day' => $this->day->toDateString()]))
            ->assertOk()->getContent();
        $this->assertGreaterThan(0, (int) preg_match('/name="starts" value="([^"]+)"/', $html, $m), 'a free time is offered');

        return $this->withServerVariables(['REMOTE_ADDR' => $ip])->post(route('beauty.public.book.hold', ['glow', $this->branch->public_id]), [
            's' => [$this->cut->public_id], 'pro' => '', 'starts' => html_entity_decode($m[1]), 'name' => 'Sadia', 'phone' => $phone, 'policy' => '1',
        ]);
    }
}
