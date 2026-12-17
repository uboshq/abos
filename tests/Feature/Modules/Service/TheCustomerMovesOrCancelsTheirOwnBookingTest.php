<?php

declare(strict_types=1);

namespace Tests\Feature\Modules\Service;

use App\Core\Services\SettingsService;
use App\Core\Support\CompanyContext;
use App\Models\Company;
use App\Modules\Service\Models\Booking;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * ⭐ ১৯ ডিসেম্বর ২০২৬ — সার্ভিসের ফাঁক ৩৯: গ্রাহক নিজের লিংক থেকে অনুরোধের দিন বদলান বা বাতিল করেন ([[BookingDesk::change()]]).
 *
 * ⓘ যা ধরে: জমার পরে নিজের পাতায় যায়, চাবি লুকোনো; ভুল চাবি 404; দিন বদলায়, ভরা বেলায় নয়; বাতিল করলে বেলা খালি হয়;
 *   দোকান হাত দেওয়ার পরে আর বদলানো যায় না।
 */
final class TheCustomerMovesOrCancelsTheirOwnBookingTest extends TestCase
{
    use RefreshDatabase;

    private string $code;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DemoSeeder::class);
        $company = Company::query()->where('code', 'TDEPOT')->firstOrFail();
        $this->code = strtolower((string) $company->code);
        CompanyContext::set($company->id, $company->defaultBranch()?->id);
        $settings = app(SettingsService::class);
        $settings->set('service.enabled', true);
        $settings->set('service.booking.enabled', true);
        $settings->set('service.sms.on_intake', false);
        $settings->set('service.booking.per_slot', 1);
    }

    public function test_the_customer_lands_on_their_own_page_and_moves_the_day(): void
    {
        $booking = $this->book('01711000001', now()->addDays(2)->toDateString());
        $this->assertSame(40, strlen((string) $booking->manage_token));
        $this->assertArrayNotHasKey('manage_token', $booking->toArray());

        $this->get(route('service.book.mine', ['company' => $this->code, 'token' => $booking->manage_token]))->assertOk()->assertSee('Rahim');
        $this->get(route('service.book.mine', ['company' => $this->code, 'token' => str_repeat('a', 40)]))->assertNotFound();

        $day = now()->addDays(3)->toDateString();
        $this->post(route('service.book.change', ['company' => $this->code, 'token' => $booking->manage_token]), ['preferred_on' => $day, 'preferred_slot' => 'evening'])
            ->assertRedirect()->assertSessionHasNoErrors();
        $this->assertSame($day, $booking->fresh()->preferred_on->toDateString());
        $this->assertSame('evening', $booking->fresh()->preferred_slot);
    }

    public function test_a_full_slot_is_refused_and_a_cancel_frees_it(): void
    {
        $day = now()->addDays(2)->toDateString();
        $first = $this->book('01711000002', $day);
        $second = $this->book('01711000003', now()->addDays(4)->toDateString());

        $this->post(route('service.book.change', ['company' => $this->code, 'token' => $second->manage_token]), ['preferred_on' => $day, 'preferred_slot' => 'morning'])
            ->assertSessionHasErrors('preferred_slot');

        $this->post(route('service.book.cancel', ['company' => $this->code, 'token' => $first->manage_token]))->assertRedirect()->assertSessionHasNoErrors();
        $this->assertSame(Booking::CANCELLED, $first->fresh()->state);

        $this->post(route('service.book.change', ['company' => $this->code, 'token' => $second->manage_token]), ['preferred_on' => $day, 'preferred_slot' => 'morning'])
            ->assertSessionHasNoErrors();
    }

    public function test_once_the_shop_has_it_the_customer_cannot_change_it(): void
    {
        $booking = $this->book('01711000004', now()->addDays(2)->toDateString());
        $booking->forceFill(['state' => Booking::ACCEPTED])->save();

        $this->post(route('service.book.cancel', ['company' => $this->code, 'token' => $booking->manage_token]))->assertSessionHasErrors('preferred_on');
        $this->assertSame(Booking::ACCEPTED, $booking->fresh()->state);
    }

    private function book(string $phone, string $day): Booking
    {
        $this->post(route('service.book.store', ['company' => $this->code]), [
            'name' => 'Rahim', 'phone' => $phone, 'problem' => 'No charging', 'preferred_on' => $day, 'preferred_slot' => 'morning',
        ])->assertRedirect()->assertSessionHasNoErrors();

        return Booking::query()->latest('id')->firstOrFail();
    }
}
