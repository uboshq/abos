<?php

declare(strict_types=1);

namespace Tests\Feature\Modules\Beauty;

use App\Core\Contracts\CustomerByPhone;
use App\Core\Engines\Booking\BookingFlow;
use App\Core\Engines\Retention\RetentionEngine;
use App\Core\Services\SettingsService;
use App\Core\Support\CompanyContext;
use App\Core\Support\DocumentStatus;
use App\Models\Company;
use App\Models\Notification;
use App\Models\SmsOutbox;
use App\Models\User;
use App\Modules\Beauty\Customers\CustomerProfiles;
use App\Modules\Beauty\Models\Appointment;
use App\Modules\Beauty\Models\AppointmentLine;
use App\Modules\Beauty\Models\RetentionSend;
use App\Modules\Beauty\Models\Review;
use App\Modules\Beauty\Models\Service;
use App\Modules\Beauty\Services\BeautyCheckout;
use App\Modules\Customer\Models\Customer;
use App\Modules\Inventory\Models\Product;
use App\Modules\Inventory\Models\Warehouse;
use Carbon\CarbonImmutable;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

/**
 * ⭐ বিউটি B4 — গ্রাহক ধরে রাখা ([[RetentionEngine]], [[BeautyRetentionSource]], দরজা BeautyReviewDoor):
 * - চালু না করলে কিছুই যায় না; চালু করলে বিলের পরে মতামতের লিংক একবারই, SMS কেবল আউটবক্সে;
 * - লিংকে ১–৫ তারা একবার; কম তারা ম্যানেজারের নোটিশে; অচেনা বা মেয়াদ-পেরোনো টোকেন ৪০৪;
 * - আবার বুকিং, জন্মদিন আর হারানো গ্রাহককে ডাকা বিজ্ঞাপন — সম্মতি ছাড়া যায় না, কারণ লেখা থাকে।
 */
final class AGuestIsAskedRemindedGreetedAndCalledBackOnlyWithConsentTest extends TestCase
{
    use RefreshDatabase;

    private int $branch;

    private int $companyId;

    private User $owner;

    private Service $service;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DemoSeeder::class);
        $company = Company::query()->where('code', 'TDEPOT')->firstOrFail();
        $this->branch = (int) $company->defaultBranch()?->id;
        CompanyContext::set($company->id, $this->branch);
        $this->companyId = (int) $company->id;
        $this->owner = User::query()->where('email', 'owner@abos.test')->firstOrFail();
        $this->actingAs($this->owner);
        app(SettingsService::class)->set('beauty.enabled', true);

        $product = Product::query()->create(['code' => 'BW-CUT-RTX', 'name_en' => 'Haircut RTX', 'is_service' => true, 'sale_price' => '800',
            'status' => DocumentStatus::CONFIRMED, 'is_active' => true]);
        $this->service = Service::query()->forceCreate(['company_id' => $company->id, 'code' => 'CUT-RTX', 'name_en' => 'Haircut RTX',
            'duration_min' => 45, 'price' => '800', 'product_id' => $product->id, 'rebook_days' => 30]);
    }

    private function guest(string $phone, string $name): Customer
    {
        // ⓘ আগের অনুরোধ (বেরিয়ে-যাওয়া অতিথির পাতা) কোম্পানির প্রসঙ্গ মুছে দেয় — আবার বসানো
        CompanyContext::set($this->companyId, $this->branch);

        return Customer::query()->findOrFail(app(CustomerByPhone::class)->forPhone($this->companyId, $phone, $name, $this->branch));
    }

    private function visit(Customer $guest, Carbon $at, bool $billed = false): Appointment
    {
        $booking = Appointment::query()->forceCreate([
            'company_id' => CompanyContext::id(), 'branch_id' => $this->branch, 'channel' => 'desk',
            'state' => $billed ? BookingFlow::IN_SERVICE : BookingFlow::COMPLETED, 'customer_id' => $guest->id,
            'starts_at' => $at, 'ends_at' => $at->copy()->addMinutes(45),
        ]);
        AppointmentLine::query()->forceCreate(['company_id' => CompanyContext::id(), 'appointment_id' => $booking->id, 'service_id' => $this->service->id,
            'starts_at' => $at, 'ends_at' => $at->copy()->addMinutes(45), 'price' => '800']);
        if ($billed) {
            app(BeautyCheckout::class)->billBooking((int) $booking->id, (int) Warehouse::query()->where('is_default', true)->value('id'));
        }

        return $booking->fresh();
    }

    private function noon(int $daysAhead = 0): CarbonImmutable
    {
        return CarbonImmutable::today()->addDays($daysAhead)->setTime(12, 0);
    }

    public function test_the_review_link_goes_once_after_the_bill_and_a_low_rating_warns_the_manager(): void
    {
        $guest = $this->guest('01719000331', 'Rima RTX');
        $booking = $this->visit($guest, Carbon::now()->subHour(), billed: true);
        $engine = app(RetentionEngine::class);

        $this->assertSame([], $engine->run(RetentionEngine::REVIEW, CarbonImmutable::now()->addHours(4)), 'off by default — nothing goes');

        app(SettingsService::class)->set('beauty.retention.review', true);
        $this->assertSame([], $engine->run(RetentionEngine::REVIEW, CarbonImmutable::now()->addHour()), 'not before the hours after the bill');
        $this->assertSame(['sent' => 1], $engine->run(RetentionEngine::REVIEW, CarbonImmutable::now()->addHours(4)));
        $this->assertSame([], $engine->run(RetentionEngine::REVIEW, CarbonImmutable::now()->addHours(5)), 'once per visit');

        $sms = SmsOutbox::query()->where('source', 'ret.review')->sole();
        $this->assertSame(1, preg_match('#/review/([A-Za-z0-9]{40})#', (string) $sms->body, $m), 'the SMS carries the link');
        $review = Review::query()->where('appointment_id', $booking->id)->sole();
        $this->assertNull($review->answered_at);

        auth()->logout();
        $this->get(route('beauty.public.review', $m[1]))->assertOk()->assertSee('data-review-form', false)->assertDontSee('Rima RTX');
        $this->post(route('beauty.public.review.answer', $m[1]), ['rating' => 1, 'comment' => 'Waited long RTX'])->assertRedirect();
        $this->assertSame(1, (int) $review->fresh()->rating);
        $this->assertTrue(Notification::query()->where('user_id', $this->owner->id)->where('type', 'beauty.bad_review')->exists(), 'the manager hears of it');
        $this->post(route('beauty.public.review.answer', $m[1]), ['rating' => 5])->assertSessionHasErrors('rating');
        $this->get(route('beauty.public.review', $m[1]))->assertOk()->assertSee('data-review-thanks', false);
        $this->get(route('beauty.public.review', $m[1]))->assertOk()->assertDontSee('data-review-google', false);

        // ⭐ পরিকল্পনা ৭৫: শাখার গুগল রিভিউর লিংক — ⛔ এক তারা দেওয়া অতিথিও দেখেন (কেবল খুশিদের নয়; review gating নয়)
        // the guest pages above cleared the company context, so the company is named here (company_id is guarded)
        \App\Modules\Beauty\Models\BranchProfile::query()->withoutGlobalScopes()->firstOrNew(['branch_id' => $review->branch_id])
            ->forceFill(['company_id' => $review->company_id, 'google_review_url' => 'https://g.page/r/RTX-shop/review'])->save();
        $this->get(route('beauty.public.review', $m[1]))->assertOk()->assertSee('data-review-google', false)->assertSee('https://g.page/r/RTX-shop/review', false);

        $this->actingAs($this->owner)->get(route('beauty.review.index', ['bad' => 1]))->assertOk()->assertSee('Waited long RTX');
    }

    public function test_the_review_door_shuts_for_an_unknown_or_stale_link(): void
    {
        // BeautyReviewDoor — an unknown token and one asked over 30 days ago without an answer are both 404
        auth()->logout();
        $this->get('/review/'.str_repeat('Z', 40))->assertNotFound();

        $guest = $this->guest('01719000332', 'Stale RTX');
        $booking = $this->visit($guest, Carbon::now()->subDays(40));
        $token = str_repeat('q', 40);
        Review::query()->create(['branch_id' => $this->branch, 'customer_id' => $guest->id, 'appointment_id' => $booking->id,
            'token_hash' => hash('sha256', $token), 'asked_at' => now()->subDays(31)]);
        $this->get('/review/'.$token)->assertNotFound();
        $this->post('/review/'.$token, ['rating' => 5])->assertNotFound();
    }

    public function test_a_rebooking_reminder_and_a_birthday_greeting_go_only_with_sms_consent(): void
    {
        $settings = app(SettingsService::class);
        $settings->set('beauty.retention.rebook', true);
        $settings->set('beauty.retention.greet', true);
        $yes = $this->guest('01719000333', 'Yes RTX');
        $no = $this->guest('01719000334', 'No RTX');
        app(CustomerProfiles::class)->consent((int) $yes->id, 'sms', true, 'reception', $this->branch, (int) $this->owner->id);
        foreach ([$yes, $no] as $g) {
            $this->visit($g, Carbon::today()->subDays(31)->setTime(11, 0));
        }
        $engine = app(RetentionEngine::class);

        $this->assertSame([], $engine->run(RetentionEngine::REBOOK, CarbonImmutable::today()->setTime(23, 0)), 'no advertising at night');
        $this->assertSame(['sent' => 1, 'no_consent' => 1], $engine->run(RetentionEngine::REBOOK, $this->noon()));
        $this->assertSame(1, SmsOutbox::query()->where('source', 'ret.rebook')->count());
        $this->assertSame('no_consent', RetentionSend::query()->where('customer_id', $no->id)->value('outcome'));
        $this->assertSame([], $engine->run(RetentionEngine::REBOOK, $this->noon()), 'each reminder once');

        $yes->forceFill(['birth_date' => CarbonImmutable::today()->subYears(30)->toDateString()])->save();
        $this->assertSame(['sent' => 1], $engine->run(RetentionEngine::GREETING, $this->noon()));
        $this->assertSame(1, SmsOutbox::query()->where('source', 'ret.greeting')->count());
    }

    public function test_lapsed_guests_are_listed_by_band_and_called_in_one_click_with_consent_only(): void
    {
        $yes = $this->guest('01719000335', 'Gone YES RTX');
        $no = $this->guest('01719000336', 'Gone NO RTX');
        $back = $this->guest('01719000337', 'Booked RTX');
        app(CustomerProfiles::class)->consent((int) $yes->id, 'sms', true, 'reception', $this->branch, (int) $this->owner->id);
        foreach ([$yes, $no, $back] as $g) {
            $this->visit($g, Carbon::today()->subDays(70)->setTime(11, 0));
        }
        Appointment::query()->forceCreate(['company_id' => CompanyContext::id(), 'branch_id' => $this->branch, 'channel' => 'desk',
            'state' => BookingFlow::CONFIRMED, 'customer_id' => $back->id, 'starts_at' => Carbon::tomorrow()->setTime(11, 0), 'ends_at' => Carbon::tomorrow()->setTime(12, 0)]);

        $this->get(route('beauty.lapsed.index', ['band' => 60]))->assertOk()->assertSee('Gone YES RTX')->assertSee('Gone NO RTX')->assertDontSee('Booked RTX');
        $this->get(route('beauty.lapsed.index', ['band' => 90]))->assertOk()->assertDontSee('Gone YES RTX');

        $this->post(route('beauty.lapsed.call'), ['band' => 60, 'body' => 'We miss you RTX'])->assertSessionHasNoErrors();
        $this->assertSame(1, SmsOutbox::query()->where('source', 'ret.lapsed')->count(), 'only the guest who agreed');
        $this->post(route('beauty.lapsed.call'), ['band' => 60, 'body' => 'We miss you RTX'])->assertSessionHasNoErrors();
        $this->assertSame(1, SmsOutbox::query()->where('source', 'ret.lapsed')->count(), 'a second click the same day sends nothing');
    }
}
