<?php

declare(strict_types=1);

namespace Tests\Feature\Modules\Beauty;

use App\Core\Engines\Booking\BookingEngine;
use App\Core\Engines\Booking\BookingFlow;
use App\Core\Engines\Booking\BookingRequest;
use App\Core\Engines\Booking\SlotTaken;
use App\Core\Engines\Pricing\PricingEngine;
use App\Core\Support\CompanyContext;
use App\Models\Company;
use App\Models\User;
use App\Modules\Beauty\Models\Professional;
use App\Modules\Beauty\Models\Resource;
use App\Modules\Beauty\Models\ResourceType;
use App\Modules\Beauty\Models\Service;
use App\Modules\Beauty\Models\Skill;
use Carbon\CarbonImmutable;
use Database\Seeders\DemoSeeder;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * ⭐ বুকিং ইঞ্জিন (Core) — দ্বৈত বুকিংয়ের দেয়াল, দক্ষতা আর রুমের দেয়াল, রং বসার সময়, একই চাবি দুবার, বাতিলে ঘর ছাড়া,
 * আর দাম ইঞ্জিনের "সবচেয়ে নির্দিষ্টটা জেতে" (নকশার অংশ ৩; মালিক, ১৯ ডিসেম্বর ২০২৬: "ইঞ্জিন দিয়ে চালাও সব কিছু")।
 */
class TwoReceptionistsGaveTheSameChairTest extends TestCase
{
    use RefreshDatabase;

    private int $companyId;

    private int $branchId;

    private CarbonImmutable $day;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DemoSeeder::class);

        $company = Company::query()->where('code', 'TDEPOT')->firstOrFail();
        $this->companyId = (int) $company->id;
        $this->branchId = (int) $company->defaultBranch()->id;
        CompanyContext::set($this->companyId, $this->branchId);
        $this->actingAs(User::query()->where('email', 'owner@abos.test')->firstOrFail());

        // ⓘ শাখা রোজ সকাল ১০টা থেকে রাত ৮টা (ঢাকা = UTC+৬ → ০৪:০০–১৪:০০ UTC)
        $opens = array_fill_keys(['0', '1', '2', '3', '4', '5', '6'], [['10:00', '20:00']]);
        DB::table('bw_branch_profiles')->insert([
            'company_id' => $this->companyId, 'branch_id' => $this->branchId, 'timezone' => 'Asia/Dhaka', 'currency' => 'BDT',
            'opens' => json_encode($opens), 'public_id' => (string) \Illuminate\Support\Str::uuid7(), 'created_at' => now(), 'updated_at' => now(),
        ]);
        $this->day = CarbonImmutable::parse('2028-03-06', 'UTC');
    }

    private function pro(string $name, array $skills = [], string $from = '10:00', string $to = '20:00', array $breaks = []): Professional
    {
        $pro = Professional::query()->create(['display_name' => $name, 'home_branch_id' => $this->branchId]);
        foreach ($skills as $skillId => $level) {
            DB::table('bw_professional_skills')->insert(['company_id' => $this->companyId, 'professional_id' => $pro->id, 'skill_id' => $skillId,
                'level' => $level, 'public_id' => (string) \Illuminate\Support\Str::uuid7(), 'created_at' => now(), 'updated_at' => now()]);
        }
        DB::table('bw_shifts')->insert(['company_id' => $this->companyId, 'professional_id' => $pro->id, 'branch_id' => $this->branchId,
            'date' => '2028-03-06', 'start' => $from, 'end' => $to, 'breaks' => json_encode($breaks),
            'public_id' => (string) \Illuminate\Support\Str::uuid7(), 'created_at' => now(), 'updated_at' => now()]);

        return $pro;
    }

    private function service(string $code, int $minutes, ?array $processing = null, string $price = '1000'): Service
    {
        return Service::query()->create(['code' => $code, 'name_en' => $code, 'duration_min' => $minutes,
            'processing' => $processing === null ? null : json_encode($processing), 'price' => $price]);
    }

    private function request(array $lines, string $atUtc, bool $parallel = false, string $channel = 'desk'): BookingRequest
    {
        return new BookingRequest($this->companyId, $this->branchId, null, $channel, CarbonImmutable::parse($atUtc, 'UTC'), $lines, $parallel);
    }

    private function engine(): BookingEngine
    {
        return app(BookingEngine::class);
    }

    public function test_the_last_free_minute_goes_to_one_receptionist_and_the_other_hears_slot_taken(): void
    {
        $pro = $this->pro('Rumana');
        $cut = $this->service('CUT', 30);

        $this->engine()->book($this->request([['service_id' => $cut->id, 'professional_id' => $pro->id]], '2028-03-06 05:00:00'), 'desk-a');

        $this->expectException(SlotTaken::class);
        $this->engine()->book($this->request([['service_id' => $cut->id, 'professional_id' => $pro->id]], '2028-03-06 05:15:00'), 'desk-b');
    }

    public function test_the_database_itself_refuses_a_second_row_for_the_same_five_minutes(): void
    {
        $pro = $this->pro('Rumana');
        $cut = $this->service('CUT', 30);
        $this->engine()->book($this->request([['service_id' => $cut->id, 'professional_id' => $pro->id]], '2028-03-06 05:00:00'), 'desk-a');

        // ⛔ দেয়ালের দ্বিতীয় স্তর — ইঞ্জিনকে পাশ কাটিয়ে সরাসরি লিখলেও unique সূচি ফেরায়
        $this->expectException(QueryException::class);
        DB::table('bw_slot_holds')->insert(['company_id' => $this->companyId, 'branch_id' => $this->branchId, 'holder' => 'pro', 'holder_id' => $pro->id,
            'slot_minute' => '2028-03-06 05:05:00', 'public_id' => (string) \Illuminate\Support\Str::uuid7(), 'created_at' => now(), 'updated_at' => now()]);
    }

    public function test_two_stylists_on_one_colour_share_the_line_and_the_shares_must_make_a_hundred(): void
    {
        $rumana = $this->pro('Rumana');
        $mitu = $this->pro('Mitu');
        $colour = $this->service('COLOUR', 60);
        $id = $this->engine()->book($this->request([['service_id' => $colour->id, 'professional_id' => $rumana->id]], '2028-03-06 05:00:00'), 'two-hands');
        $line = \App\Modules\Beauty\Models\AppointmentLine::query()->where('appointment_id', $id)->firstOrFail();

        // ⓘ ভাগ লেখা না থাকলে লাইনের কর্মীই ১০০%
        $this->assertSame([['professional_id' => (int) $rumana->id, 'share_percent' => '100.00', 'role' => 'main']], $line->shares());

        $line->setShares([['professional_id' => (int) $rumana->id, 'share_percent' => '60.00'], ['professional_id' => (int) $mitu->id, 'share_percent' => '40.00', 'role' => 'assistant']]);
        $this->assertSame(['60.00', '40.00'], array_column($line->shares(), 'share_percent'));

        // ⛔ ৯০% হলে কিছুই বদলায় না
        try {
            $line->setShares([['professional_id' => (int) $rumana->id, 'share_percent' => '50.00'], ['professional_id' => (int) $mitu->id, 'share_percent' => '40.00']]);
            $this->fail('90% was accepted');
        } catch (\InvalidArgumentException) {
        }
        $this->assertSame(['60.00', '40.00'], array_column($line->shares(), 'share_percent'));
    }

    public function test_a_confirmed_booking_gets_one_reminder_sms_and_never_a_second(): void
    {
        app(\App\Core\Services\SettingsService::class)->set('beauty.enabled', true);
        \Illuminate\Support\Carbon::setTestNow(\Illuminate\Support\Carbon::parse('2028-03-06 00:00:00', 'UTC'));
        $pro = $this->pro('Rumana');
        $cut = $this->service('CUT', 30);
        $guest = \App\Modules\Customer\Models\Customer::query()->create(['code' => 'BW-R1', 'name_en' => 'Nila', 'phone' => '01711000000', 'is_active' => true]);

        // ⓘ সকাল ১১টা ঢাকা = ০৫:০০ UTC — ২৪ ঘণ্টার ভেতরে
        $id = $this->engine()->book($this->request([['service_id' => $cut->id, 'professional_id' => $pro->id]], '2028-03-06 05:00:00'), 'remind-me');
        \App\Modules\Beauty\Models\Appointment::query()->whereKey($id)->update(['customer_id' => $guest->id]);

        $this->artisan('booking:remind')->assertSuccessful();
        $this->artisan('booking:remind')->assertSuccessful();

        $sms = \App\Models\SmsOutbox::query()->where('source', 'booking_reminder')->get();
        $this->assertCount(1, $sms, '⛔ মনে-করানো দুবার গেল');
        $this->assertSame('01711000000', $sms[0]->phone);
        // ⓘ বাংলায় AM/PM-এর জায়গায় বাংলা বেলা (translatedFormat) — অঙ্ক ইংরেজিতে; ঢাকার 11:00, UTC-র 05:00 নয়
        $this->assertStringContainsString('11:00', (string) $sms[0]->body, '⛔ সময় শাখার টাইমজোনে নয়');
        $this->assertStringNotContainsString('05:00', (string) $sms[0]->body, '⛔ সময় শাখার টাইমজোনে নয়');
        // ⓘ শাখার নাম name_en/name_bn থেকে — `branches`-এ `name` কলাম নেই (ডেমোতে booking:remind এতেই থেমেছিল, 19 ডিসেম্বর)
        $branch = DB::table('branches')->where('id', $this->branchId)->first(['name_en', 'name_bn']);
        $this->assertStringContainsString((string) (app()->getLocale() === 'bn' && filled($branch->name_bn) ? $branch->name_bn : $branch->name_en), (string) $sms[0]->body);

        // ⓘ ০ = বন্ধ
        app(\App\Core\Services\SettingsService::class)->set('beauty.remind_hours', 0);
        $this->assertSame([], app(\App\Core\Engines\Booking\Contracts\ReminderSource::class)->due(CarbonImmutable::now('UTC')));
        \Illuminate\Support\Carbon::setTestNow();
    }

    public function test_the_same_key_twice_gives_the_same_booking_not_two(): void
    {
        $pro = $this->pro('Rumana');
        $cut = $this->service('CUT', 30);
        $req = $this->request([['service_id' => $cut->id, 'professional_id' => $pro->id]], '2028-03-06 05:00:00', channel: 'web');

        $first = $this->engine()->book($req, 'tap-twice');
        $second = $this->engine()->book($req, 'tap-twice');

        $this->assertSame($first, $second);
        $this->assertSame(1, DB::table('bw_appointments')->count());
    }

    public function test_while_the_colour_sets_the_stylist_takes_another_client_but_the_chair_stays_held(): void
    {
        $pro = $this->pro('Rumana');
        $chairs = ResourceType::query()->create(['name' => 'Chair', 'kind' => 'chair']);
        $chair = Resource::query()->create(['branch_id' => $this->branchId, 'type_id' => $chairs->id, 'name' => 'Chair 1']);
        // ⓘ ৩০ কাজ + ৪০ রং বসা + ২০ কাজ, একটা চেয়ার লাগে
        $colour = $this->service('COLOUR', 90, [['kind' => 'work', 'min' => 30], ['kind' => 'wait', 'min' => 40], ['kind' => 'work', 'min' => 20]]);
        DB::table('bw_service_needs')->insert(['company_id' => $this->companyId, 'service_id' => $colour->id, 'resource_type_id' => $chairs->id,
            'qty' => 1, 'public_id' => (string) \Illuminate\Support\Str::uuid7(), 'created_at' => now(), 'updated_at' => now()]);
        $wash = $this->service('BLOWDRY', 30);

        $this->engine()->book($this->request([['service_id' => $colour->id, 'professional_id' => $pro->id]], '2028-03-06 05:00:00'), 'colour');

        // রং বসার ৪০ মিনিটে (০৫:৩০–০৬:১০) একই স্টাইলিস্ট আরেকজনের ৩০ মিনিটের কাজ নিতে পারেন (এটায় চেয়ার লাগে না)
        $id = $this->engine()->book($this->request([['service_id' => $wash->id, 'professional_id' => $pro->id]], '2028-03-06 05:35:00'), 'blowdry');
        $this->assertGreaterThan(0, $id);

        // কিন্তু রঙের চেয়ার পুরো ৯০ মিনিট ধরা — আরেকটা রং ০৫:৪০-এ বসে না
        $other = $this->pro('Liza');
        $this->assertNull($this->engine()->place($this->branchId, [['service_id' => $colour->id, 'professional_id' => $other->id]], CarbonImmutable::parse('2028-03-06 05:40:00', 'UTC')));
        $this->assertSame($chair->id, (int) DB::table('bw_slot_holds')->where('holder', 'resource')->value('holder_id'));
    }

    public function test_only_someone_with_the_skill_is_offered_and_a_break_is_never_booked(): void
    {
        $laser = Skill::query()->create(['name' => 'Laser']);
        $junior = $this->pro('Junior');
        $doctor = $this->pro('Dr Sabrina', [$laser->id => 3], breaks: [['13:00', '14:00']]);
        $service = $this->service('LASER', 30);
        DB::table('bw_service_skills')->insert(['company_id' => $this->companyId, 'service_id' => $service->id, 'skill_id' => $laser->id,
            'min_level' => 2, 'public_id' => (string) \Illuminate\Support\Str::uuid7(), 'created_at' => now(), 'updated_at' => now()]);

        $placed = $this->engine()->place($this->branchId, [['service_id' => $service->id]], CarbonImmutable::parse('2028-03-06 05:00:00', 'UTC'));
        $this->assertSame($doctor->id, $placed[0]->professionalId);
        $this->assertNotSame($junior->id, $placed[0]->professionalId);

        // ঢাকার দুপুর ১টা = ০৭:০০ UTC — বিরতি, তাই বসে না
        $this->assertNull($this->engine()->place($this->branchId, [['service_id' => $service->id]], CarbonImmutable::parse('2028-03-06 07:00:00', 'UTC')));
    }

    public function test_manicure_and_pedicure_together_need_two_people_at_the_same_time(): void
    {
        $this->pro('Tania');
        $mani = $this->service('MANI', 45);
        $pedi = $this->service('PEDI', 45);

        $placed = $this->engine()->place($this->branchId, [['service_id' => $mani->id], ['service_id' => $pedi->id]], CarbonImmutable::parse('2028-03-06 05:00:00', 'UTC'), parallel: true);
        $this->assertNull($placed, 'একজন কর্মী একসাথে দুটো করতে পারেন না');

        $this->pro('Liza');
        $placed = $this->engine()->place($this->branchId, [['service_id' => $mani->id], ['service_id' => $pedi->id]], CarbonImmutable::parse('2028-03-06 05:00:00', 'UTC'), parallel: true);
        $this->assertNotNull($placed);
        $this->assertNotSame($placed[0]->professionalId, $placed[1]->professionalId);
        $this->assertEquals($placed[0]->startsAt, $placed[1]->startsAt);
    }

    public function test_a_cancellation_frees_the_time_and_needs_a_reason(): void
    {
        $pro = $this->pro('Rumana');
        $cut = $this->service('CUT', 30);
        $id = $this->engine()->book($this->request([['service_id' => $cut->id, 'professional_id' => $pro->id]], '2028-03-06 05:00:00'), 'a');

        try {
            app(BookingFlow::class)->move($id, BookingFlow::CANCELLED);
            $this->fail('কারণ ছাড়া বাতিল হলো');
        } catch (\Illuminate\Validation\ValidationException) {
        }

        app(BookingFlow::class)->move($id, BookingFlow::CANCELLED, null, 'customer called');
        $this->assertSame(0, DB::table('bw_slot_holds')->count());
        $this->assertSame('cancelled', DB::table('bw_appointments')->where('id', $id)->value('state'));

        $again = $this->engine()->book($this->request([['service_id' => $cut->id, 'professional_id' => $pro->id]], '2028-03-06 05:00:00'), 'b');
        $this->assertNotSame($id, $again);
    }

    public function test_the_free_times_stay_inside_opening_hours_and_skip_taken_ones(): void
    {
        $pro = $this->pro('Rumana', from: '10:00', to: '12:00');
        $cut = $this->service('CUT', 60);
        $this->engine()->book($this->request([['service_id' => $cut->id, 'professional_id' => $pro->id]], '2028-03-06 04:00:00'), 'a');

        $starts = array_map(fn ($s) => $s['starts_at']->format('H:i'), $this->engine()->freeStarts($this->branchId, [['service_id' => $cut->id]], $this->day, step: 30));
        $this->assertSame(['05:00'], $starts, 'শিফট ১০–১২টা, ১০–১১টা ধরা — বাকি থাকে শুধু ১১টা (০৫:০০ UTC)');
    }

    public function test_the_most_specific_price_wins(): void
    {
        $cut = $this->service('CUT', 30, price: '600');
        $brand = DB::table('bw_brands')->insertGetId(['company_id' => $this->companyId, 'name_en' => 'Glow', 'booking_slug' => 'glow-test',
            'public_id' => (string) \Illuminate\Support\Str::uuid7(), 'created_at' => now(), 'updated_at' => now()]);
        foreach ([[null, null, 'master', '1400'], [$brand, null, null, '700'], [$brand, $this->branchId, null, '800']] as [$b, $br, $tier, $p]) {
            DB::table('bw_service_prices')->insert(['company_id' => $this->companyId, 'service_id' => $cut->id, 'brand_id' => $b, 'branch_id' => $br,
                'tier' => $tier, 'price' => $p, 'public_id' => (string) \Illuminate\Support\Str::uuid7(), 'created_at' => now(), 'updated_at' => now()]);
        }
        $pricing = app(PricingEngine::class);

        $this->assertSame('600', rtrim(rtrim($pricing->servicePrice($cut->id), '0'), '.'));
        $this->assertSame('700', rtrim(rtrim($pricing->servicePrice($cut->id, brandId: $brand), '0'), '.'));
        $this->assertSame('800', rtrim(rtrim($pricing->servicePrice($cut->id, brandId: $brand, branchId: $this->branchId), '0'), '.'));
        $this->assertSame('1400', rtrim(rtrim($pricing->servicePrice($cut->id, tier: 'master'), '0'), '.'));
    }

    public function test_a_lapsed_web_hold_does_not_block_the_desk_and_that_booking_can_no_longer_be_confirmed(): void
    {
        $pro = $this->pro('Rumana');
        $cut = $this->service('CUT', 30);
        $web = new BookingRequest($this->companyId, $this->branchId, null, 'web', CarbonImmutable::parse('2028-03-06 05:00:00', 'UTC'),
            [['service_id' => $cut->id, 'professional_id' => $pro->id]], holdUntil: CarbonImmutable::now()->subMinute());
        $lapsed = $this->engine()->book($web, 'web-lapsed');

        // ⓘ ঘর খালি দেখায়, আর ডেস্ক সত্যিই বুক করতে পারে (আগে unique ভেঙে "নেওয়া হয়ে গেছে" আসত — Tab2-র review)
        $this->assertContains('2028-03-06 05:00:00', array_map(fn ($s) => $s['starts_at']->utc()->toDateTimeString(),
            $this->engine()->freeStarts($this->branchId, [['service_id' => $cut->id, 'professional_id' => $pro->id]], CarbonImmutable::parse('2028-03-06', 'Asia/Dhaka'))));
        $this->engine()->book($this->request([['service_id' => $cut->id, 'professional_id' => $pro->id]], '2028-03-06 05:00:00'), 'desk-after-lapse');

        // ⛔ পেরোনো বুকিং আর পাকা হয় না — নইলে এক চেয়ারে দুজন
        try {
            app(BookingFlow::class)->move($lapsed, BookingFlow::CONFIRMED, null, 'late');
            $this->fail('a lapsed booking was confirmed over a newer one');
        } catch (\Illuminate\Validation\ValidationException) {
        }
        $this->assertSame('requested', DB::table('bw_appointments')->where('id', $lapsed)->value('state'));
    }

    public function test_the_desk_writes_the_work_split_and_a_bad_split_changes_nothing(): void
    {
        app(\App\Core\Services\SettingsService::class)->set('beauty.enabled', true);
        $rumana = $this->pro('Rumana');
        $mitu = $this->pro('Mitu');
        $colour = $this->service('COLOUR', 60);
        $id = $this->engine()->book($this->request([['service_id' => $colour->id, 'professional_id' => $rumana->id]], '2028-03-06 05:00:00'), 'split');
        $booking = \App\Modules\Beauty\Models\Appointment::query()->findOrFail($id);
        $line = \App\Modules\Beauty\Models\AppointmentLine::query()->where('appointment_id', $id)->firstOrFail();
        $url = route('beauty.checkout.booking.shares', [$booking->public_id, $line->public_id]);

        $this->post($url, ['share' => [['professional_id' => $rumana->id, 'percent' => '70'], ['professional_id' => $mitu->id, 'percent' => '30']]])->assertSessionHasNoErrors();
        $this->assertSame(['70.00', '30.00'], array_column($line->fresh()->shares(), 'share_percent'));

        // ⛔ তিন ঘর দশমিক, আর একই কর্মী দুবার — দুটোই ফেরে, আগের ভাগ থাকে
        $this->post($url, ['share' => [['professional_id' => $rumana->id, 'percent' => '50.009'], ['professional_id' => $mitu->id, 'percent' => '49.991']]])->assertSessionHasErrors();
        $this->post($url, ['share' => [['professional_id' => $rumana->id, 'percent' => '50'], ['professional_id' => $rumana->id, 'percent' => '50']]])->assertSessionHasErrors();
        $this->assertSame(['70.00', '30.00'], array_column($line->fresh()->shares(), 'share_percent'));
    }

    public function test_a_regular_is_booked_every_four_weeks_and_a_taken_day_is_named_not_double_booked(): void
    {
        app(\App\Core\Services\SettingsService::class)->set('beauty.enabled', true);
        $pro = $this->pro('Rumana');
        $cut = $this->service('CUT', 30);
        foreach (['2028-04-03', '2028-05-01'] as $d) {
            DB::table('bw_shifts')->insert(['company_id' => $this->companyId, 'professional_id' => $pro->id, 'branch_id' => $this->branchId,
                'date' => $d, 'start' => '10:00', 'end' => '20:00', 'breaks' => json_encode([]),
                'public_id' => (string) \Illuminate\Support\Str::uuid7(), 'created_at' => now(), 'updated_at' => now()]);
        }
        // ⓘ দ্বিতীয় বার (৩ এপ্রিল) আগেই অন্য কেউ নিয়েছেন
        $this->engine()->book($this->request([['service_id' => $cut->id, 'professional_id' => $pro->id]], '2028-04-03 05:00:00'), 'someone-else');

        $this->post(route('beauty.booking.store'), ['service_id' => $cut->id, 'professional_id' => $pro->id, 'starts_at' => '2028-03-06T11:00:00+06:00',
            'form_key' => 'regular-1', 'repeat_weeks' => 4, 'repeat_times' => 3])->assertSessionHasNoErrors()->assertRedirect();

        $series = DB::table('bw_appointments')->where('series_key', 'desk:'.substr(hash('sha256', 'regular-1'), 0, 32))->orderBy('starts_at')->pluck('starts_at')->map(fn ($v) => (string) $v)->all();
        $this->assertSame(['2028-03-06 05:00:00', '2028-05-01 05:00:00'], $series);
        // ⓘ মাসের নাম পাঠকের ভাষায় (translatedFormat) — bn-এ "03 এপ্রিল"
        $this->assertStringContainsString(\Carbon\CarbonImmutable::parse('2028-04-03')->translatedFormat('d M'), (string) session('saved'));

        // ⛔ একই ফর্ম দুবার — নতুন কিছু নয়
        $this->post(route('beauty.booking.store'), ['service_id' => $cut->id, 'professional_id' => $pro->id, 'starts_at' => '2028-03-06T11:00:00+06:00',
            'form_key' => 'regular-1', 'repeat_weeks' => 4, 'repeat_times' => 3]);
        $this->assertSame(2, DB::table('bw_appointments')->where('series_key', 'desk:'.substr(hash('sha256', 'regular-1'), 0, 32))->count());
    }

    public function test_a_stylist_running_late_tells_only_her_next_guest_once(): void
    {
        app(\App\Core\Services\SettingsService::class)->set('beauty.enabled', true);
        \Illuminate\Support\Carbon::setTestNow('2028-03-06 05:10:00');
        \Carbon\CarbonImmutable::setTestNow('2028-03-06 05:10:00');
        $pro = $this->pro('Rumana');
        $other = $this->pro('Mitu');
        $cut = $this->service('CUT', 30);
        $guest = \App\Modules\Customer\Models\Customer::query()->create(['code' => 'BW-L1', 'name_en' => 'Karim', 'phone' => '01711000001', 'is_active' => true]);
        $now = $this->engine()->book($this->request([['service_id' => $cut->id, 'professional_id' => $pro->id]], '2028-03-06 05:00:00'), 'now');
        $next = $this->engine()->book(new BookingRequest($this->companyId, $this->branchId, (int) $guest->id, 'desk', CarbonImmutable::parse('2028-03-06 06:00:00', 'UTC'),
            [['service_id' => $cut->id, 'professional_id' => $pro->id]]), 'next');
        $this->engine()->book(new BookingRequest($this->companyId, $this->branchId, (int) $guest->id, 'desk', CarbonImmutable::parse('2028-03-06 06:00:00', 'UTC'),
            [['service_id' => $cut->id, 'professional_id' => $other->id]]), 'someone-else-s');
        app(BookingFlow::class)->move($now, BookingFlow::ARRIVED);

        $this->post(route('beauty.today.late', $now), ['minutes' => 20])->assertSessionHasNoErrors();
        $this->post(route('beauty.today.late', $now), ['minutes' => 20]);

        $sent = DB::table('sms_outbox')->where('source', 'booking_late')->get();
        $this->assertCount(1, $sent);
        $this->assertSame($next, (int) $sent[0]->source_id);
        $this->assertStringContainsString('20', (string) $sent[0]->body);
    }

    public function test_a_blocked_hour_is_never_offered_and_a_block_over_a_booking_is_refused(): void
    {
        app(\App\Core\Services\SettingsService::class)->set('beauty.enabled', true);
        $pro = $this->pro('Rumana');
        $cut = $this->service('CUT', 30);
        // ⓘ ১২:০০–১৩:০০ ঢাকা = ০৬:০০–০৭:০০ UTC
        $this->post(route('beauty.blocks.store'), ['professional_id' => $pro->id, 'date' => '2028-03-06', 'from' => '12:00', 'to' => '13:00', 'reason' => 'Doctor'])
            ->assertSessionHasNoErrors();

        $starts = array_map(fn ($s) => $s['starts_at']->utc()->format('H:i'),
            $this->engine()->freeStarts($this->branchId, [['service_id' => $cut->id, 'professional_id' => $pro->id]], CarbonImmutable::parse('2028-03-06', 'Asia/Dhaka')));
        $this->assertNotContains('06:00', $starts);
        $this->assertNotContains('06:30', $starts);
        $this->assertNotContains('05:45', $starts);
        $this->assertContains('07:00', $starts);

        // ⛔ বুকিংয়ের ওপর ব্লক — ফেরে
        $this->engine()->book($this->request([['service_id' => $cut->id, 'professional_id' => $pro->id]], '2028-03-06 08:00:00'), 'booked');
        $this->post(route('beauty.blocks.store'), ['professional_id' => $pro->id, 'date' => '2028-03-06', 'from' => '14:00', 'to' => '14:30', 'reason' => 'Lunch'])
            ->assertSessionHasErrors('from');
        $this->assertSame(1, DB::table('bw_professional_blocks')->count());
    }

    public function test_times_that_leave_no_dead_gap_are_marked_snug(): void
    {
        $pro = $this->pro('Rumana');
        $cut = $this->service('CUT', 30);
        $this->engine()->book($this->request([['service_id' => $cut->id, 'professional_id' => $pro->id]], '2028-03-06 06:00:00'), 'booked');

        $snug = [];
        foreach ($this->engine()->freeStarts($this->branchId, [['service_id' => $cut->id, 'professional_id' => $pro->id]], CarbonImmutable::parse('2028-03-06', 'Asia/Dhaka'), step: 15) as $s) {
            $snug[$s['starts_at']->utc()->format('H:i')] = $s['snug'];
        }
        $this->assertTrue($snug['04:00']);   // কাজের শুরুর গায়ে
        $this->assertTrue($snug['05:30']);   // পরের বুকিংয়ের ঠিক আগে শেষ
        $this->assertTrue($snug['06:30']);   // আগের বুকিংয়ের ঠিক পরে
        $this->assertFalse($snug['05:00']);  // মাঝে ৩০ মিনিট ফাঁক রাখে
        $this->assertFalse($snug['08:00']);
    }

    public function test_a_couple_share_one_room_that_fits_two_and_its_time_is_held_once(): void
    {
        $this->pro('Tania');
        $this->pro('Liza');
        $rooms = ResourceType::query()->create(['name' => 'Spa room', 'kind' => 'room']);
        // ⓘ একজনের রুম আগে (id ছোট) — কাপলকে সেটা দেওয়া চলবে না
        $single = Resource::query()->create(['branch_id' => $this->branchId, 'type_id' => $rooms->id, 'name' => 'Single']);
        $couple = Resource::query()->create(['branch_id' => $this->branchId, 'type_id' => $rooms->id, 'name' => 'Couple', 'capacity' => 2]);
        $massage = $this->service('MASSAGE', 60);
        DB::table('bw_service_needs')->insert(['company_id' => $this->companyId, 'service_id' => $massage->id, 'resource_type_id' => $rooms->id,
            'qty' => 1, 'public_id' => (string) \Illuminate\Support\Str::uuid7(), 'created_at' => now(), 'updated_at' => now()]);
        $two = [['service_id' => $massage->id], ['service_id' => $massage->id]];

        // ⓘ আলাদা রুমে একসাথে — দুটো রুমই লাগে
        $apart = $this->engine()->place($this->branchId, $two, CarbonImmutable::parse('2028-03-06 05:00:00', 'UTC'), parallel: true);
        $this->assertNotNull($apart);
        $this->assertNotSame($apart[0]->resourceIds, $apart[1]->resourceIds);

        // ⭐ একই রুমে — দুজনের রুম, দুই কর্মী, রুমের ১২টা ঘর একবারই ধরা
        $id = $this->engine()->book(new BookingRequest(companyId: $this->companyId, branchId: $this->branchId, customerId: null, channel: 'desk',
            startsAt: CarbonImmutable::parse('2028-03-06 05:00:00', 'UTC'), lines: $two, parallel: true, sameRoom: true), 'couple-1');
        $this->assertGreaterThan(0, $id);
        $this->assertSame([$couple->id], DB::table('bw_slot_holds')->where('holder', 'resource')->distinct()->pluck('holder_id')->map(fn ($v) => (int) $v)->all());
        $this->assertSame(12, DB::table('bw_slot_holds')->where('holder', 'resource')->count());
        $this->assertSame(2, DB::table('bw_appointment_lines')->where('appointment_id', $id)->distinct()->count('professional_id'));

        // ⛔ দুজনের রুম ধরা — আরেক কাপল একই সময়ে বসে না (একজনের রুমে দুজন নয়)
        $this->pro('Sumi');
        $this->pro('Mitu');
        $this->assertNull($this->engine()->place($this->branchId, $two, CarbonImmutable::parse('2028-03-06 05:00:00', 'UTC'), parallel: true, sameRoom: true));
        $this->assertNotNull($this->engine()->place($this->branchId, [['service_id' => $massage->id]], CarbonImmutable::parse('2028-03-06 05:00:00', 'UTC')), 'one guest still gets the single room');
        $this->assertSame($single->id, $this->engine()->place($this->branchId, [['service_id' => $massage->id]], CarbonImmutable::parse('2028-03-06 05:00:00', 'UTC'))[0]->resourceIds[0]);
    }

    public function test_a_yoga_class_takes_only_as_many_guests_as_it_has_seats_and_holds_the_teacher_and_room(): void
    {
        app(\App\Core\Services\SettingsService::class)->set('beauty.enabled', true);
        $teacher = $this->pro('Nadia');
        $rooms = ResourceType::query()->create(['name' => 'Studio', 'kind' => 'room']);
        Resource::query()->create(['branch_id' => $this->branchId, 'type_id' => $rooms->id, 'name' => 'Studio 1']);
        $yoga = $this->service('YOGA', 60);
        DB::table('bw_service_needs')->insert(['company_id' => $this->companyId, 'service_id' => $yoga->id, 'resource_type_id' => $rooms->id,
            'qty' => 1, 'public_id' => (string) \Illuminate\Support\Str::uuid7(), 'created_at' => now(), 'updated_at' => now()]);

        $this->post(route('beauty.classes.store'), ['service_id' => $yoga->id, 'professional_id' => $teacher->id, 'date' => '2028-03-06', 'time' => '11:00',
            'seats' => 2, 'form_key' => 'yoga-1'])->assertSessionHasNoErrors()->assertRedirect(route('beauty.classes'));
        // ⛔ একই ফর্ম দুবার — একটাই ক্লাস
        $this->post(route('beauty.classes.store'), ['service_id' => $yoga->id, 'professional_id' => $teacher->id, 'date' => '2028-03-06', 'time' => '11:00',
            'seats' => 2, 'form_key' => 'yoga-1']);
        $class = \App\Modules\Beauty\Models\ClassSession::query()->sole();
        $at = CarbonImmutable::parse('2028-03-06 05:00:00', 'UTC');

        // ⭐ প্রশিক্ষক আর স্টুডিও পুরো ঘণ্টা ধরা — আর কেউ সেখানে বসে না
        $this->assertNull($this->engine()->place($this->branchId, [['service_id' => $yoga->id]], $at));

        $seat = fn (string $phone, string $key) => $this->post(route('beauty.classes.seat', $class->public_id), ['phone' => $phone, 'name' => 'Guest '.$phone, 'form_key' => $key]);
        $seat('01711000101', 'a')->assertSessionHasNoErrors();
        $seat('01711000101', 'a2')->assertSessionHasErrors('phone');   // একই অতিথি দুবার নয়
        $seat('01711000102', 'b')->assertSessionHasNoErrors();
        $seat('01711000103', 'c')->assertSessionHasErrors('phone');    // ভরা
        $seats = DB::table('bw_appointments')->where('class_session_id', $class->id)->orderBy('id')->get();
        $this->assertCount(2, $seats);
        $this->assertSame([$teacher->id, $teacher->id], DB::table('bw_appointment_lines')->whereIn('appointment_id', $seats->pluck('id'))->pluck('professional_id')->map(fn ($v) => (int) $v)->all());
        $this->assertSame(0, DB::table('bw_slot_holds')->whereIn('appointment_line_id', DB::table('bw_appointment_lines')->whereIn('appointment_id', $seats->pluck('id'))->pluck('id'))->count(), 'a seat holds no cells - the class does');

        // ⭐ একজন ছাড়লে আসন খালি — পরের জন বসেন
        $this->post(route('beauty.classes.release', [$class->public_id, $seats[0]->public_id]), ['reason' => 'ill'])->assertSessionHasNoErrors();
        $seat('01711000103', 'c2')->assertSessionHasNoErrors();
        $this->assertSame(2, DB::table('bw_appointments')->where('class_session_id', $class->id)->where('state', '!=', 'cancelled')->count());

        // ⭐ পুরো ক্লাস বাতিল — সব আসন বাতিল, প্রশিক্ষক আর স্টুডিও ছাড়া
        $this->post(route('beauty.classes.cancel', $class->public_id), ['reason' => 'teacher ill'])->assertSessionHasNoErrors();
        $this->assertSame(0, DB::table('bw_appointments')->where('class_session_id', $class->id)->where('state', '!=', 'cancelled')->count());
        $this->assertSame('cancelled', $class->fresh()?->state);
        $this->assertNotNull($this->engine()->place($this->branchId, [['service_id' => $yoga->id]], $at));
        $this->get(route('beauty.classes'))->assertOk();
    }

    public function test_the_calendar_shows_a_day_by_room_and_the_week_and_month_count_the_bookings(): void
    {
        app(\App\Core\Services\SettingsService::class)->set('beauty.enabled', true);
        $pro = $this->pro('Rumana');
        $chairs = ResourceType::query()->create(['name' => 'Chair', 'kind' => 'chair']);
        $chair = Resource::query()->create(['branch_id' => $this->branchId, 'type_id' => $chairs->id, 'name' => 'Window chair']);
        $cut = $this->service('CUT', 60);
        DB::table('bw_service_needs')->insert(['company_id' => $this->companyId, 'service_id' => $cut->id, 'resource_type_id' => $chairs->id,
            'qty' => 1, 'public_id' => (string) \Illuminate\Support\Str::uuid7(), 'created_at' => now(), 'updated_at' => now()]);
        $id = $this->engine()->book($this->request([['service_id' => $cut->id, 'professional_id' => $pro->id]], '2028-03-06 05:00:00'), 'cal-1');
        $booking = DB::table('bw_appointments')->where('id', $id)->value('public_id');

        // ⭐ রুম ধরে — কার্ডটা চেয়ারের কলামে
        $this->get(route('beauty.calendar', ['date' => '2028-03-06', 'by' => 'room']))->assertOk()
            ->assertSee('data-calendar-pro="'.$chair->id.'"', false)->assertSee('Window chair')->assertSee('data-calendar-card="'.$booking.'"', false);

        // ⭐ সপ্তাহ (শনিবার ৪ মার্চ থেকে) — ৬ মার্চে ১টা বুকিং
        $this->get(route('beauty.calendar.range', ['span' => 'week', 'date' => '2028-03-06']))->assertOk()
            ->assertSee('data-calendar-cell="2028-03-04"', false)->assertSee('data-calendar-cell="2028-03-06"', false)
            ->assertSee(__('beauty::calendar.n_bookings', ['n' => 1]));
        $this->get(route('beauty.calendar.range', ['span' => 'month', 'date' => '2028-03-06']))->assertOk()
            ->assertSee('data-calendar-day="2028-03-31"', false)->assertSee(__('beauty::calendar.n_bookings', ['n' => 1]));
    }
}
