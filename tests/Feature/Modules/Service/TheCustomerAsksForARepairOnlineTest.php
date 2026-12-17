<?php

declare(strict_types=1);

namespace Tests\Feature\Modules\Service;

use App\Core\Services\SettingsService;
use App\Core\Support\CompanyContext;
use App\Models\Company;
use App\Models\User;
use App\Modules\Service\Models\Booking;
use App\Modules\Service\Models\JobCard;
use App\Modules\Service\Services\BookingDesk;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * ⭐ ১৮ ডিসেম্বর ২০২৬ — অনলাইনে মেরামতের অনুরোধ ([[BookingDesk]])।
 *
 * ⓘ যা ধরে: সেটিং বন্ধ থাকলে পাতা নেই; ফাঁদ-ঘর ভরলে কিছু লেখা হয় না; এক ফোনে দিনে ৩টার বেশি খোলা নয়; "নিন" ভরা জমার ফর্ম খোলে
 *   আর জব জমা হলে অনুরোধ জবে বাঁধা; "না" কারণ ছাড়া নয়, দুবার নয়।
 */
final class TheCustomerAsksForARepairOnlineTest extends TestCase
{
    use RefreshDatabase;

    private Company $company;

    private string $code;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DemoSeeder::class);
        $this->company = Company::query()->where('code', 'TDEPOT')->firstOrFail();
        $this->code = strtolower((string) $this->company->code);
        CompanyContext::set($this->company->id, $this->company->defaultBranch()?->id);
        $settings = app(SettingsService::class);
        $settings->set('service.enabled', true);
        $settings->set('service.sms.on_intake', false);
    }

    public function test_the_page_is_closed_until_the_shop_turns_it_on(): void
    {
        $this->get(route('service.book.form', ['company' => $this->code]))->assertNotFound();

        app(SettingsService::class)->set('service.booking.enabled', true);
        $this->get(route('service.book.form', ['company' => $this->code]))->assertOk()->assertSee(__('service::field.book_button'));
        $this->get(route('service.book.form', ['company' => 'no-such-shop']))->assertNotFound();
    }

    public function test_a_request_is_kept_but_a_robot_and_a_flood_are_not(): void
    {
        app(SettingsService::class)->set('service.booking.enabled', true);
        $form = ['name' => 'Rahim', 'phone' => '01711000000', 'brand' => 'Samsung', 'model' => 'A15', 'problem' => 'No charging'];

        $this->post(route('service.book.store', ['company' => $this->code]), [...$form, 'website' => 'spam.example'])->assertRedirect();
        $this->assertSame(0, Booking::query()->count(), 'ফাঁদ-ঘর ভরা — কিছু লেখা হয় না।');

        $this->post(route('service.book.store', ['company' => $this->code]), $form)->assertRedirect()->assertSessionHasNoErrors();
        $booking = Booking::query()->firstOrFail();
        $this->assertSame((int) $this->company->id, (int) $booking->company_id);
        $this->assertSame(Booking::NEW, $booking->state);

        $desk = app(BookingDesk::class);
        $desk->submit($form, null);
        $desk->submit($form, null);
        $this->expectException(\Illuminate\Validation\ValidationException::class);
        $desk->submit($form, null);
    }

    public function test_taking_it_in_opens_a_filled_intake_and_the_job_closes_the_request(): void
    {
        $this->actingAs(User::query()->where('email', 'owner@abos.test')->firstOrFail());
        $booking = app(BookingDesk::class)->submit(['name' => 'Karim', 'phone' => '01722000000', 'brand' => 'Xiaomi', 'model' => 'Note 12', 'problem' => 'Cracked screen'], null);

        $this->get(route('service.booking.index'))->assertOk()->assertSee('Karim')->assertSee(__('service::field.booking_accept'));
        $to = $this->post(route('service.booking.accept', ['booking' => $booking->id]))->assertRedirect()->headers->get('Location');
        $this->assertStringContainsString('source=online.booking', (string) $to);
        $this->get((string) $to)->assertOk()->assertSee('Karim')->assertSee('Cracked screen');

        $job = JobCard::query()->create([
            'branch_id' => CompanyContext::branchId(), 'document_no' => 'JOB-T-'.uniqid(), 'received_at' => now(), 'intake_kind' => JobCard::OWN_PAID,
            'status' => JobCard::RECEIVED, 'customer_name' => 'Karim', 'customer_phone' => '01722000000', 'device_type' => 'phone', 'problem' => 'Cracked screen',
            'diagnosis_fee' => '0', 'stage_since' => now(), 'source' => JobCard::FROM_BOOKING, 'source_ref' => $booking->public_id,
        ]);
        app(BookingDesk::class)->attach((string) $booking->public_id, $job);

        $this->assertSame(Booking::ACCEPTED, $booking->fresh()->state);
        $this->assertSame((int) $job->id, (int) $booking->fresh()->job_card_id);
        $this->post(route('service.booking.decline', ['booking' => $booking->id]), ['reason' => 'late'])->assertForbidden();
    }

    public function test_declining_needs_a_reason(): void
    {
        $this->actingAs(User::query()->where('email', 'owner@abos.test')->firstOrFail());
        $booking = app(BookingDesk::class)->submit(['name' => 'Jamal', 'phone' => '01733000000', 'problem' => 'Water damage'], null);

        $this->post(route('service.booking.decline', ['booking' => $booking->id]), [])->assertSessionHasErrors('reason');
        $this->post(route('service.booking.decline', ['booking' => $booking->id]), ['reason' => 'We do not repair this model'])->assertRedirect();
        $this->assertSame(Booking::DECLINED, $booking->fresh()->state);
        $this->assertSame('We do not repair this model', $booking->fresh()->decline_reason);
    }
}
