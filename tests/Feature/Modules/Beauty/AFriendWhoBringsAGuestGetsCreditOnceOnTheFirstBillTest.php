<?php

declare(strict_types=1);

namespace Tests\Feature\Modules\Beauty;

use App\Core\Contracts\CustomerByPhone;
use App\Core\Engines\Booking\BookingFlow;
use App\Core\Services\SettingsService;
use App\Core\Support\CompanyContext;
use App\Core\Support\DocumentStatus;
use App\Models\Company;
use App\Models\User;
use App\Modules\Beauty\Customers\GuestReferrals;
use App\Modules\Beauty\Models\Appointment;
use App\Modules\Beauty\Models\AppointmentLine;
use App\Modules\Beauty\Models\ReferralReward;
use App\Modules\Beauty\Models\Service;
use App\Modules\Beauty\Services\BeautyCheckout;
use App\Modules\Customer\Models\Customer;
use App\Modules\Inventory\Models\Product;
use App\Modules\Inventory\Models\Warehouse;
use App\Modules\Pos\Models\GiftCard;
use App\Modules\Promotion\Models\Promotion;
use App\Modules\Promotion\Models\PromotionBenefit;
use App\Modules\Promotion\Services\CustomerGates;
use App\Modules\Promotion\Support\BenefitKind;
use App\Modules\Promotion\Support\ConditionKind;
use App\Modules\Promotion\Support\PromotionCombines;
use App\Modules\Promotion\Support\PromotionStatus;
use App\Modules\Promotion\Support\PromotionType;
use App\Modules\Sales\Events\InvoiceConfirmed;
use App\Modules\Sales\Models\SalesInvoice;
use Carbon\CarbonImmutable;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

/**
 * ⭐ পরিকল্পনার সারি ৪৫ — রেফারেল ([[GuestReferrals]]):
 * - "কে নিয়ে এলেন" ফোন দিয়ে — অতিথির পাতায় বা নতুন বুকিংয়ে — প্রথম পাকা বিলের আগে, একবারই; নিজেকে বা যাঁকে নিজে এনেছেন তাঁকে নয়;
 * - প্রচারে চালু রেফারেল-অফার না থাকলে কিছু নয়; থাকলে নতুন অতিথির প্রথম পাকা বিলে বন্ধুর নামে অফারের অঙ্কে স্টোর-ক্রেডিট কার্ড, একবারই —
 *   বিল দুবার নিশ্চিত হলে বা দ্বিতীয় বিলে আর নয়;
 * - নতুন অতিথির নিজের ছাড়: প্রচারের রেফারেল-কুপন থেকে তাঁর নামে একবারের কুপন, প্রথম বিলে নিজে বসে; প্রচার বন্ধ হলে কিছুই নয়;
 * - অতিথির পাতায় কে আনলেন, কতজনকে এনেছেন, কত পেলেন।
 */
final class AFriendWhoBringsAGuestGetsCreditOnceOnTheFirstBillTest extends TestCase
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

        $product = Product::query()->create(['code' => 'BW-CUT-REF', 'name_en' => 'Haircut REF', 'is_service' => true, 'sale_price' => '800',
            'status' => DocumentStatus::CONFIRMED, 'is_active' => true]);
        $this->service = Service::query()->forceCreate(['company_id' => $company->id, 'code' => 'CUT-REF', 'name_en' => 'Haircut REF',
            'duration_min' => 60, 'price' => '800', 'product_id' => $product->id]);
    }

    private function guest(string $phone, string $name): Customer
    {
        return Customer::query()->findOrFail(app(CustomerByPhone::class)->forPhone(CompanyContext::id(), $phone, $name, $this->branch));
    }

    /** ⓘ বুকিং, বিল, ক্যাশিয়ারের নেওয়া আর "নিশ্চিত" ঘটনা — যেমন কাউন্টারে */
    private function paidBill(Customer $guest, int $hour): SalesInvoice
    {
        $at = CarbonImmutable::today()->setTime($hour, 0)->utc();
        $booking = Appointment::query()->forceCreate(['company_id' => CompanyContext::id(), 'branch_id' => $this->branch, 'channel' => 'desk',
            'state' => BookingFlow::IN_SERVICE, 'customer_id' => $guest->id, 'starts_at' => $at, 'ends_at' => $at->addMinutes(60)]);
        AppointmentLine::query()->forceCreate(['company_id' => CompanyContext::id(), 'appointment_id' => $booking->id, 'service_id' => $this->service->id,
            'starts_at' => $at, 'ends_at' => $at->addMinutes(60), 'price' => '800']);
        $bill = app(BeautyCheckout::class)->billBooking((int) $booking->id, (int) Warehouse::query()->where('is_default', true)->value('id'), []);
        $invoice = SalesInvoice::query()->findOrFail((int) $bill['invoice']->id);
        DB::table('sal_invoices')->where('id', $invoice->id)->update(['status' => DocumentStatus::CONFIRMED, 'parked_at' => null]);
        $invoice->refresh();
        event(InvoiceConfirmed::from($invoice));

        return $invoice;
    }

    /** ⓘ প্রচারের রেফারেল-অফার, চালু — যিনি নিয়ে এলেন তিনি `$reward` টাকা পান (Promotion-এর নিজের টেস্টের একই পথ); কুপন-ধরন হলে নতুন অতিথি ১০% */
    private function referralOffer(int $reward, PromotionType $type = PromotionType::PERCENT_DISCOUNT): Promotion
    {
        $offer = new Promotion(['name_en' => 'Bring a friend', 'starts_on' => CarbonImmutable::today()->subDay(), 'ends_on' => CarbonImmutable::today()->addMonth()]);
        $offer->code = 'PROM-REF-BW-'.$type->value;
        $offer->type = $type;
        $offer->status = PromotionStatus::DRAFT;
        $offer->combines = PromotionCombines::BEST;
        $offer->created_by = $this->owner->id;
        $offer->save();
        PromotionBenefit::query()->create(['promotion_id' => $offer->id, 'kind' => BenefitKind::PERCENT, 'amount' => '10']);
        app(CustomerGates::class)->set($offer, ConditionKind::REFERRAL, $reward);
        $offer->status = PromotionStatus::ACTIVE;
        $offer->save();

        return $offer;
    }

    private function refused(callable $fn, string $why): void
    {
        try {
            $fn();
            $this->fail('expected a refusal: '.$why);
        } catch (ValidationException $e) {
            $this->assertSame(__('beauty::guest.referral.'.$why), $e->errors()['referrer_phone'][0] ?? null);
        }
    }

    public function test_who_brought_a_guest_is_written_once_before_the_first_bill(): void
    {
        $rima = $this->guest('01719000661', 'Rima REF');
        $lina = $this->guest('01719000662', 'Lina REF');
        $old = $this->guest('01719000663', 'Old REF');
        $referrals = app(GuestReferrals::class);

        $this->refused(fn () => $referrals->setReferrer($lina, '01719000669'), 'not_found');
        $this->refused(fn () => $referrals->setReferrer($lina, '+8801719000662'), 'self');

        $this->assertSame($rima->id, $referrals->setReferrer($lina, '+880 1719-000661')->id, 'the phone is matched in any of its spellings');
        $this->assertSame($rima->id, (int) $lina->fresh()->referred_by_id);

        $this->refused(fn () => $referrals->setReferrer($lina->fresh(), '01719000663'), 'locked');
        $this->refused(fn () => $referrals->setReferrer($rima->fresh(), '01719000662'), 'loop');

        $this->paidBill($old, 10);
        $this->refused(fn () => $referrals->setReferrer($old->fresh(), '01719000661'), 'too_late');

        // ⓘ পাতা থেকে — ফর্ম, তারপর রাখা নাম
        $tania = $this->guest('01719000664', 'Tania REF');
        $this->get(route('beauty.customer.show', $tania->public_id))->assertOk()->assertSee('data-guest-referrer-form', false);
        $this->post(route('beauty.customer.referrer', $tania->public_id), ['referrer_phone' => '01719000661'])->assertSessionHasNoErrors();
        $this->assertSame($rima->id, (int) $tania->fresh()->referred_by_id);
        $this->get(route('beauty.customer.show', $tania->public_id))->assertOk()->assertSee('Rima REF')->assertDontSee('data-guest-referrer-form', false);
        $this->get(route('beauty.customer.show', $rima->public_id))->assertOk()->assertSee('data-guest-brought', false);

        // ⓘ নতুন বুকিংয়ে — নতুন অতিথি, বন্ধুর ফোনসহ; ভুল ফোন বুকিংয়ের আগেই থামে (চেয়ার খালি কিনা এখানে দেখা নয়)
        $this->post(route('beauty.booking.store'), ['service_id' => $this->service->id, 'starts_at' => CarbonImmutable::now()->addDay()->setTime(12, 0)->toDateTimeString(),
            'phone' => '01719000665', 'name' => 'Nila REF', 'referrer_phone' => '01719000669', 'form_key' => 'ref-1'])->assertSessionHasErrors('referrer_phone');
        $this->post(route('beauty.booking.store'), ['service_id' => $this->service->id, 'starts_at' => CarbonImmutable::now()->addDay()->setTime(12, 0)->toDateTimeString(),
            'phone' => '01719000665', 'name' => 'Nila REF', 'referrer_phone' => '01719000661', 'form_key' => 'ref-2'])->assertSessionDoesntHaveErrors('referrer_phone');
        $nila = \App\Modules\Beauty\Imports\ImportCells::customerByPhone('01719000665');
        $this->assertSame($rima->id, (int) $nila->referred_by_id);
    }

    public function test_the_friend_gets_the_promotions_credit_once_on_the_first_bill_and_nothing_without_a_live_offer(): void
    {
        $rima = $this->guest('01719000671', 'Rima REF2');
        $lina = $this->guest('01719000672', 'Lina REF2');
        $tania = $this->guest('01719000673', 'Tania REF2');
        $referrals = app(GuestReferrals::class);
        $referrals->setReferrer($lina, '01719000671');
        $referrals->setReferrer($tania, '01719000671');
        $cards = fn (): int => GiftCard::query()->where('customer_id', $rima->id)->where('kind', GiftCard::CREDIT)->count();

        // ⓘ চালু রেফারেল-অফার নেই — Tania-র প্রথম বিলে কিছু নয়
        $this->paidBill($tania, 10);
        $this->assertSame(0, ReferralReward::query()->count());
        $this->assertSame(0, $cards());

        // ⓘ প্রচারে "বন্ধু আনুন" চালু — Lina-র প্রথম বিলে ৩০০
        $this->referralOffer(300);
        $first = $this->paidBill($lina, 11);
        $reward = ReferralReward::query()->sole();
        $this->assertSame($lina->id, (int) $reward->referred_customer_id);
        $this->assertSame($rima->id, (int) $reward->referrer_customer_id);
        $this->assertSame('300.0000', (string) $reward->amount);
        $this->assertSame(1, $cards());
        $this->assertSame('300.0000', (string) GiftCard::query()->where('customer_id', $rima->id)->value('balance'));

        // ⓘ একই বিল আবার নিশ্চিত — আর নয়; Lina-র দ্বিতীয় বিল — আর নয়; Tania-র দ্বিতীয় বিল (প্রথমটা বন্ধের সময়ে) — আর নয়
        $this->assertNull($referrals->reward((int) $first->id));
        $this->paidBill($lina, 13);
        $this->paidBill($tania, 14);
        $this->assertSame(1, ReferralReward::query()->count());
        $this->assertSame(1, $cards());

        $this->assertSame(['brought' => 2, 'earned' => '300.0000'], array_intersect_key($referrals->forGuest($rima->fresh()), ['brought' => 0, 'earned' => 0]));
    }

    public function test_the_new_guest_gets_a_one_time_coupon_from_the_promotion_that_goes_on_the_first_bill_by_itself(): void
    {
        $rima = $this->guest('01719000681', 'Rima REF3');
        $lina = $this->guest('01719000682', 'Lina REF3');
        $tania = $this->guest('01719000683', 'Tania REF3');
        $referrals = app(GuestReferrals::class);
        $this->referralOffer(0, PromotionType::COUPON);

        $referrals->setReferrer($lina, '01719000681');
        $welcome = \App\Modules\Beauty\Models\ReferralWelcome::query()->where('customer_id', $lina->id)->sole();
        $coupon = \App\Modules\Promotion\Models\PromotionCoupon::query()->where('code', $welcome->code)->sole();
        $this->assertSame($lina->id, (int) $coupon->customer_id, 'the coupon is in the new guest\'s name');
        $this->assertSame(1, (int) $coupon->max_uses);
        $this->get(route('beauty.customer.show', $lina->public_id))->assertOk()->assertSee($welcome->code);

        // ⓘ প্রথম বিল — সেবার লাইনে ৮০০-র ১০% = ৮০ কম, কুপন একবার খরচ
        $first = $this->paidBill($lina, 11);
        $this->assertSame('720.0000', bcadd((string) $first->lines()->orderBy('id')->value('rate'), '0', 4));
        $this->assertSame((int) $first->id, (int) $welcome->fresh()->sales_invoice_id);
        $this->assertSame(1, (int) $coupon->fresh()->used_count);

        // ⓘ দ্বিতীয় বিল — আর নয়
        $second = $this->paidBill($lina, 14);
        $this->assertSame('800.0000', bcadd((string) $second->lines()->orderBy('id')->value('rate'), '0', 4));
        $this->get(route('beauty.customer.show', $lina->public_id))->assertOk()->assertDontSee('data-guest-welcome', false);

        // ⓘ প্রচার বন্ধ — কুপন নেই
        app(SettingsService::class)->set('promotion.enabled', false);
        $referrals->setReferrer($tania, '01719000681');
        $this->assertSame(0, \App\Modules\Beauty\Models\ReferralWelcome::query()->where('customer_id', $tania->id)->count());
        $this->assertSame('800.0000', bcadd((string) $this->paidBill($tania, 16)->lines()->orderBy('id')->value('rate'), '0', 4));
    }
}
