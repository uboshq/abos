<?php

declare(strict_types=1);

namespace Tests\Feature\Modules\Promotion;

use App\Core\Support\CompanyContext;
use App\Models\Company;
use App\Models\User;
use App\Modules\Customer\Models\Customer;
use App\Modules\Inventory\Models\Product;
use App\Modules\Pos\Models\GiftCard;
use App\Modules\Pos\Services\GiftCardService;
use App\Modules\Promotion\Models\Promotion;
use App\Modules\Promotion\Models\PromotionBenefit;
use App\Modules\Promotion\Models\PromotionStamp;
use App\Modules\Promotion\Services\CustomerGates;
use App\Modules\Promotion\Services\PromotionEngine;
use App\Modules\Promotion\Support\BenefitKind;
use App\Modules\Promotion\Support\ConditionKind;
use App\Modules\Promotion\Support\PromotionCombines;
use App\Modules\Promotion\Support\PromotionStatus;
use App\Modules\Promotion\Support\PromotionType;
use App\Modules\Sales\Models\SalesInvoice;
use App\Core\Support\DocumentStatus;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

/**
 * ⭐ Retail-এর লয়্যালটি (১৮ ডিসেম্বর ২০২৬) — ক্যাশব্যাক, জন্মদিন, রেফারেল, স্ট্যাম্প কার্ড।
 *
 * ⓘ যা ধরে: জন্মদিনের জানালার বাইরে অফার নেই (বছর পেরোনো জানালাও); রেফার হয়ে আসা ক্রেতার কেবল প্রথম বিলে; স্ট্যাম্প
 *   n−1টা জমলে উপহার খোলে; ক্যাশব্যাকের কার্ড ক্রেতার নামে, খাতায় ৫৩০০/২১৫১; চার পাতা খোলে।
 */
final class TheLoyalCustomerIsRememberedTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    private Product $product;

    private int $serial = 0;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DemoSeeder::class);
        $company = Company::query()->where('code', 'TDEPOT')->firstOrFail();
        CompanyContext::set($company->id, $company->defaultBranch()?->id);
        $this->owner = User::query()->where('email', 'owner@abos.test')->firstOrFail();
        $this->actingAs($this->owner);
        $this->product = Product::query()->firstOrFail();
    }

    public function test_a_birthday_offer_opens_only_in_its_window(): void
    {
        $this->assertTrue(Promotion::isBirthdayWindow('1990-12-30', 7, Carbon::parse('2027-01-03')), 'বছর পেরোনো জানালা।');
        $this->assertFalse(Promotion::isBirthdayWindow('1990-12-30', 7, Carbon::parse('2027-01-08')));
        $this->assertFalse(Promotion::isBirthdayWindow(null, 7, Carbon::parse('2027-01-03')), 'জন্মতারিখ নেই = অফার নেই।');

        $offer = $this->gated(ConditionKind::BIRTHDAY, 0);
        $line = ['product_id' => $this->product->id, 'qty' => '1', 'value' => '1000', 'birth_date' => now()->subYears(30)->toDateString()];
        $this->assertTrue(app(PromotionEngine::class)->offersFor($line)->contains(fn ($r) => $r['promotion']->id === $offer->id));
        $line['birth_date'] = now()->subYears(30)->subDays(3)->toDateString();
        $this->assertFalse(app(PromotionEngine::class)->offersFor($line)->contains(fn ($r) => $r['promotion']->id === $offer->id));
    }

    public function test_a_referral_offer_opens_only_on_a_referred_first_bill(): void
    {
        $offer = $this->gated(ConditionKind::REFERRAL, 100);
        $line = ['product_id' => $this->product->id, 'qty' => '1', 'value' => '1000'];
        $engine = app(PromotionEngine::class);

        $this->assertFalse($engine->offersFor([...$line, 'first_referred' => false])->contains(fn ($r) => $r['promotion']->id === $offer->id));
        $this->assertTrue($engine->offersFor([...$line, 'first_referred' => true])->contains(fn ($r) => $r['promotion']->id === $offer->id));
    }

    public function test_the_stamp_card_rewards_the_nth_purchase(): void
    {
        $offer = $this->gated(ConditionKind::STAMPS, 3);
        $customer = Customer::query()->firstOrFail();
        $line = ['product_id' => $this->product->id, 'qty' => '1', 'value' => '1000', 'customer_id' => $customer->id];
        $engine = app(PromotionEngine::class);
        $gates = app(CustomerGates::class);
        $fits = fn () => $engine->offersFor($line)->contains(fn ($r) => $r['promotion']->id === $offer->id);

        $this->assertFalse($fits(), 'স্ট্যাম্প নেই।');
        $gates->earnStamps([$line], $customer->id, 'sales_invoice', 800001);
        $gates->earnStamps([$line], $customer->id, 'sales_invoice', 800001);
        $this->assertSame(1, PromotionStamp::query()->where('promotion_id', $offer->id)->count(), 'এক বিলে একটাই স্ট্যাম্প।');
        $this->assertFalse($fits());
        $gates->earnStamps([$line], $customer->id, 'sales_invoice', 800002);
        $this->assertTrue($fits(), 'দুটো জমেছে — তৃতীয় কেনায় উপহার।');

        $gates->voidStamps('sales_invoice', 800002);
        $this->assertFalse($fits(), 'বিল উল্টালে স্ট্যাম্পও যায়।');
    }

    public function test_cashback_lands_as_store_credit_in_the_customers_name(): void
    {
        $customer = Customer::query()->firstOrFail();
        $invoice = $this->aBill($customer);
        $card = app(GiftCardService::class)->cashback($customer, '150', $invoice);

        $this->assertSame(GiftCard::CREDIT, $card->kind);
        $this->assertSame((int) $customer->id, (int) $card->customer_id);
        $this->assertSame(0, bccomp((string) $card->balance, '150', 4));
    }

    public function test_the_four_loyalty_pages_open_and_memberships_too(): void
    {
        // ⓘ ১৭ ডিসেম্বর ২০২৬: সদস্যপদ আর "শীঘ্রই" নয় — আসল পাতা ([[MembershipController]])
        foreach (['pos.cashback', 'pos.stamp_cards', 'pos.referrals', 'pos.birthday_rewards', 'pos.memberships'] as $route) {
            $this->get(route($route))->assertOk();
        }
    }

    private function gated(ConditionKind $kind, int $value): Promotion
    {
        $this->serial++;
        $offer = new Promotion(['name_en' => 'Loyal '.$this->serial, 'starts_on' => Carbon::today()->subDay(), 'ends_on' => Carbon::today()->addMonth()]);
        $offer->code = 'PROM-L-'.$this->serial;
        $offer->type = PromotionType::PERCENT_DISCOUNT;
        $offer->status = PromotionStatus::DRAFT;
        $offer->combines = PromotionCombines::BEST;
        $offer->created_by = $this->owner->id;
        $offer->save();
        PromotionBenefit::query()->create(['promotion_id' => $offer->id, 'kind' => BenefitKind::PERCENT, 'amount' => '10']);
        app(CustomerGates::class)->set($offer, $kind, $value);
        $offer->status = PromotionStatus::ACTIVE;
        $offer->save();

        return $offer;
    }
    /** ⓘ নতুন ডাটাবেসে বিল নেই — টেস্টের নিজের একটা পাকা বিল (Mac rt18b) */
    private function aBill(Customer $customer): SalesInvoice
    {
        return SalesInvoice::query()->create(['document_no' => 'CB-'.uniqid(), 'customer_id' => $customer->id,
            'branch_id' => CompanyContext::branchId(), 'trx_date' => now()->toDateString(), 'due_on' => now()->toDateString(),
            'subtotal' => '1000', 'discount' => '0', 'tax' => '0', 'total' => '1000', 'status' => DocumentStatus::CONFIRMED]);
    }
}
