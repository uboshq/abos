<?php

declare(strict_types=1);

namespace Tests\Feature\Modules\Restaurant;

use App\Core\Services\SettingsService;
use App\Core\Support\CompanyContext;
use App\Models\Company;
use App\Models\User;
use App\Modules\Inventory\Models\Product;
use App\Modules\Restaurant\Models\DiningTable;
use App\Modules\Restaurant\Models\RestOrder;
use App\Modules\Restaurant\Models\TableBooking;
use App\Modules\Restaurant\Services\DeliveryDesk;
use App\Modules\Restaurant\Services\FloorBoard;
use App\Modules\Restaurant\Services\RestaurantOrders;
use App\Modules\Restaurant\Services\TableBookings;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

/**
 * ⭐ ডেলিভারি/নিয়ে যাওয়া আর টেবিল বুকিং (মালিক, ১৭ ডিসেম্বর ২০২৬; [[DeliveryDesk]], [[TableBookings]])।
 *
 * ⓘ যা ধরে: বিল ছাড়া খাবার বের হয় না; রাইডার ছাড়া "বের হলো" নয়; ধাপ লাফায় না; নিয়ে যাওয়ার নিজের ধাপ;
 *   বুকিংয়ে আসনের বেশি অতিথি নয়, একই টেবিলে সময় মিললে নয়, পাশাপাশি সময়ে চলে; বসালে অর্ডার খোলে;
 *   আগামী এক ঘণ্টার বুকিং মেঝেতে "সংরক্ষিত"; পাতাগুলো খোলে আর ফর্ম চলে।
 */
final class TheRiderAndTheBookingWereOnlyPromisesTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    private DiningTable $table;

    private Product $dish;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DemoSeeder::class);
        $company = Company::query()->where('code', 'TDEPOT')->firstOrFail();
        CompanyContext::set($company->id, $company->defaultBranch()?->id);
        $this->owner = User::query()->where('email', 'owner@abos.test')->firstOrFail();
        $this->actingAs($this->owner);
        app(SettingsService::class)->set('restaurant.enabled', true);

        $this->table = DiningTable::query()->create(['company_id' => $company->id, 'branch_id' => CompanyContext::branchId(),
            'code' => 'T2', 'seats' => 4, 'shape' => 'round', 'is_active' => true]);
        $this->dish = Product::query()->orderBy('id')->firstOrFail();
        $this->dish->forceFill(['sale_price' => '450'])->save();
    }

    public function test_food_leaves_only_billed_and_with_a_rider(): void
    {
        $orders = app(RestaurantOrders::class);
        $desk = app(DeliveryDesk::class);
        $order = $orders->open(['kind' => RestOrder::DELIVERY, 'guest_name' => 'Nila', 'guest_phone' => '01700000000', 'delivery_address' => 'Road 5, Dhanmondi'], $this->owner);
        $this->assertSame(DeliveryDesk::PREPARING, $order->delivery_state);
        $orders->addLine($order, $this->dish, '1', 1, null, $this->owner);

        try {
            $desk->advance($order->fresh(), 'Sabbir');
            $this->fail('⛔ বিল ছাড়া খাবার বের হলো।');
        } catch (ValidationException) {
            $this->assertSame(DeliveryDesk::PREPARING, $order->fresh()->delivery_state);
        }

        $orders->bill($order->fresh(), $this->owner);
        try {
            $desk->advance($order->fresh());
            $this->fail('⛔ রাইডার ছাড়া বের হলো।');
        } catch (ValidationException) {
            $this->assertNull($order->fresh()->dispatched_at);
        }

        $desk->advance($order->fresh(), 'Sabbir', '01800000000');
        $order->refresh();
        $this->assertSame(DeliveryDesk::OUT, $order->delivery_state);
        $this->assertSame('Sabbir', $order->rider_name);
        $this->assertNotNull($order->dispatched_at);

        $desk->advance($order);
        $this->assertSame(DeliveryDesk::DELIVERED, $order->fresh()->delivery_state);
        $this->assertNotNull($order->fresh()->delivered_at);
        $this->assertNull($desk->next($order->fresh()), 'পৌঁছানোর পর আর ধাপ নেই।');
    }

    public function test_takeaway_has_its_own_steps(): void
    {
        $orders = app(RestaurantOrders::class);
        $desk = app(DeliveryDesk::class);
        $order = $orders->open(['kind' => RestOrder::TAKEAWAY, 'guest_name' => 'Rana'], $this->owner);
        $orders->addLine($order, $this->dish, '2', 1, null, $this->owner);

        $desk->advance($order->fresh());
        $this->assertSame(DeliveryDesk::READY, $order->fresh()->delivery_state, 'তৈরি হতে বিল লাগে না।');
        $this->expectException(ValidationException::class);
        $desk->advance($order->fresh()); // নিয়ে যাওয়ার আগে বিল লাগে
    }

    public function test_bookings_respect_seats_and_time_and_seating_opens_the_order(): void
    {
        $bookings = app(TableBookings::class);
        $at = now()->addMinutes(30)->startOfMinute();

        try {
            $bookings->book(['guest_name' => 'Big party', 'guest_phone' => '017', 'party_size' => 6, 'starts_at' => $at->toDateTimeString(), 'table_id' => $this->table->id], $this->owner);
            $this->fail('⛔ চার আসনের টেবিলে ছয়জন বুক হলো।');
        } catch (ValidationException) {
            $this->assertSame(0, TableBooking::query()->count());
        }

        $first = $bookings->book(['guest_name' => 'Asha', 'guest_phone' => '017', 'party_size' => 3, 'starts_at' => $at->toDateTimeString(), 'minutes' => 90, 'table_id' => $this->table->id], $this->owner);
        $this->assertSame(FloorBoard::RESERVED, app(FloorBoard::class)->statesFor((int) CompanyContext::branchId())[$this->table->id]);

        try {
            $bookings->book(['guest_name' => 'Clash', 'guest_phone' => '018', 'party_size' => 2, 'starts_at' => $at->copy()->addMinutes(60)->toDateTimeString(), 'table_id' => $this->table->id], $this->owner);
            $this->fail('⛔ একই টেবিলে সময় মিলে দুটো বুকিং।');
        } catch (ValidationException) {
            $this->assertSame(1, TableBooking::query()->count());
        }

        $later = $bookings->book(['guest_name' => 'After', 'guest_phone' => '019', 'party_size' => 2, 'starts_at' => $at->copy()->addMinutes(90)->toDateTimeString(), 'table_id' => $this->table->id], $this->owner);
        $this->assertSame(TableBooking::BOOKED, $later->status, 'পাশাপাশি সময়ে চলে।');

        $order = $bookings->seat($first, $this->owner);
        $this->assertSame(TableBooking::SEATED, $first->fresh()->status);
        $this->assertSame($order->id, $first->fresh()->order_id);
        $this->assertSame([$this->table->id, 3, 'Asha'], [$order->table_id, $order->covers, $order->guest_name]);

        $this->expectException(ValidationException::class);
        $bookings->seat($first->fresh(), $this->owner);
    }

    public function test_the_pages_open_and_the_forms_work(): void
    {
        $this->get(route('restaurant.reservation.index'))->assertOk()->assertSee('data-booking-new', false);
        $this->post(route('restaurant.reservation.store'), ['guest_name' => 'Mina', 'guest_phone' => '01711111111', 'party_size' => 2,
            'date' => today()->toDateString(), 'time' => now()->addHour()->format('H:i'), 'table_id' => $this->table->id])->assertRedirect();
        $booking = TableBooking::query()->firstOrFail();
        $this->get(route('restaurant.reservation.index', ['date' => today()->toDateString()]))->assertSee('data-booking-row="'.$booking->id.'"', false);
        $this->post(route('restaurant.reservation.close', $booking->id), ['status' => 'no_show'])->assertRedirect();
        $this->assertSame(TableBooking::NO_SHOW, $booking->fresh()->status);

        $order = app(RestaurantOrders::class)->open(['kind' => RestOrder::TAKEAWAY, 'guest_name' => 'Rumi'], $this->owner);
        $this->get(route('restaurant.delivery.index'))->assertOk()->assertSee('data-delivery-row="'.$order->order_no.'"', false);
        $this->post(route('restaurant.delivery.advance', $order->id))->assertRedirect();
        $this->assertSame(DeliveryDesk::READY, $order->fresh()->delivery_state);
    }
}
