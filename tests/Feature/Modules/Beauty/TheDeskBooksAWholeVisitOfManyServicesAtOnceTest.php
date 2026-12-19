<?php

declare(strict_types=1);

namespace Tests\Feature\Modules\Beauty;

use App\Core\Services\SettingsService;
use App\Core\Support\CompanyContext;
use App\Models\Company;
use App\Models\User;
use App\Modules\Beauty\Models\Appointment;
use App\Modules\Beauty\Models\AppointmentLine;
use App\Modules\Beauty\Models\Professional;
use App\Modules\Beauty\Models\Service;
use App\Modules\Customer\Models\Customer;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * ⭐ রিসেপশনের নতুন বুকিং (CO 19 Dec): গ্রাহক প্রথম ধাপেই, "+ সারি"-তে অনেক সেবা, নিচে মোট সময় আর দাম,
 * আর খালি সময় পুরো সারির জন্য একসাথে — একটা বুকিংয়ে সব লাইন, পরপর।
 */
class TheDeskBooksAWholeVisitOfManyServicesAtOnceTest extends TestCase
{
    use RefreshDatabase;

    private int $companyId;

    private int $branchId;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DemoSeeder::class);

        $company = Company::query()->where('code', 'TDEPOT')->firstOrFail();
        $this->companyId = (int) $company->id;
        $this->branchId = (int) $company->defaultBranch()->id;
        CompanyContext::set($this->companyId, $this->branchId);
        $this->actingAs(User::query()->where('email', 'owner@abos.test')->firstOrFail());
        app(SettingsService::class)->set('beauty.enabled', true);
        Carbon::setTestNow(Carbon::parse('2028-03-05 12:00:00', 'UTC'));

        $opens = array_fill_keys(['0', '1', '2', '3', '4', '5', '6'], [['10:00', '20:00']]);
        DB::table('bw_branch_profiles')->insert([
            'company_id' => $this->companyId, 'branch_id' => $this->branchId, 'timezone' => 'Asia/Dhaka', 'currency' => 'BDT',
            'opens' => json_encode($opens), 'public_id' => (string) Str::uuid7(), 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function pro(string $name): Professional
    {
        $pro = Professional::query()->create(['display_name' => $name, 'home_branch_id' => $this->branchId]);
        DB::table('bw_shifts')->insert(['company_id' => $this->companyId, 'professional_id' => $pro->id, 'branch_id' => $this->branchId,
            'date' => '2028-03-06', 'start' => '10:00', 'end' => '20:00', 'breaks' => json_encode([]),
            'public_id' => (string) Str::uuid7(), 'created_at' => now(), 'updated_at' => now()]);

        return $pro;
    }

    private function service(string $code, int $minutes, string $price): Service
    {
        return Service::query()->create(['code' => $code, 'name_en' => $code, 'duration_min' => $minutes, 'price' => $price]);
    }

    public function test_two_rows_show_their_total_time_and_free_times_for_both_together_and_book_as_one_visit(): void
    {
        $rumana = $this->pro('Rumana');
        $mitu = $this->pro('Mitu');
        $cut = $this->service('CUT', 30, '500');
        $colour = $this->service('COLOUR', 60, '1500');
        $guest = Customer::query()->create(['code' => 'BW-D1', 'name_en' => 'Nila', 'phone' => '01711000077', 'is_active' => true]);

        $lines = [['service_id' => $cut->id, 'professional_id' => $rumana->id], ['service_id' => $colour->id, 'professional_id' => $mitu->id]];

        // ধাপ 1: গ্রাহক খোঁজা — ফোনের অংশেই মেলে
        $this->get(route('beauty.booking.create', ['guest_q' => '01711000077']))->assertOk()->assertSee('data-guest-hit', false)->assertSee('Nila');

        // "+ সারি" — একটা ফাঁকা সারি বাড়ে, খালি সময় তখন দেখায় না
        $this->get(route('beauty.booking.create', ['lines' => $lines, 'add_row' => 1, 'date' => '2028-03-06']))->assertOk()
            ->assertSee('data-booking-row="2"', false)->assertDontSee('data-booking-make', false);

        $page = $this->get(route('beauty.booking.create', ['customer_id' => $guest->id, 'lines' => $lines, 'date' => '2028-03-06']))->assertOk()
            ->assertSee('data-total-min="90"', false)->assertSee('data-booking-make', false)->assertSee('data-booking-guest-picked', false);
        $this->assertMatchesRegularExpression('/data-total-price="2000(\.0+)?"/', (string) $page->getContent());

        // ⓘ প্রথম খালি সময়টাই নিই — ঢাকার সকাল 10টা (UTC 04:00)
        preg_match('/name="starts_at" value="([^"]+)"/', (string) $page->getContent(), $m);
        $this->assertNotEmpty($m, 'no free start for both rows together');

        $this->post(route('beauty.booking.store'), ['lines' => $lines, 'customer_id' => $guest->id, 'starts_at' => html_entity_decode($m[1]),
            'form_key' => (string) Str::uuid7()])->assertRedirect();

        $visit = Appointment::query()->sole();
        $this->assertSame((int) $guest->id, (int) $visit->customer_id);
        $booked = AppointmentLine::query()->where('appointment_id', $visit->id)->orderBy('starts_at')->get();
        $this->assertSame([(int) $cut->id, (int) $colour->id], $booked->pluck('service_id')->map(fn ($v) => (int) $v)->all());
        $this->assertSame([(int) $rumana->id, (int) $mitu->id], $booked->pluck('professional_id')->map(fn ($v) => (int) $v)->all());
        // ⓘ পরপর: দ্বিতীয়টা প্রথমটার শেষে বা তার পরে শুরু
        $this->assertGreaterThanOrEqual(Carbon::parse((string) $booked[0]->ends_at)->getTimestamp(), Carbon::parse((string) $booked[1]->starts_at)->getTimestamp());
    }

    public function test_the_old_single_service_post_still_books(): void
    {
        $rumana = $this->pro('Rumana');
        $cut = $this->service('CUT', 30, '500');
        // ⓘ চেনা অতিথি, ফোনে মেলে — নতুন গ্রাহকের কোড বছর ধরে নম্বর নেয়, আর নমুনার অর্থবছর 2028-এ পৌঁছায় না
        //   (bq2: "কাগজের তারিখটা কোনো অর্থবছরের মধ্যে পড়ে না"); এই দাবি পুরনো এক-সেবার পোস্টের, নতুন গ্রাহকের নয়
        Customer::query()->create(['code' => 'BW-D2', 'name_en' => 'Rumi', 'phone' => '01711000078', 'is_active' => true]);

        // ⓘ নতুন অতিথির কোড নম্বর-সিরিজ থেকে — আজকের তারিখে (২০২৮-এ ডেমোর কোনো অর্থবছর নেই, Mac রান bq2); তারপর আবার ২০২৮
        Carbon::setTestNow();
        app(\App\Core\Contracts\CustomerByPhone::class)->forPhone($this->companyId, '01711000078', 'Rumi', $this->branchId);
        Carbon::setTestNow(Carbon::parse('2028-03-05 12:00:00', 'UTC'));

        // ⓘ ফেরালে কারণটাই দেখাক — Mac রান bq1-এ কেবল "0 সারি" দেখা গিয়েছিল
        $this->withoutExceptionHandling();
        $this->post(route('beauty.booking.store'), ['service_id' => $cut->id, 'professional_id' => $rumana->id,
            'starts_at' => '2028-03-06T04:00:00+00:00', 'phone' => '01711000078', 'name' => 'Rumi', 'form_key' => (string) Str::uuid7()])
            ->assertSessionHasNoErrors()->assertRedirect();

        $this->assertSame(1, AppointmentLine::query()->count());
    }
}
