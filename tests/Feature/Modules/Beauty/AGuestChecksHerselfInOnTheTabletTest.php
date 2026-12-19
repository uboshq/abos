<?php

declare(strict_types=1);

namespace Tests\Feature\Modules\Beauty;

use App\Core\Engines\Booking\BookingEngine;
use App\Core\Engines\Booking\BookingFlow;
use App\Core\Engines\Booking\BookingRequest;
use App\Core\Engines\Consent\ConsentEngine;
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
 * - ডেস্ক চাবি বানালে ট্যাবলেটের পাতা খোলে; রাখা হয় কেবল sha256; নতুন চাবিতে পুরোনোটা ৪০৪, ভুল চাবিও ৪০৪।
 * - আজকের বুকিংয়ের ফোন → বুকিং "arrived" (BookingFlow দিয়ে), বুকিংয়ের কর্মীর ঘণ্টায় খবর; বাধ্যতামূলক ফর্ম বাকি থাকলে সম্মতি খোলে
 *   আর পাতায় পূরণের বোতাম; আবার দিলে "আগেই এসেছেন", দ্বিতীয় সম্মতি নয়।
 * - বুকিং নেই → ওয়াক-ইন টোকেন (উৎস kiosk), ডেস্কের ঘণ্টায় খবর।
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
        $this->seed(DemoSeeder::class);
        $company = Company::query()->where('code', 'TDEPOT')->firstOrFail();
        $this->companyId = (int) $company->id;
        $this->branchId = (int) $company->defaultBranch()->id;
        CompanyContext::set($this->companyId, $this->branchId);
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
    private function booking(int $customerId, User $staff): int
    {
        $tz = 'Asia/Dhaka';
        $form = app(ConsentEngine::class)->saveForm(null, 'Chemical peel', 'Any allergy?', false);
        $service = Service::query()->create(['code' => 'PEEL', 'name_en' => 'Peel', 'duration_min' => 30, 'price' => '2000', 'consent_form_id' => $form]);
        $pro = Professional::query()->create(['display_name' => 'Rumana', 'home_branch_id' => $this->branchId, 'user_id' => $staff->id]);
        $start = CarbonImmutable::now($tz)->startOfHour(); // ⓘ এই ঘণ্টার শুরু — সবসময় আজকের দিনেই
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
        // BeautyKioskDoor: পুরোনো চাবি আর ভুল চাবি — ৪০৪
        $this->get($old)->assertNotFound();
        $this->get(route('beauty.kiosk.show', ['token' => Str::random(40)]))->assertNotFound();
        $this->post(route('beauty.kiosk.check_in', ['token' => $token]), ['phone' => '01711000000'])->assertNotFound();
        $this->get($new)->assertOk();
    }

    public function test_a_booked_guest_is_marked_arrived_her_stylist_is_told_and_the_form_opens_once(): void
    {
        $customer = Customer::query()->whereNotNull('phone')->where('phone', '!=', '')->orderBy('id')->firstOrFail();
        $staff = User::query()->where('company_id', $this->companyId)->where('is_active', true)->whereKeyNot($this->owner->id)->orderBy('id')->firstOrFail();
        $id = $this->booking((int) $customer->id, $staff);
        $url = $this->tabletUrl();
        $this->app['auth']->forgetGuards();
        auth()->logout();

        $this->post($url, ['phone' => (string) $customer->phone])->assertSessionHasNoErrors()->assertRedirect($url);
        $this->assertSame(BookingFlow::ARRIVED, Appointment::query()->withoutGlobalScopes()->find($id)->state);
        $this->assertSame(1, Notification::query()->where('user_id', $staff->id)->where('type', 'beauty.arrived')->count(), 'বুকিংয়ের কর্মীর ঘণ্টায়');
        $consent = Consent::query()->withoutGlobalScopes()->where('appointment_id', $id)->firstOrFail();
        $this->assertNull($consent->signed_at);
        $this->get($url)->assertOk()->assertSee('data-kiosk-result="arrived"', false)->assertSee('data-kiosk-consent', false)
            ->assertDontSee((string) $customer->name(), false)
            ->assertDontSee('/salon/consent/', false); // ⛔ লিংক লেখা নয়, কেবল QR

        $this->post($url, ['phone' => (string) $customer->phone])->assertSessionHasNoErrors();
        $this->get($url)->assertOk()->assertSee('data-kiosk-result="already"', false);
        $this->assertSame(1, Consent::query()->withoutGlobalScopes()->where('appointment_id', $id)->count(), 'দ্বিতীয় সম্মতি নয়');
        $this->assertSame(1, Notification::query()->where('user_id', $staff->id)->where('type', 'beauty.arrived')->count(), 'আগেই এসেছেন — আবার খবর নয়');
    }

    public function test_no_booking_gives_a_walk_in_token_and_tells_the_desk(): void
    {
        $url = $this->tabletUrl();
        $this->app['auth']->forgetGuards();
        auth()->logout();

        $this->post($url, ['phone' => '0199-999-9999', 'name' => 'Nadia', 'services' => 'Brow + Thread'])->assertSessionHasNoErrors();
        $ticket = QueueTicket::query()->withoutGlobalScopes()->where('branch_id', $this->branchId)->latest('id')->firstOrFail();
        $this->assertSame('kiosk', $ticket->source);
        $this->assertSame('Nadia', $ticket->name);
        $this->get($url)->assertOk()->assertSee('data-kiosk-result="ticket"', false)->assertSee($ticket->token());
        $this->assertGreaterThanOrEqual(1, Notification::query()->where('user_id', $this->owner->id)->where('type', 'beauty.arrived')->count(), 'ডেস্কের ঘণ্টায়');

        $this->post($url, ['phone' => '12'])->assertSessionHasErrors('phone');
    }
}
