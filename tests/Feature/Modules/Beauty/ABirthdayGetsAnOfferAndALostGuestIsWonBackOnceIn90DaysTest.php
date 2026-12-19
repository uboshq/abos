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
use App\Models\SmsOutbox;
use App\Models\User;
use App\Modules\Beauty\Customers\CustomerProfiles;
use App\Modules\Beauty\Models\Appointment;
use App\Modules\Beauty\Models\AppointmentLine;
use App\Modules\Beauty\Models\RetentionOffer;
use App\Modules\Beauty\Models\Service;
use App\Modules\Customer\Models\Customer;
use App\Modules\Inventory\Models\Product;
use Carbon\CarbonImmutable;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Permission;
use Tests\TestCase;

/**
 * ⭐ অফার ([[\App\Modules\Beauty\Retention\BeautyOffers]], CO ১৯ ডিসেম্বর ২০২৬):
 * - ডিফল্ট বন্ধ — সেটিং ছাড়া, বা ছাড় না বসালে, কিছু যায় না;
 * - জন্মদিনের `days_before` দিন আগে, SMS-সম্মতি থাকলে তবেই, বছরে একবার (দ্বিতীয় চালানো কিছু পাঠায় না); শেষ দিন = জন্মদিন + মেয়াদ;
 * - ফেরানো: হারানো তালিকা থেকে বাছা গ্রাহক; একজনকে ৯০ দিনে একবার; তালিকার বাইরের public_id বাদ;
 * - অফারের পরে মেয়াদের ভেতরে বুকিং করলে ফলের পর্দায় "ফিরেছেন"; নিজের চাবি `beauty.offer.manage`।
 */
final class ABirthdayGetsAnOfferAndALostGuestIsWonBackOnceIn90DaysTest extends TestCase
{
    use RefreshDatabase;

    private int $branch;

    private User $owner;

    private Service $service;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DemoSeeder::class);
        $company = Company::query()->where('code', 'TDEPOT')->firstOrFail();
        $this->branch = (int) $company->defaultBranch()?->id;
        CompanyContext::set($company->id, $this->branch);
        $this->owner = User::query()->where('email', 'owner@abos.test')->firstOrFail();
        $this->actingAs($this->owner);
        app(SettingsService::class)->set('beauty.enabled', true);

        $product = Product::query()->create(['code' => 'BW-CUT-OFR', 'name_en' => 'Haircut OFR', 'is_service' => true, 'sale_price' => '800',
            'status' => DocumentStatus::CONFIRMED, 'is_active' => true]);
        $this->service = Service::query()->forceCreate(['company_id' => $company->id, 'code' => 'CUT-OFR', 'name_en' => 'Haircut OFR',
            'duration_min' => 45, 'price' => '800', 'product_id' => $product->id]);
    }

    private function guest(string $phone, string $name, bool $consent): Customer
    {
        $guest = Customer::query()->findOrFail(app(CustomerByPhone::class)->forPhone(CompanyContext::id(), $phone, $name, $this->branch));
        if ($consent) {
            app(CustomerProfiles::class)->consent((int) $guest->id, 'sms', true, 'reception', $this->branch, (int) $this->owner->id);
        }

        return $guest;
    }

    private function visit(Customer $guest, CarbonImmutable $at, string $state = BookingFlow::COMPLETED): Appointment
    {
        $booking = Appointment::query()->forceCreate([
            'company_id' => CompanyContext::id(), 'branch_id' => $this->branch, 'channel' => 'desk', 'state' => $state,
            'customer_id' => $guest->id, 'starts_at' => $at, 'ends_at' => $at->addMinutes(45),
        ]);
        AppointmentLine::query()->forceCreate(['company_id' => CompanyContext::id(), 'appointment_id' => $booking->id, 'service_id' => $this->service->id,
            'starts_at' => $at, 'ends_at' => $at->addMinutes(45), 'price' => '800']);

        return $booking;
    }

    public function test_a_birthday_offer_goes_days_before_with_consent_only_and_once_a_year(): void
    {
        $noon = CarbonImmutable::today()->setTime(12, 0);
        $birthday = $noon->startOfDay()->addDays(3);
        $yes = $this->guest('01719000551', 'Yes OFR', true);
        $no = $this->guest('01719000552', 'No OFR', false);
        foreach ([$yes, $no] as $g) {
            $g->forceFill(['birth_date' => $birthday->subYears(28)->toDateString()])->save();
            $this->visit($g, $noon->subDays(20));
        }
        $engine = app(RetentionEngine::class);

        $this->assertSame([], $engine->run(RetentionEngine::OFFER, $noon), 'off by default');
        app(SettingsService::class)->set('beauty.offer.greet.on', true);
        $this->assertSame([], $engine->run(RetentionEngine::OFFER, $noon), 'on, but no discount set — still nothing');

        app(SettingsService::class)->set('beauty.offer.greet.percent', 10);
        app(SettingsService::class)->set('beauty.offer.greet.days_before', 3);
        $this->assertSame([], $engine->run(RetentionEngine::OFFER, $noon->setTime(22, 0)), 'never at night');
        $this->assertSame(['sent' => 1, 'no_consent' => 1], $engine->run(RetentionEngine::OFFER, $noon));
        $this->assertSame(['already' => 2], $engine->run(RetentionEngine::OFFER, $noon->addHour()), 'once a year');

        $sms = SmsOutbox::query()->where('source', 'ret.'.RetentionEngine::OFFER)->sole();
        $this->assertStringContainsString('10%', (string) $sms->body);
        $offer = RetentionOffer::query()->sole();
        $this->assertSame((int) $yes->id, (int) $offer->customer_id);
        $this->assertSame(RetentionOffer::BIRTHDAY, $offer->occasion);
        $this->assertSame(10, $offer->percent);
        $this->assertSame($birthday->addDays(14)->toDateString(), $offer->valid_to->toDateString(), 'runs 14 days past the birthday');
    }

    public function test_a_lost_guest_picked_from_the_list_gets_one_offer_in_90_days_and_booking_counts_as_came_back(): void
    {
        $gone = $this->guest('01719000561', 'Gone OFR', true);
        $this->visit($gone, CarbonImmutable::today()->subDays(100)->setTime(11, 0));
        $stranger = $this->guest('01719000562', 'Fresh OFR', true);
        $this->visit($stranger, CarbonImmutable::today()->subDays(5)->setTime(11, 0));

        $this->post(route('beauty.offer.winback'), ['band' => 90, 'pick' => [$gone->public_id]])->assertSessionHasErrors('pick');
        app(SettingsService::class)->set('beauty.offer.winback.percent', 15);

        // ⓘ তালিকার বাইরের গ্রাহক (৫ দিন আগে এসেছেন) বাছলেও বাদ
        $this->post(route('beauty.offer.winback'), ['band' => 90, 'pick' => [$gone->public_id, $stranger->public_id]])->assertSessionHasNoErrors();
        $this->assertSame(1, SmsOutbox::query()->where('source', 'ret.'.RetentionEngine::WINBACK)->count());
        $this->assertSame((int) $gone->id, (int) RetentionOffer::query()->sole()->customer_id);

        $this->travel(1)->days();
        $this->post(route('beauty.offer.winback'), ['band' => 90, 'pick' => [$gone->public_id]])->assertSessionHasNoErrors();
        $this->assertSame(1, SmsOutbox::query()->where('source', 'ret.'.RetentionEngine::WINBACK)->count(), '⛔ once in 90 days');
        $this->assertSame(1, RetentionOffer::query()->count());

        $this->get(route('beauty.offer.index'))->assertOk()->assertSee('data-offer-returned="no"', false);
        $this->visit($gone, CarbonImmutable::today()->addDays(3)->setTime(11, 0), BookingFlow::CONFIRMED);
        $this->get(route('beauty.offer.index'))->assertOk()
            ->assertSee('data-offer-returned="yes"', false)
            ->assertViewHas('by', fn (array $by): bool => $by[RetentionOffer::LAPSED]['sent'] === 1 && $by[RetentionOffer::LAPSED]['returned'] === 1);
        $this->get(route('beauty.offer.index', ['export' => 'csv']))->assertOk();
    }

    public function test_automatic_win_back_waits_for_its_switch_and_skips_anyone_offered_lately(): void
    {
        $noon = CarbonImmutable::today()->setTime(12, 0);
        $gone = $this->guest('01719000571', 'Auto OFR', true);
        $this->visit($gone, $noon->subDays(100));
        app(SettingsService::class)->set('beauty.offer.winback.percent', 15);
        $engine = app(RetentionEngine::class);

        $this->assertSame([], $engine->run(RetentionEngine::WINBACK, $noon), 'automatic win-back is off by default');
        app(SettingsService::class)->set('beauty.offer.winback.on', true);
        $this->assertSame(['sent' => 1], $engine->run(RetentionEngine::WINBACK, $noon));
        $this->assertSame([], $engine->run(RetentionEngine::WINBACK, $noon->addDays(2)), 'offered lately — not a candidate');
    }

    public function test_the_offer_screens_need_their_own_key(): void
    {
        $company = (int) CompanyContext::id();
        $clerk = User::factory()->create(['current_company_id' => $company]);
        $clerk->companies()->attach($company, ['is_active' => true]);
        foreach (['beauty.view', 'beauty.retention.manage', 'beauty.offer.manage'] as $key) {
            Permission::findOrCreate($key, 'web');
        }
        $clerk->givePermissionTo(['beauty.view', 'beauty.retention.manage']);

        $this->actingAs($clerk)->get(route('beauty.offer.index'))->assertForbidden();
        $this->actingAs($clerk)->post(route('beauty.offer.winback'), ['band' => 90, 'pick' => ['00000000-0000-4000-8000-000000000000']])->assertForbidden();
        $this->actingAs($clerk)->get(route('beauty.lapsed.index'))->assertOk()->assertDontSee('data-lapsed-winback', false);
    }
}
