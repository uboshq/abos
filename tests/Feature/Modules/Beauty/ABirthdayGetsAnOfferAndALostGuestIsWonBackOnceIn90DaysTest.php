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
use App\Modules\Beauty\Retention\OfferCoupons;
use App\Modules\Inventory\Models\Product;
use App\Modules\Promotion\Models\Promotion;
use App\Modules\Promotion\Models\PromotionBenefit;
use App\Modules\Promotion\Models\PromotionCoupon;
use App\Modules\Promotion\Services\CouponDesk;
use App\Modules\Promotion\Support\BenefitKind;
use App\Modules\Promotion\Support\PromotionCombines;
use App\Modules\Promotion\Support\PromotionStatus;
use App\Modules\Promotion\Support\PromotionType;
use Illuminate\Support\Carbon;
use Illuminate\Validation\ValidationException;
use Carbon\CarbonImmutable;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Permission;
use Tests\TestCase;

/**
 * ⭐ অফার ([[\App\Modules\Beauty\Retention\BeautyOffers]], CO ১৯ ডিসেম্বর ২০২৬):
 * - ডিফল্ট বন্ধ — সেটিং ছাড়া, বা কুপন-অফার না বসালে, কিছু যায় না; ছাড় সবসময় গ্রাহকে বাঁধা এক-বারের কুপন (শতাংশ হলেও);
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

    /** কুপন-অফার (Promotion) — ছাড় সবসময় এর থেকে গ্রাহকের নিজের এক-বারের কুপন */
    private function couponOffer(string $code, BenefitKind $kind, string $amount, int $endsInDays = 30): Promotion
    {
        app(SettingsService::class)->set('promotion.enabled', true);
        $offer = new Promotion(['name_en' => 'Offer '.$code, 'starts_on' => Carbon::today()->subDay(), 'ends_on' => Carbon::today()->addDays($endsInDays)]);
        $offer->code = $code;
        $offer->type = PromotionType::COUPON;
        $offer->status = PromotionStatus::ACTIVE;
        $offer->combines = PromotionCombines::BEST;
        $offer->created_by = $this->owner->id;
        $offer->save();
        PromotionBenefit::query()->create(['promotion_id' => $offer->id, 'kind' => $kind, 'amount' => $amount]);

        return $offer;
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
        $this->assertSame([], $engine->run(RetentionEngine::OFFER, $noon), 'on, but no coupon offer set — still nothing');

        // ⓘ শতাংশের ছাড়ও কুপনে (Tab2-এর review ৭ক): অফারের সুবিধা ১০%
        $this->couponOffer('BDAY-PCT', BenefitKind::PERCENT, '10');
        app(SettingsService::class)->set('beauty.offer.greet.coupon', 'BDAY-PCT');
        app(SettingsService::class)->set('beauty.offer.greet.days_before', 3);
        $this->assertSame([], $engine->run(RetentionEngine::OFFER, $noon->setTime(22, 0)), 'never at night');
        $this->assertSame(['sent' => 1, 'no_consent' => 1], $engine->run(RetentionEngine::OFFER, $noon));
        $this->assertSame(['already' => 2], $engine->run(RetentionEngine::OFFER, $noon->addHour()), 'once a year');

        $sms = (string) SmsOutbox::query()->where('source', 'ret.'.RetentionEngine::OFFER)->sole()->body;
        $offer = RetentionOffer::query()->sole();
        $this->assertNotNull($offer->coupon_id, 'a percentage offer is a coupon too');
        $this->assertStringContainsString('10%', $sms);
        $this->assertStringContainsString((string) PromotionCoupon::query()->findOrFail($offer->coupon_id)->code, $sms);
        $this->assertSame((int) $yes->id, (int) $offer->customer_id);
        $this->assertSame(RetentionOffer::BIRTHDAY, $offer->occasion);
        $this->assertSame(10, $offer->percent);
        $this->assertSame($birthday->addDays(14)->toDateString(), $offer->valid_to->toDateString(), 'runs 14 days past the birthday');
    }

    public function test_a_coupon_offer_gives_each_guest_a_personal_single_use_coupon_and_a_refused_coupon_tries_again_next_time(): void
    {
        $noon = CarbonImmutable::today()->setTime(12, 0);
        $birthday = $noon->startOfDay()->addDays(3);
        $rina = $this->guest('01719000581', 'Rina OFR', true);
        $rina->forceFill(['birth_date' => $birthday->subYears(30)->toDateString()])->save();
        $this->visit($rina, $noon->subDays(20));
        $offer = $this->couponOffer('BDAY-OFR', BenefitKind::AMOUNT, '100', 10);

        app(SettingsService::class)->set('beauty.offer.greet.on', true);
        app(SettingsService::class)->set('beauty.offer.greet.coupon', 'BDAY-OFR');
        $engine = app(RetentionEngine::class);
        $this->assertSame(['sent' => 1], $engine->run(RetentionEngine::OFFER, $noon));

        $sent = RetentionOffer::query()->sole();
        $this->assertNotNull($sent->coupon_id);
        $this->assertSame(0, $sent->percent, 'a money-off coupon has no percentage');
        $coupon = PromotionCoupon::query()->findOrFail($sent->coupon_id);
        $this->assertSame((int) $rina->id, (int) $coupon->customer_id, '⛔ the coupon is bound to the guest');
        $this->assertSame(1, (int) $coupon->max_uses);
        $this->assertSame((int) $offer->id, (int) $coupon->promotion_id);
        $this->assertLessThanOrEqual($offer->ends_on->toDateString(), $coupon->valid_to->toDateString(), 'never past the offer');
        $this->assertSame($coupon->valid_to->toDateString(), $sent->valid_to->toDateString(), 'the SMS says the coupon\'s own last day');
        $this->assertStringContainsString((string) $coupon->code, (string) SmsOutbox::query()->where('source', 'ret.'.RetentionEngine::OFFER)->sole()->body);

        $product = Product::query()->orderBy('id')->firstOrFail();
        $line = fn (int $customer): array => ['product_id' => $product->id, 'qty' => '1', 'value' => '1000', 'customer_id' => $customer];
        $other = $this->guest('01719000582', 'Other OFR', false);
        try {
            app(CouponDesk::class)->redeem((string) $coupon->code, $line((int) $other->id), 'sales_invoice', 99001);
            $this->fail('⛔ another guest used the personal coupon');
        } catch (ValidationException) {
        }
        app(CouponDesk::class)->redeem((string) $coupon->code, $line((int) $rina->id), 'sales_invoice', 99002);
        try {
            app(CouponDesk::class)->redeem((string) $coupon->code, $line((int) $rina->id), 'sales_invoice', 99003);
            $this->fail('⛔ the coupon worked twice');
        } catch (ValidationException) {
        }
        $this->assertSame(1, (int) $coupon->fresh()->used_count);
        $this->get(route('beauty.offer.index'))->assertOk()->assertSee(__('beauty::retention.offer.used'));

        // ⓘ কুপন দেওয়া গেল না (Promotion-এর "না") — শুধু-শতাংশের লেখা নয়, কিছুই যায় না ('skipped');
        //   আর 'skipped' বছরের চাবি খরচ করে না: পরের চালানোয় আবার চেষ্টা, কুপন মিললে যায় (Tab2-এর review ৭ক, ৭খ)
        $mina = $this->guest('01719000583', 'Mina OFR', true);
        $mina->forceFill(['birth_date' => $birthday->subYears(25)->toDateString()])->save();
        $this->visit($mina, $noon->subDays(20));
        $this->app->instance(OfferCoupons::class, new class extends OfferCoupons
        {
            public function issue(Promotion $offer, int $customerId, string $from, string $to): ?PromotionCoupon
            {
                throw ValidationException::withMessages(['coupon' => 'refused']);
            }
        });
        $this->assertSame(['already' => 1, 'skipped' => 1], $engine->run(RetentionEngine::OFFER, $noon->addHour()), 'Rina already had hers this year');
        $this->assertSame(0, RetentionOffer::query()->where('customer_id', $mina->id)->count());
        $this->assertSame(1, SmsOutbox::query()->where('source', 'ret.'.RetentionEngine::OFFER)->count(), 'no percentage-only SMS');
        $this->assertSame(['already' => 1, 'skipped' => 1], $engine->run(RetentionEngine::OFFER, $noon->addHours(2)), 'skipped is tried again, not "already"');

        $this->app->forgetInstance(OfferCoupons::class);
        $this->app->bind(OfferCoupons::class, OfferCoupons::class);
        $this->assertSame(['already' => 1, 'sent' => 1], $engine->run(RetentionEngine::OFFER, $noon->addDay()), 'a day later, still before the birthday, it goes');
        $this->assertNotNull(RetentionOffer::query()->where('customer_id', $mina->id)->sole()->coupon_id);

        // ⓘ Promotion বন্ধ — ছাড়ের অফার নেই, কিছুই যায় না
        app(SettingsService::class)->set('promotion.enabled', false);
        $this->assertSame([], $engine->run(RetentionEngine::OFFER, $noon->addDay()->addHour()));
    }

    public function test_a_lost_guest_picked_from_the_list_gets_one_offer_in_90_days_and_booking_counts_as_came_back(): void
    {
        $gone = $this->guest('01719000561', 'Gone OFR', true);
        $this->visit($gone, CarbonImmutable::today()->subDays(100)->setTime(11, 0));
        $stranger = $this->guest('01719000562', 'Fresh OFR', true);
        $this->visit($stranger, CarbonImmutable::today()->subDays(5)->setTime(11, 0));

        $this->post(route('beauty.offer.winback'), ['band' => 90, 'pick' => [$gone->public_id]])->assertSessionHasErrors('pick');
        $this->couponOffer('BACK-OFR', BenefitKind::PERCENT, '15', 120);
        app(SettingsService::class)->set('beauty.offer.winback.coupon', 'BACK-OFR');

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
        $this->couponOffer('AUTO-OFR', BenefitKind::PERCENT, '15', 120);
        app(SettingsService::class)->set('beauty.offer.winback.coupon', 'AUTO-OFR');
        $engine = app(RetentionEngine::class);

        $this->assertSame([], $engine->run(RetentionEngine::WINBACK, $noon), 'automatic win-back is off by default');
        app(SettingsService::class)->set('beauty.offer.winback.on', true);
        $this->assertSame(['sent' => 1], $engine->run(RetentionEngine::WINBACK, $noon));
        $this->assertSame([], $engine->run(RetentionEngine::WINBACK, $noon->addDays(2)), 'offered lately — not a candidate');
    }

    /** ⓘ "ফিরেছেন" বুকিংয়ের শাখার ক্যালেন্ডারে — মেয়াদের শেষ দিন রাত ১১:৩০-এ নিউ ইয়র্কে বুক করা ঢাকায় পরের দিন, তবু ফিরেছেন (Tab2-এর review ৭গ) */
    public function test_came_back_is_judged_on_the_booking_branchs_calendar(): void
    {
        \App\Modules\Beauty\Models\BranchProfile::query()->updateOrCreate(['branch_id' => $this->branch], ['timezone' => 'America/New_York']);
        $gone = $this->guest('01719000591', 'Zone OFR', true);
        $offer = RetentionOffer::query()->create(['kind' => RetentionEngine::WINBACK, 'occasion' => RetentionOffer::LAPSED, 'nudge_key' => 'winback:zone',
            'customer_id' => $gone->id, 'percent' => 0, 'valid_from' => CarbonImmutable::today()->toDateString(),
            'valid_to' => CarbonImmutable::today()->addDays(5)->toDateString()]);
        $booking = $this->visit($gone, CarbonImmutable::today()->addDays(8)->setTime(11, 0), BookingFlow::CONFIRMED);
        $late = CarbonImmutable::parse(CarbonImmutable::today()->addDays(5)->toDateString().' 23:30', 'America/New_York')->setTimezone(config('app.timezone'));
        Appointment::query()->whereKey($booking->id)->update(['created_at' => $late]);

        $result = app(\App\Modules\Beauty\Retention\BeautyOffers::class)->results(CarbonImmutable::today()->subDay(), CarbonImmutable::today()->addDay());
        $this->assertNotNull($result['rows'][0]['returned_at'], 'booked on the last day of the offer in the branch\'s own day');

        Appointment::query()->whereKey($booking->id)->update(['created_at' => $late->addDay()]);
        $result = app(\App\Modules\Beauty\Retention\BeautyOffers::class)->results(CarbonImmutable::today()->subDay(), CarbonImmutable::today()->addDay());
        $this->assertNull($result['rows'][0]['returned_at'], 'a day after the offer ended does not count');
        $this->assertSame((int) $offer->id, (int) RetentionOffer::query()->sole()->id);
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
