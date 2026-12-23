<?php

declare(strict_types=1);

namespace Tests\Feature\Modules\Beauty;

use App\Core\Contracts\CustomerByPhone;
use App\Core\Security\PublicAddress;
use App\Core\Engines\Booking\BookingFlow;
use App\Core\Services\SettingsService;
use App\Core\Support\CompanyContext;
use App\Core\Support\DocumentStatus;
use App\Models\Company;
use App\Models\User;
use App\Modules\Beauty\Listeners\SendTheRoomChargeWhenTheBillIsConfirmed;
use App\Modules\Beauty\Models\Appointment;
use App\Modules\Beauty\Models\AppointmentLine;
use App\Modules\Beauty\Models\PmsLink;
use App\Modules\Beauty\Models\RoomCharge;
use App\Modules\Beauty\Models\Service;
use App\Modules\Beauty\Pms\RoomCharges;
use App\Modules\Beauty\Services\BeautyCheckout;
use App\Modules\Customer\Models\Customer;
use App\Modules\Inventory\Models\Product;
use App\Modules\Inventory\Models\Warehouse;
use App\Modules\Sales\Events\InvoiceConfirmed;
use App\Modules\Sales\Models\SalesInvoice;
use Carbon\CarbonImmutable;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

/**
 * ⭐ পরিকল্পনার সারি 95 — হোটেলের স্পা, বিল রুমে ([[RoomCharges]]; CO, 19 Dec 2026):
 * - শাখায় ডিফল্ট বন্ধ; চালু হলে বিলের গ্রাহক হোটেল (পাওনা, নগদ নয়), বর্ণনায় রুম আর অতিথি; রুমে অতিথি না মিললে বিলই হয় না;
 * - বিল নিশ্চিত হলে তবেই PMS-এ যায়; না পৌঁছালে আবার, একই চাবি আর HMAC — PMS-এ একবারই;
 * - "হাতে মেলানো" ড্রাইভার কিছু পাঠায় না, দিন-শেষের তালিকায় হাতে "গৃহীত"; PMS-এর HMAC-চিহ্নসহ ফিরতি খবর;
 * - প্রতিষ্ঠানের নামে আর রুমে একসাথে নয়; সংযোগের পাতা কেবল চাবিধারীর।
 */
final class TheSpaBillGoesToTheHotelRoomTest extends TestCase
{
    use RefreshDatabase;

    private const PMS = 'https://pms.example.test/api';

    private const SECRET = 'spa-room-secret-0123456789';

    private int $branch;

    private Service $service;

    private Customer $hotel;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DemoSeeder::class);
        $company = Company::query()->where('code', 'TDEPOT')->firstOrFail();
        $this->branch = (int) $company->defaultBranch()?->id;
        CompanyContext::set($company->id, $this->branch);
        $this->actingAs(User::query()->where('email', 'owner@abos.test')->firstOrFail());
        app(SettingsService::class)->set('beauty.enabled', true);
        // ⓘ পরীক্ষায় DNS নেই — PMS-এর নাম সাধারণ ইন্টারনেটের একটা IP ([[PublicAddress]])
        PublicAddress::$resolver = fn (string $host): array => ['93.184.216.34'];

        $product = Product::query()->create(['code' => 'BW-SPA-RM', 'name_en' => 'Massage RM', 'is_service' => true, 'sale_price' => '2500',
            'status' => DocumentStatus::CONFIRMED, 'is_active' => true]);
        $this->service = Service::query()->forceCreate(['company_id' => $company->id, 'code' => 'SPA-RM', 'name_en' => 'Massage RM',
            'duration_min' => 60, 'price' => '2500', 'product_id' => $product->id]);
        $this->hotel = Customer::query()->findOrFail(app(CustomerByPhone::class)->forPhone(CompanyContext::id(), '01719000951', 'Grand Hotel RM', $this->branch));
    }

    protected function tearDown(): void
    {
        PublicAddress::$resolver = null;
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function booking(int $hour): Appointment
    {
        $guest = Customer::query()->findOrFail(app(CustomerByPhone::class)->forPhone(CompanyContext::id(), '01719000952', 'Mr Rahman RM', $this->branch));
        $at = CarbonImmutable::today()->setTime($hour, 0)->utc();
        $booking = Appointment::query()->forceCreate(['company_id' => CompanyContext::id(), 'branch_id' => $this->branch, 'channel' => 'desk',
            'state' => BookingFlow::IN_SERVICE, 'customer_id' => $guest->id, 'starts_at' => $at, 'ends_at' => $at->addMinutes(60)]);
        AppointmentLine::query()->forceCreate(['company_id' => CompanyContext::id(), 'appointment_id' => $booking->id, 'service_id' => $this->service->id,
            'starts_at' => $at, 'ends_at' => $at->addMinutes(60), 'price' => '2500']);

        return $booking;
    }

    private function warehouse(): int
    {
        return (int) Warehouse::query()->where('is_default', true)->value('id');
    }

    private function link(string $driver): PmsLink
    {
        $link = app(RoomCharges::class)->linkFor($this->branch);
        $link->forceFill(['enabled' => true, 'driver' => $driver, 'hotel_customer_id' => $this->hotel->id, 'endpoint' => self::PMS, 'secret' => self::SECRET])->save();

        return $link->fresh();
    }

    /** কাউন্টারে নিশ্চিত — Sales-এর ঘটনা, শ্রোতা নিজে */
    private function confirm(int $invoiceId): SalesInvoice
    {
        DB::table('sal_invoices')->where('id', $invoiceId)->update(['status' => DocumentStatus::CONFIRMED, 'parked_at' => null]);
        $invoice = SalesInvoice::query()->findOrFail($invoiceId);
        (new SendTheRoomChargeWhenTheBillIsConfirmed)->handle(InvoiceConfirmed::from($invoice));

        return $invoice;
    }

    private function room(): array
    {
        return ['room_no' => '304', 'guest_name' => 'Mr Rahman RM'];
    }

    public function test_off_by_default_then_the_bill_goes_to_the_hotel_and_reaches_the_pms_once_after_a_failed_try(): void
    {
        $first = $this->booking(10);
        $this->get(route('beauty.checkout.booking', $first->public_id))->assertOk()->assertDontSee('data-checkout-room', false);
        try {
            app(BeautyCheckout::class)->billBooking((int) $first->id, $this->warehouse(), room: $this->room());
            $this->fail('room charges are off unless the branch switches them on');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('room_no', $e->errors());
        }
        $this->assertSame(0, PmsLink::query()->where('enabled', true)->count());

        $this->link(PmsLink::HTTP);
        Http::fake([
            'pms.example.test/api/guests*' => Http::response(['match' => true]),
            'pms.example.test/api/charges' => Http::sequence()->push(['message' => 'busy'], 503)->push(['status' => 'accepted', 'ref' => 'FOLIO-77'], 201),
        ]);
        $this->get(route('beauty.checkout.booking', $first->public_id))->assertOk()->assertSee('data-checkout-room', false);

        $bill = app(BeautyCheckout::class)->billBooking((int) $first->id, $this->warehouse(), room: $this->room());
        $invoice = SalesInvoice::query()->findOrFail((int) $bill['invoice']->id);
        $this->assertSame((int) $this->hotel->id, (int) $invoice->customer_id, 'the bill is the hotel\'s - a receivable, not cash');
        $this->assertStringContainsString(__('beauty::pms.narration', ['room' => '304', 'guest' => 'Mr Rahman RM']), (string) $invoice->narration);
        $charge = RoomCharge::query()->where('sales_invoice_id', $invoice->id)->sole();
        $this->assertSame(RoomCharge::HELD, $charge->state);
        Http::assertNotSent(fn (HttpRequest $r) => str_ends_with($r->url(), '/charges'));

        // ⓘ নিশ্চিত — প্রথম চেষ্টা 503: আবার চেষ্টার অবস্থায়
        $this->confirm((int) $invoice->id);
        $charge->refresh();
        $this->assertSame(RoomCharge::RETRYING, $charge->state);
        $this->assertSame(1, $charge->attempts);
        $this->assertSame((string) $invoice->total, (string) $charge->amount);

        // ⓘ জাল — 10 মিনিট পরে আবার সারিতে; এবার PMS নিল
        Carbon::setTestNow(now()->addMinutes(11));
        $this->artisan('beauty:room-charges-resend')->assertSuccessful();
        $charge->refresh();
        $this->assertSame(RoomCharge::ACCEPTED, $charge->state);
        $this->assertSame('FOLIO-77', $charge->pms_ref);
        $this->assertSame(2, $charge->attempts);

        // ⛔ দুটো চেষ্টায় একই চাবি, আর প্রতিটা HMAC শাখার চাবিতে
        $posts = Http::recorded(fn (HttpRequest $r) => str_ends_with($r->url(), '/charges'));
        $this->assertCount(2, $posts);
        foreach ($posts as [$request]) {
            $this->assertSame($charge->idem_key, $request->header('Idempotency-Key')[0] ?? null);
            $this->assertSame('sha256='.hash_hmac('sha256', $request->body(), self::SECRET), $request->header('X-Signature')[0] ?? null);
            $this->assertSame('304', $request['room']);
        }

        // ⓘ নিশ্চিতের খবর আবার এলেও নতুন কিছু যায় না
        $this->confirm((int) $invoice->id);
        $this->artisan('beauty:room-charges-resend')->assertSuccessful();
        $this->assertCount(2, Http::recorded(fn (HttpRequest $r) => str_ends_with($r->url(), '/charges')));

        $this->get(route('beauty.pms.charges', ['branch' => $this->branch, 'day' => $charge->created_at->toDateString()]))->assertOk()
            ->assertSee('data-room-charge="'.$charge->public_id.'"', false)->assertSee('FOLIO-77');
    }

    public function test_a_guest_who_is_not_in_that_room_gets_no_bill_and_company_and_room_together_are_refused(): void
    {
        $this->link(PmsLink::HTTP);
        Http::fake(['pms.example.test/api/guests*' => Http::response(['match' => false])]);
        $booking = $this->booking(11);
        try {
            app(BeautyCheckout::class)->billBooking((int) $booking->id, $this->warehouse(), room: $this->room());
            $this->fail('the hotel has no such guest in that room');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('room_no', $e->errors());
        }
        try {
            app(BeautyCheckout::class)->billBooking((int) $booking->id, $this->warehouse(), toCompany: true, room: $this->room());
            $this->fail('company and room together');
        } catch (ValidationException) {
        }
        $this->assertNull($booking->fresh()->sales_invoice_id, 'the whole bill rolled back');
        $this->assertSame(0, RoomCharge::query()->count());
    }

    public function test_by_hand_nothing_goes_out_and_the_day_end_list_matches_it(): void
    {
        $this->link(PmsLink::MANUAL);
        Http::fake();
        $booking = $this->booking(12);
        $this->post(route('beauty.checkout.booking.store', $booking->public_id), ['warehouse_id' => $this->warehouse(),
            'room_charge' => '1', 'room_no' => '512', 'guest_name' => 'Ms Akter RM'])->assertRedirect();
        $charge = RoomCharge::query()->sole();
        $this->confirm((int) $charge->sales_invoice_id);
        $charge->refresh();
        $this->assertSame(RoomCharge::SENT, $charge->state, 'by hand: waits for the hotel desk');
        Http::assertNothingSent();

        $this->get(route('beauty.pms.charges', ['branch' => $this->branch, 'day' => $charge->created_at->toDateString()]))->assertOk()
            ->assertSee('data-state="sent"', false)->assertSee('512');
        $this->get(route('beauty.pms.charge', $charge->public_id))->assertOk()->assertSee('data-room-accept', false)->assertSee('data-room-fail', false);

        $this->post(route('beauty.pms.accept', $charge->public_id), ['pms_ref' => 'DESK-5'])->assertRedirect();
        $charge->refresh();
        $this->assertSame(RoomCharge::ACCEPTED, $charge->state);
        $this->assertSame('DESK-5', $charge->pms_ref);
        $this->assertNotNull($charge->settled_by);

        // ⛔ গৃহীত চার্জ আর "ব্যর্থ" নয়, আবার পাঠানোও নয়
        $this->post(route('beauty.pms.fail', $charge->public_id), ['reason' => 'late'])->assertSessionHasErrors('charge');
        $this->post(route('beauty.pms.retry', $charge->public_id))->assertSessionHasErrors('charge');
    }

    public function test_the_pms_reports_back_signed_and_a_bad_signature_changes_nothing(): void
    {
        $link = $this->link(PmsLink::HTTP);
        Http::fake([
            'pms.example.test/api/guests*' => Http::response(['match' => true]),
            'pms.example.test/api/charges' => Http::response(['status' => 'pending', 'ref' => 'Q-9'], 202),
        ]);
        $booking = $this->booking(14);
        $bill = app(BeautyCheckout::class)->billBooking((int) $booking->id, $this->warehouse(), room: $this->room());
        $this->confirm((int) $bill['invoice']->id);
        $charge = RoomCharge::query()->sole();
        $this->assertSame(RoomCharge::SENT, $charge->state);

        $url = route('api.beauty.pms.callback', ['pmsToken' => $link->callback_token]);
        $body = (string) json_encode(['key' => $charge->idem_key, 'status' => 'accepted', 'ref' => 'FOLIO-9']);
        $this->call('POST', $url, [], [], [], ['CONTENT_TYPE' => 'application/json', 'HTTP_X_SIGNATURE' => 'sha256=bad'], $body)->assertStatus(401);
        $this->assertSame(RoomCharge::SENT, $charge->fresh()->state);

        $signed = ['CONTENT_TYPE' => 'application/json', 'HTTP_X_SIGNATURE' => 'sha256='.hash_hmac('sha256', $body, self::SECRET)];
        $this->call('POST', $url, [], [], [], $signed, $body)->assertOk();
        $this->call('POST', $url, [], [], [], $signed, $body)->assertOk();
        $charge->refresh();
        $this->assertSame(RoomCharge::ACCEPTED, $charge->state);
        $this->assertSame('FOLIO-9', $charge->pms_ref);

        $other = (string) json_encode(['key' => 'bwroom-unknown', 'status' => 'accepted']);
        $this->call('POST', $url, [], [], [], ['CONTENT_TYPE' => 'application/json', 'HTTP_X_SIGNATURE' => 'sha256='.hash_hmac('sha256', $other, self::SECRET)], $other)->assertNotFound();
        // PmsCallbackDoor: an unknown hotel key opens nothing
        $this->call('POST', route('api.beauty.pms.callback', ['pmsToken' => 'P'.str_repeat('X', 31)]), [], [], [], $signed, $body)->assertNotFound();
    }

    public function test_the_branch_link_page_keeps_the_secret_hidden_and_starts_off(): void
    {
        $this->get(route('beauty.pms.settings', ['branch' => $this->branch]))->assertOk()->assertSee('data-pms-settings', false);
        $this->post(route('beauty.pms.settings.update'), ['branch' => $this->branch, 'enabled' => '1', 'driver' => 'manual', 'hotel_code' => 'NO-SUCH-CODE'])
            ->assertSessionHasErrors('hotel_code');
        $this->post(route('beauty.pms.settings.update'), ['branch' => $this->branch, 'enabled' => '1', 'driver' => 'http', 'hotel_code' => $this->hotel->code,
            'endpoint' => self::PMS])->assertSessionHasErrors('secret');
        $this->post(route('beauty.pms.settings.update'), ['branch' => $this->branch, 'enabled' => '1', 'driver' => 'http', 'hotel_code' => $this->hotel->code,
            'endpoint' => self::PMS, 'secret' => self::SECRET])->assertRedirect();

        $link = PmsLink::query()->where('branch_id', $this->branch)->sole();
        $this->assertTrue($link->enabled);
        $this->assertSame(self::SECRET, $link->secret);
        $this->assertNotSame(self::SECRET, DB::table('bw_pms_links')->where('id', $link->id)->value('secret'), 'kept encrypted');
        $this->get(route('beauty.pms.settings', ['branch' => $this->branch]))->assertOk()->assertDontSee(self::SECRET);

        // ⓘ ফাঁকা চাবি পাঠালে আগেরটাই থাকে
        $this->post(route('beauty.pms.settings.update'), ['branch' => $this->branch, 'enabled' => '0', 'driver' => 'http', 'hotel_code' => $this->hotel->code,
            'endpoint' => self::PMS])->assertRedirect();
        $this->assertSame(self::SECRET, $link->fresh()->secret);
        $this->assertFalse($link->fresh()->enabled);
    }

    /** ⛔ নিরাপত্তা-নিরীক্ষা, ২৩ ডিসেম্বর ২০২৬ (SSRF): ভেতরের নেটওয়ার্কের ঠিকানা বসে না, আর আগে বসে থাকলেও ডাকা হয় না */
    public function test_a_pms_address_inside_a_private_network_is_neither_saved_nor_called(): void
    {
        PublicAddress::$resolver = fn (string $host): array => ['10.0.0.5'];
        $this->post(route('beauty.pms.settings.update'), ['branch' => $this->branch, 'enabled' => '1', 'driver' => 'http', 'hotel_code' => $this->hotel->code,
            'endpoint' => self::PMS, 'secret' => self::SECRET])->assertSessionHasErrors('endpoint');
        $this->post(route('beauty.pms.settings.update'), ['branch' => $this->branch, 'enabled' => '1', 'driver' => 'http', 'hotel_code' => $this->hotel->code,
            'endpoint' => 'https://169.254.169.254/latest', 'secret' => self::SECRET])->assertSessionHasErrors('endpoint');
        $this->assertSame(0, PmsLink::query()->where('branch_id', $this->branch)->whereNotNull('endpoint')->count());

        // ⓘ আগে বসে থাকা ঠিকানা (বা নামের IP পরে ভেতরে সরল) — ডাকের ঠিক আগে আবার দেখা
        Http::fake();
        $link = $this->link(PmsLink::HTTP);
        $driver = new \App\Modules\Beauty\Pms\Drivers\HttpPmsDriver();
        $this->assertNull($driver->verifyGuest($link, '101', 'Guest'));
        Http::assertNothingSent();
    }

    public function test_seeing_the_list_does_not_let_one_match_resend_or_change_the_link(): void
    {
        $company = (int) CompanyContext::id();
        $viewer = User::factory()->create(['current_company_id' => $company]);
        $viewer->companies()->attach($company, ['is_active' => true]);
        foreach (['beauty.view', 'beauty.pms.view'] as $key) {
            \Spatie\Permission\Models\Permission::findOrCreate($key, 'web');
        }
        $viewer->givePermissionTo(['beauty.view', 'beauty.pms.view']);
        $link = $this->link(PmsLink::MANUAL);
        $charge = RoomCharge::query()->forceCreate(['company_id' => $company, 'branch_id' => $this->branch, 'pms_link_id' => $link->id, 'sales_invoice_id' => 999999,
            'room_no' => '101', 'guest_name' => 'Key RM', 'state' => RoomCharge::FAILED, 'idem_key' => 'bwroom-key-test']);

        $this->actingAs($viewer);
        $this->get(route('beauty.pms.charges', ['branch' => $this->branch]))->assertOk();
        $this->post(route('beauty.pms.retry', $charge->public_id))->assertForbidden();
        $this->post(route('beauty.pms.accept', $charge->public_id))->assertForbidden();
        $this->get(route('beauty.pms.settings'))->assertForbidden();
        $this->assertSame(RoomCharge::FAILED, $charge->fresh()->state);
    }
}
