<?php

declare(strict_types=1);

namespace Tests\Feature\Modules\Beauty;

use App\Core\Engines\Booking\BookingEngine;
use App\Core\Engines\Booking\BookingFlow;
use App\Core\Engines\Booking\BookingRequest;
use App\Core\Engines\Consent\ConsentEngine;
use App\Core\Services\SettingsService;
use App\Core\Support\CompanyContext;
use App\Models\Company;
use App\Models\Notification;
use App\Models\User;
use App\Modules\Beauty\Models\Appointment;
use App\Modules\Beauty\Models\BranchProfile;
use App\Modules\Beauty\Models\Consent;
use App\Modules\Beauty\Models\Professional;
use App\Modules\Beauty\Models\QueueTicket;
use App\Modules\Beauty\Models\Service;
use App\Modules\Beauty\TokenDoors\BeautyKioskDoor;
use App\Modules\Customer\Models\Customer;
use Carbon\CarbonImmutable;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * ⭐ বিউটি — শাখার ট্যাবলেটে নিজে চেক-ইন (কিয়স্ক; abos-64): [[\App\Core\Engines\Kiosk\KioskEngine]] আর [[BeautyKioskDoor]]।
 *
 * দাবি:
 * - ডেস্ক চাবি বানালে ট্যাবলেটের পাতা খোলে; রাখা হয় কেবল sha256; নতুন চাবিতে পুরোনোটা 404, ভুল চাবিও 404।
 * - দুই ধাপ (CO, 19 ডিসেম্বর): ফোন দিলে কিছু বদলায় না — কেবল এখন থেকে 60 মিনিটের মধ্যের বা 15 মিনিট আগে শুরু হওয়া বুকিং,
 *   ঢাকা নাম আর সময়ে ("R*** · 10:30"); "হ্যাঁ, আমি" চাপলে "arrived" (BookingFlow দিয়ে), কর্মীর ঘণ্টায় খবর, বাকি ফর্মের QR;
 *   আবার করলে "আগেই এসেছেন", দ্বিতীয় সম্মতি নয়।
 * - দূরের সময়ের বুকিং বা অচেনা নম্বর → কেবল "পাওয়া যায়নি" (কয়টা, কার — কিছু নয়); সেখান থেকে ওয়াক-ইন টোকেন (উৎস kiosk), ডেস্কের ঘণ্টায় খবর।
 * - পাতায় অন্য কারো নাম কখনো নয়।
 */
final class AGuestChecksHerselfInOnTheTabletTest extends TestCase
{
    use RefreshDatabase;

    private int $companyId;

    private int $branchId;

    private User $owner;

    protected function setUp(): void
    {
        parent::setUp();
        // ⓘ দিনের মাঝখানে — "তিন ঘণ্টা পরের" বুকিং সন্ধ্যা ৯টার পরে মাঝরাত পেরিয়ে শিফটের বাইরে যেত, আর SlotTaken (fw2, ২৩ ডিসেম্বর ২০২৬, ২০:৪৫)
        $this->travelTo(CarbonImmutable::now('Asia/Dhaka')->setTime(10, 0));
        $this->seed(DemoSeeder::class);
        $company = Company::query()->where('code', 'TDEPOT')->firstOrFail();
        $this->companyId = (int) $company->id;
        $this->branchId = (int) $company->defaultBranch()->id;
        CompanyContext::set($this->companyId, $this->branchId);
        app(SettingsService::class)->set('beauty.enabled', true);
        $this->owner = User::query()->where('email', 'owner@abos.test')->firstOrFail();
        $this->actingAs($this->owner);
        DB::table('bw_branch_profiles')->insert([
            'company_id' => $this->companyId, 'branch_id' => $this->branchId, 'timezone' => 'Asia/Dhaka', 'currency' => 'BDT',
            'opens' => json_encode(array_fill_keys(['0', '1', '2', '3', '4', '5', '6'], [['00:00', '23:59']])),
            'public_id' => (string) Str::uuid7(), 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    private function tabletUrl(): string
    {
        $to = (string) $this->post(route('beauty.kiosk.key'))->assertSessionHasNoErrors()->headers->get('Location');
        $this->assertMatchesRegularExpression('~/salon/kiosk/[A-Za-z0-9]{40}$~', $to);

        return $to;
    }

    /** আজ, এই ঘণ্টায়, এই গ্রাহকের বুকিং — কর্মী লগইনে বাঁধা, সেবায় বাধ্যতামূলক ফর্ম */
    private function booking(int $customerId, User $staff, int $minutesAhead = 5): int
    {
        $tz = 'Asia/Dhaka';
        $form = app(ConsentEngine::class)->saveForm(null, 'Chemical peel', 'Any allergy?', false);
        $service = Service::query()->create(['code' => 'PEEL', 'name_en' => 'Peel', 'duration_min' => 30, 'price' => '2000', 'consent_form_id' => $form]);
        $pro = Professional::query()->create(['display_name' => 'Rumana', 'home_branch_id' => $this->branchId, 'user_id' => $staff->id]);
        $now = CarbonImmutable::now($tz)->second(0);
        $start = $now->addMinutes($minutesAhead - $now->minute % 5); // ⓘ 5 মিনিটের ঘরে, এখন থেকে প্রায় $minutesAhead মিনিট পরে
        DB::table('bw_shifts')->insert(['company_id' => $this->companyId, 'professional_id' => $pro->id, 'branch_id' => $this->branchId,
            'date' => $start->toDateString(), 'start' => '00:00', 'end' => '23:59', 'breaks' => json_encode([]),
            'public_id' => (string) Str::uuid7(), 'created_at' => now(), 'updated_at' => now()]);

        return app(BookingEngine::class)->book(new BookingRequest($this->companyId, $this->branchId, $customerId, 'desk', $start->utc(),
            [['service_id' => $service->id, 'professional_id' => $pro->id]]), 'kiosk-test');
    }

    public function test_only_the_live_key_opens_the_tablet_and_only_its_hash_is_kept(): void
    {
        $old = $this->tabletUrl();
        $this->get($old)->assertOk()->assertSee('data-kiosk-form', false);
        $token = substr($old, -40);
        $this->assertSame(hash('sha256', $token), BranchProfile::query()->where('branch_id', $this->branchId)->value('kiosk_token_hash'));
        $this->assertSame(0, DB::table('bw_branch_profiles')->where('kiosk_token_hash', $token)->count(), 'চাবি নিজে রাখা হয় না');

        $new = $this->tabletUrl();
        $this->assertNotSame($old, $new);
        // BeautyKioskDoor: পুরোনো চাবি আর ভুল চাবি — 404
        $this->get($old)->assertNotFound();
        $this->get(route('beauty.kiosk.show', ['token' => Str::random(40)]))->assertNotFound();
        $this->post(route('beauty.kiosk.check_in', ['token' => $token]), ['phone' => '01711000000'])->assertNotFound();
        $this->get($new)->assertOk();
    }

    public function test_a_booked_guest_is_marked_arrived_her_stylist_is_told_and_the_form_opens_once(): void
    {
        $customer = Customer::query()->whereNotNull('phone')->where('phone', '!=', '')->orderBy('id')->firstOrFail();
        $staff = User::query()->whereIn('id', DB::table('company_user')->where('company_id', $this->companyId)->where('is_active', true)->select('user_id'))->where('is_active', true)->whereKeyNot($this->owner->id)->orderBy('id')->firstOrFail();
        $id = $this->booking((int) $customer->id, $staff);
        $url = $this->tabletUrl();
        $this->app['auth']->forgetGuards();
        auth()->logout();

        $this->post($url, ['phone' => (string) $customer->phone])->assertSessionHasNoErrors()->assertRedirect($url);
        $this->assertNotSame(BookingFlow::ARRIVED, Appointment::query()->withoutGlobalScopes()->find($id)->state, 'ফোন দিলেই নয় — নিজে বাছলে');
        $masked = mb_strtoupper(mb_substr(trim((string) $customer->name()), 0, 1)).'***';
        $this->get($url)->assertOk()->assertSee('data-kiosk-pick', false)->assertSee($masked)
            ->assertDontSee((string) $customer->name(), false)->assertDontSee('value="'.$id.'"', false);
        $this->post($url.'/pick', ['pick' => 0])->assertSessionHasNoErrors()->assertRedirect($url);
        $this->assertSame(BookingFlow::ARRIVED, Appointment::query()->withoutGlobalScopes()->find($id)->state);
        $this->assertSame(1, Notification::query()->where('user_id', $staff->id)->where('type', 'beauty.arrived')->count(), 'বুকিংয়ের কর্মীর ঘণ্টায়');
        $consent = Consent::query()->withoutGlobalScopes()->where('appointment_id', $id)->firstOrFail();
        $this->assertNull($consent->signed_at);
        $this->get($url)->assertOk()->assertSee('data-kiosk-result="arrived"', false)->assertSee('data-kiosk-consent', false)
            ->assertDontSee((string) $customer->name(), false)
            ->assertDontSee('/salon/consent/', false); // ⛔ লিংক লেখা নয়, কেবল QR

        $this->post($url.'/pick', ['pick' => 0])->assertSessionHasErrors('phone'); // ধাপ শেষ — আবার ফোন থেকে
        $this->post($url, ['phone' => (string) $customer->phone])->assertSessionHasNoErrors();
        $this->post($url.'/pick', ['pick' => 0])->assertSessionHasNoErrors();
        $this->get($url)->assertOk()->assertSee('data-kiosk-result="already"', false);
        $this->assertSame(1, Consent::query()->withoutGlobalScopes()->where('appointment_id', $id)->count(), 'দ্বিতীয় সম্মতি নয়');
        $this->assertSame(1, Notification::query()->where('user_id', $staff->id)->where('type', 'beauty.arrived')->count(), 'আগেই এসেছেন — আবার খবর নয়');
    }

    public function test_no_booking_gives_a_walk_in_token_and_tells_the_desk(): void
    {
        $url = $this->tabletUrl();
        $this->app['auth']->forgetGuards();
        auth()->logout();

        $this->post($url.'/walk-in', ['name' => 'Nadia'])->assertSessionHasErrors('phone'); // ফোন আগে
        $this->post($url, ['phone' => '0199-999-9999'])->assertSessionHasNoErrors();
        $this->get($url)->assertOk()->assertSee('data-kiosk-none', false)->assertDontSee('data-kiosk-pick', false);
        $this->post($url.'/walk-in', ['name' => 'Nadia', 'services' => 'Brow + Thread'])->assertSessionHasNoErrors();
        $ticket = QueueTicket::query()->withoutGlobalScopes()->where('branch_id', $this->branchId)->latest('id')->firstOrFail();
        $this->assertSame('kiosk', $ticket->source);
        $this->assertSame('Nadia', $ticket->name);
        $this->get($url)->assertOk()->assertSee('data-kiosk-result="ticket"', false)->assertSee($ticket->token());
        $this->assertGreaterThanOrEqual(1, Notification::query()->where('user_id', $this->owner->id)->where('type', 'beauty.arrived')->count(), 'ডেস্কের ঘণ্টায়');

        $this->post($url, ['phone' => '12'])->assertSessionHasErrors('phone');
    }

    public function test_a_booking_far_from_now_is_not_found_and_nothing_changes(): void
    {
        $customer = Customer::query()->whereNotNull('phone')->where('phone', '!=', '')->orderBy('id')->firstOrFail();
        $staff = User::query()->whereIn('id', DB::table('company_user')->where('company_id', $this->companyId)->where('is_active', true)->select('user_id'))->where('is_active', true)->whereKeyNot($this->owner->id)->orderBy('id')->firstOrFail();
        $later = $this->booking((int) $customer->id, $staff, 180); // ⓘ তিন ঘণ্টা পরে — 60 মিনিটের বাইরে
        $url = $this->tabletUrl();
        $this->app['auth']->forgetGuards();
        auth()->logout();

        $this->post($url, ['phone' => (string) $customer->phone])->assertSessionHasNoErrors();
        $this->get($url)->assertOk()->assertSee('data-kiosk-none', false)->assertDontSee('data-kiosk-pick', false)
            ->assertDontSee((string) $customer->name(), false);
        $this->post($url.'/pick', ['pick' => 0])->assertSessionHasErrors('phone');
        $this->assertNotSame(BookingFlow::ARRIVED, Appointment::query()->withoutGlobalScopes()->find($later)->state);
        $this->get($url.'?new=1')->assertOk()->assertDontSee('data-kiosk-none', false);

        // BeautyKioskDoor: ধাপ 2-এর দরজাও ভুল চাবিতে 404
        $this->post(route('beauty.kiosk.pick', ['token' => Str::random(40)]), ['pick' => 0])->assertNotFound();
        $this->post(route('beauty.kiosk.walk_in', ['token' => Str::random(40)]), ['name' => 'X'])->assertNotFound();
    }
}
