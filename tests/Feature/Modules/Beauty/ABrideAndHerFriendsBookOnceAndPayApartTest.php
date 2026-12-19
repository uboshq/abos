<?php

declare(strict_types=1);

namespace Tests\Feature\Modules\Beauty;

use App\Core\Engines\Booking\BookingFlow;
use App\Core\Support\CompanyContext;
use App\Core\Support\DocumentStatus;
use App\Models\Company;
use App\Models\User;
use App\Modules\Beauty\Models\Appointment;
use App\Modules\Beauty\Models\AppointmentLine;
use App\Modules\Beauty\Models\Professional;
use App\Modules\Beauty\Models\Service;
use App\Modules\Beauty\Services\BeautyCheckout;
use App\Modules\Customer\Models\Customer;
use App\Modules\Inventory\Models\Product;
use App\Modules\Inventory\Models\Warehouse;
use Carbon\CarbonImmutable;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

/**
 * ⭐ বিউটি — দলের বুকিং (বিয়ে/অনুষ্ঠান; abos-64): [[\App\Modules\Beauty\Http\Controllers\GroupBookingController]] আর অতিথি ধরে বিল।
 *
 * দাবি:
 * - ডেস্ক থেকে এক বুকিংয়ে তিন অতিথি, প্রত্যেকের নিজের সেবা আর কর্মী; "একসাথে" = সবার শুরু একই সময়ে, "পরপর" = একজনের পরে আরেকজন।
 * - বুকিং BookingEngine দিয়েই (একটা বুকিং, যোগাযোগের ফোনের গ্রাহক); একই ফর্ম দুবার জমা পড়লে একটাই।
 * - একজন অতিথি বা একসাথে মোডে একজনের দুই সেবা — ফেরত।
 * - বিল ভাগে: একজন অতিথির বিল শুধু তাঁর লাইন নেয়, বুকিং চলতে থাকে; শেষ জনের বিলে বুকিং "completed"; আর কিছু বাকি নেই।
 */
final class ABrideAndHerFriendsBookOnceAndPayApartTest extends TestCase
{
    use RefreshDatabase;

    private int $companyId;

    private int $branchId;

    /** @var array<string, Professional> */
    private array $pro = [];

    private Service $makeup;

    private Service $hair;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DemoSeeder::class);
        $company = Company::query()->where('code', 'TDEPOT')->firstOrFail();
        $this->companyId = (int) $company->id;
        $this->branchId = (int) $company->defaultBranch()->id;
        CompanyContext::set($this->companyId, $this->branchId);
        app(\App\Core\Services\SettingsService::class)->set('beauty.enabled', true);
        $this->actingAs(User::query()->where('email', 'owner@abos.test')->firstOrFail());
        DB::table('bw_branch_profiles')->insert([
            'company_id' => $this->companyId, 'branch_id' => $this->branchId, 'timezone' => 'Asia/Dhaka', 'currency' => 'BDT',
            'opens' => json_encode(array_fill_keys(['0', '1', '2', '3', '4', '5', '6'], [['10:00', '20:00']])),
            'public_id' => (string) Str::uuid7(), 'created_at' => now(), 'updated_at' => now(),
        ]);
        foreach (['Rumana', 'Tania', 'Mitu'] as $name) {
            $this->pro[$name] = Professional::query()->create(['display_name' => $name, 'home_branch_id' => $this->branchId]);
            DB::table('bw_shifts')->insert(['company_id' => $this->companyId, 'professional_id' => $this->pro[$name]->id, 'branch_id' => $this->branchId,
                'date' => '2028-03-06', 'start' => '10:00', 'end' => '20:00', 'breaks' => json_encode([]),
                'public_id' => (string) Str::uuid7(), 'created_at' => now(), 'updated_at' => now()]);
        }
        $this->makeup = $this->service('MAKEUP', 'Bridal makeup', 90, '8000');
        $this->hair = $this->service('HAIR', 'Party hair', 60, '2500');
    }

    private function service(string $code, string $name, int $minutes, string $price): Service
    {
        $product = Product::query()->create(['code' => 'BW-'.$code, 'name_en' => $name, 'is_service' => true, 'sale_price' => $price,
            'status' => DocumentStatus::CONFIRMED, 'is_active' => true]);

        return Service::query()->create(['code' => $code, 'name_en' => $name, 'duration_min' => $minutes, 'price' => $price, 'product_id' => $product->id]);
    }

    /** @return array<string, mixed> */
    private function form(string $mode, string $key, ?array $guests = null): array
    {
        return [
            'group_name' => 'Rina wedding', 'phone' => (string) Customer::query()->whereNotNull('phone')->where('phone', '!=', '')->orderBy('id')->value('phone'),
            'date' => '2028-03-06', 'time' => '11:00', 'mode' => $mode, 'form_key' => $key,
            'guests' => $guests ?? [
                ['guest_name' => 'Rina', 'service_id' => $this->makeup->id, 'professional_id' => $this->pro['Rumana']->id],
                ['guest_name' => 'Sumi', 'service_id' => $this->hair->id, 'professional_id' => $this->pro['Tania']->id],
                ['guest_name' => 'Lata', 'service_id' => $this->hair->id, 'professional_id' => $this->pro['Mitu']->id],
                ['guest_name' => '', 'service_id' => '', 'professional_id' => ''],
            ],
        ];
    }

    /** @return list<AppointmentLine> */
    private function lines(int $bookingId): array
    {
        return AppointmentLine::query()->where('appointment_id', $bookingId)->orderBy('id')->get()->all();
    }

    public function test_three_guests_book_together_once_with_their_own_service_and_professional(): void
    {
        $this->get(route('beauty.group.index'))->assertOk()->assertSee('data-group-add', false);
        $this->post(route('beauty.group.store'), $this->form('together', 'g-1'))->assertSessionHasNoErrors()->assertRedirect(route('beauty.group.index'));
        $this->post(route('beauty.group.store'), $this->form('together', 'g-1'))->assertSessionHasNoErrors();

        $bookings = Appointment::query()->where('group_name', 'Rina wedding')->get();
        $this->assertCount(1, $bookings, 'একই ফর্ম দুবার — একটাই বুকিং');
        $booking = $bookings->first();
        $this->assertSame('together', $booking->group_mode);
        $this->assertNotNull($booking->customer_id, 'যোগাযোগের ফোনের গ্রাহক');
        $lines = $this->lines((int) $booking->id);
        $this->assertSame(['Rina', 'Sumi', 'Lata'], array_map(fn ($l) => $l->guest_name, $lines));
        $this->assertSame([$this->pro['Rumana']->id, $this->pro['Tania']->id, $this->pro['Mitu']->id], array_map(fn ($l) => (int) $l->professional_id, $lines));
        $this->assertSame(1, count(array_unique(array_map(fn ($l) => (string) $l->getRawOriginal('starts_at'), $lines))), 'একসাথে — সবার শুরু একই');
        $this->assertSame('2028-03-06 05:00:00', CarbonImmutable::parse((string) $lines[0]->getRawOriginal('starts_at'))->format('Y-m-d H:i:s'), 'ঢাকা ১১টা = UTC ৫টা');

        $this->get(route('beauty.group.index'))->assertOk()->assertSee('data-group-actions="'.$booking->id.'"', false)->assertSee('Sumi');
    }

    public function test_one_after_another_runs_in_turn_and_bad_groups_are_refused(): void
    {
        $this->post(route('beauty.group.store'), $this->form('sequential', 'g-2', [
            ['guest_name' => 'Rina', 'service_id' => $this->makeup->id, 'professional_id' => $this->pro['Rumana']->id],
            ['guest_name' => 'Sumi', 'service_id' => $this->hair->id, 'professional_id' => $this->pro['Rumana']->id],
        ]))->assertSessionHasNoErrors();
        $lines = $this->lines((int) Appointment::query()->where('group_name', 'Rina wedding')->value('id'));
        $this->assertSame('sequential', Appointment::query()->where('group_name', 'Rina wedding')->value('group_mode'));
        $this->assertSame((string) $lines[0]->getRawOriginal('ends_at'), (string) $lines[1]->getRawOriginal('starts_at'), 'পরপর — দ্বিতীয়জন প্রথমজনের শেষে');

        $this->post(route('beauty.group.store'), $this->form('together', 'g-3', [
            ['guest_name' => 'Rina', 'service_id' => $this->makeup->id],
        ]))->assertSessionHasErrors('guests');
        $this->post(route('beauty.group.store'), $this->form('together', 'g-4', [
            ['guest_name' => 'Rina', 'service_id' => $this->makeup->id],
            ['guest_name' => 'Rina', 'service_id' => $this->hair->id],
            ['guest_name' => 'Sumi', 'service_id' => $this->hair->id],
        ]))->assertSessionHasErrors('guests');
        $this->post(route('beauty.group.store'), $this->form('together', 'g-5', [
            ['guest_name' => 'Rina', 'service_id' => $this->makeup->id],
            ['guest_name' => 'Sumi', 'service_id' => ''],
        ]))->assertSessionHasErrors('guests.1.service_id');
        $this->assertSame(1, Appointment::query()->where('group_name', 'Rina wedding')->count());
    }

    public function test_the_bride_pays_apart_and_the_last_bill_closes_the_booking(): void
    {
        $this->post(route('beauty.group.store'), $this->form('together', 'g-6'))->assertSessionHasNoErrors();
        $id = (int) Appointment::query()->where('group_name', 'Rina wedding')->value('id');
        app(BookingFlow::class)->move($id, BookingFlow::ARRIVED, null);
        app(BookingFlow::class)->move($id, BookingFlow::IN_SERVICE, null);
        $warehouse = (int) Warehouse::query()->where('is_default', true)->value('id');

        $this->get(route('beauty.checkout.booking', Appointment::query()->findOrFail($id)->public_id))->assertOk()->assertSee('data-checkout-guest', false)->assertSee('Lata');

        $bride = app(BeautyCheckout::class)->billBooking($id, $warehouse, guest: 'Rina');
        $this->assertFalse($bride['done']);
        $this->assertSame(BookingFlow::IN_SERVICE, Appointment::query()->find($id)->state, 'বাকিরা এখনো চেয়ারে');
        $this->assertNull(Appointment::query()->find($id)->sales_invoice_id);
        $this->assertSame(1, $bride['invoice']->lines()->count(), 'কেবল কনের মেকআপ');
        $lines = $this->lines($id);
        $this->assertSame((int) $bride['invoice']->id, (int) $lines[0]->sales_invoice_id);
        $this->assertNull($lines[1]->sales_invoice_id);

        $this->get(route('beauty.checkout.booking', Appointment::query()->findOrFail($id)->public_id))->assertOk()->assertSee('data-checkout-line-guest>Sumi', false)->assertDontSee('data-checkout-line-guest>Rina', false);

        $rest = app(BeautyCheckout::class)->billBooking($id, $warehouse);
        $this->assertTrue($rest['done']);
        $this->assertSame(2, $rest['invoice']->lines()->count(), 'সুমি আর লতা একসাথে');
        $booking = Appointment::query()->find($id);
        $this->assertSame(BookingFlow::COMPLETED, $booking->state);
        $this->assertSame((int) $rest['invoice']->id, (int) $booking->sales_invoice_id);
        $this->assertSame(0, AppointmentLine::query()->where('appointment_id', $id)->whereNull('sales_invoice_id')->count());

        $this->expectException(ValidationException::class);
        app(BeautyCheckout::class)->billBooking($id, $warehouse, guest: 'Rina');
    }
}
