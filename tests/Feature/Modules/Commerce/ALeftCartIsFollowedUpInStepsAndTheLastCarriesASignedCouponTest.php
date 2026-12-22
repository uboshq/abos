<?php

declare(strict_types=1);

namespace Tests\Feature\Modules\Commerce;

use App\Core\Contracts\SalesOffers;
use App\Core\Services\SettingsService;
use App\Core\Support\CompanyContext;
use App\Models\Branch;
use App\Models\Company;
use App\Models\SmsOutbox;
use App\Models\User;
use App\Modules\Commerce\Models\Cart;
use App\Modules\Commerce\Models\OnlineOrder;
use App\Modules\Commerce\Models\Storefront;
use App\Modules\Commerce\Models\StorefrontProduct;
use App\Modules\Commerce\Services\CartReminders;
use App\Modules\Commerce\Support\StorefrontStatus;
use App\Modules\Customer\Models\Customer;
use App\Modules\Inventory\Models\Product;
use App\Modules\Inventory\Models\Warehouse;
use App\Modules\MasterData\Models\PriceList;
use App\Modules\Promotion\Models\Promotion;
use App\Modules\Promotion\Models\PromotionBenefit;
use App\Modules\Promotion\Services\CouponDesk;
use App\Modules\Promotion\Support\BenefitKind;
use App\Modules\Promotion\Support\PromotionCombines;
use App\Modules\Promotion\Support\PromotionStatus;
use App\Modules\Promotion\Support\PromotionType;
use App\Modules\Sales\Models\PriceListItem;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

/**
 * ⭐ E6 (5 Jan 2028) — ফেলে যাওয়া কার্ট দোকানের নিজের ধাপে:
 *    প্রতিটা ধাপ আগেরটার এত ঘণ্টা পরে, ধাপের সংখ্যাই সীমা; শেষ ধাপে কুপন কেবল Promotion-এর সই হয়ে চালু অফারের, সবার জন্য খোলা কুপন —
 *    পাঠানোর ঠিক আগে আবার দেখা; অর্ডারে কোডটা লেখা থাকে, ছাড় কমার্স বসায় না। ফাঁকা ধাপ = আগের নিয়ম; কুপন ডিফল্ট বন্ধ।
 */
final class ALeftCartIsFollowedUpInStepsAndTheLastCarriesASignedCouponTest extends TestCase
{
    use RefreshDatabase;

    private Storefront $shop;

    private Product $tea;

    private User $owner;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DemoSeeder::class);
        Queue::fake();

        $company = Company::query()->where('code', 'TDEPOT')->firstOrFail();
        $branch = Branch::query()->where('company_id', $company->id)->where('code', 'MMS')->firstOrFail();
        CompanyContext::set($company->id, $branch->id);
        app(SettingsService::class)->set('commerce.enabled', true);
        app(SettingsService::class)->set('sales.reserve_on_order', false);
        app(SettingsService::class)->set('commerce.online_credit_rule', 'never');
        $this->owner = User::query()->where('email', 'owner@abos.test')->firstOrFail();

        $warehouse = Warehouse::query()->where('code', 'WH-MMS')->firstOrFail();
        $this->tea = Product::query()->where('name_en', 'Premium Tea 250gm')->firstOrFail();
        // ⓘ web-only lists — the shop form refuses a general list, which would reprice the counter ([[ShopPriceLists]], CO 22 Dec 2026)
        $list = \App\Modules\Commerce\Support\ShopPriceLists::webOnly(PriceList::query()->create(['code' => 'TWEB6', 'name_en' => 'Web', 'is_active' => true]));
        PriceListItem::query()->create(['price_list_id' => $list->id, 'product_id' => $this->tea->id, 'price' => '170', 'valid_from' => now()->subDay()->toDateString()]);
        $this->shop = Storefront::query()->create(['code' => 'WEB6', 'name_en' => 'Web Steps', 'branch_id' => $branch->id, 'price_list_id' => $list->id,
            'status' => StorefrontStatus::LIVE, 'default_locale' => 'en', 'currency' => 'BDT']);
        $this->shop->forceFill(['cart_reminders' => true])->save();
        $this->shop->warehouses()->create(['company_id' => $company->id, 'warehouse_id' => $warehouse->id]);
        StorefrontProduct::query()->create(['storefront_id' => $this->shop->id, 'product_id' => $this->tea->id, 'published' => true]);
    }

    public function test_the_steps_follow_the_shop_and_only_the_last_carries_the_coupon_which_lands_on_the_order(): void
    {
        $this->coupon('CART-BACK-10', PromotionStatus::ACTIVE);
        $this->shop->forceFill(['cart_steps' => [1, 24, 48], 'cart_coupon' => 'CART-BACK-10'])->save();
        $this->assertNull(Storefront::query()->create(['code' => 'WEB6B', 'name_en' => 'Fresh', 'branch_id' => $this->shop->branch_id,
            'default_locale' => 'en', 'currency' => 'BDT'])->fresh()->cart_coupon, '⛔ কুপন ডিফল্ট বন্ধ');

        $cart = app(CartReminders::class)->capture($this->shop, '01719600001', 'Steps', [['product_id' => $this->tea->id, 'qty' => '2']], true, null);

        $this->travel(2)->hours();
        $this->artisan('commerce:cart-reminders')->assertSuccessful();
        $this->assertSame(1, $this->sent(), 'প্রথম ধাপ — ১ ঘণ্টা পরে');
        $this->assertStringNotContainsString('CART-BACK-10', $this->lastBody(), 'প্রথম ধাপে কুপন নয়');

        $this->travel(12)->hours();
        $this->artisan('commerce:cart-reminders')->assertSuccessful();
        $this->assertSame(1, $this->sent(), 'দ্বিতীয় ধাপ আগেরটার ২৪ ঘণ্টা পরে — ১২ ঘণ্টায় নয়');

        $this->travel(13)->hours();
        $this->artisan('commerce:cart-reminders')->assertSuccessful();
        $this->assertSame(2, $this->sent(), 'দ্বিতীয় ধাপ — একই দিনে দুবারের বাঁধন নেই, ধাপই নিয়ম');
        $this->assertStringNotContainsString('CART-BACK-10', $this->lastBody());

        $this->travel(49)->hours();
        $this->artisan('commerce:cart-reminders')->assertSuccessful();
        $this->assertSame(3, $this->sent(), 'শেষ ধাপ');
        $this->assertStringContainsString('CART-BACK-10', $this->lastBody(), '⭐ শেষ ধাপে সই-করা কুপন');
        $this->assertSame('CART-BACK-10', $cart->fresh()->coupon_code);

        $this->travel(3)->days();
        $this->artisan('commerce:cart-reminders')->assertSuccessful();
        $this->assertSame(3, $this->sent(), 'ধাপের সংখ্যাই সীমা');

        // ⓘ লিংক ধরে অর্ডার — কোডটা অর্ডারে, ছাড় বসায় বিল (কমার্স দাম কমায় না)
        $this->post(route('commerce.storefront.checkout', $this->shop->public_id), [
            'name' => 'Steps', 'phone' => '01719600001', 'fulfilment' => 'pickup', 'qty' => [$this->tea->id => 1],
        ])->assertSessionHasNoErrors();
        $order = OnlineOrder::query()->latest('id')->firstOrFail();
        $this->assertSame('CART-BACK-10', $order->coupon_code);
        $this->assertSame(0, bccomp('170', (string) $order->salesOrder?->total, 2), '⛔ কমার্স নিজে কোনো ছাড় বসায় না');
        $this->assertSame(Cart::CONVERTED, $cart->fresh()->status);
    }

    public function test_a_paused_offer_or_a_personal_or_draft_coupon_is_never_sent(): void
    {
        $offer = $this->coupon('CART-PAUSE', PromotionStatus::ACTIVE);
        $this->coupon('CART-DRAFT', PromotionStatus::DRAFT);
        $this->coupon('CART-ONE', PromotionStatus::ACTIVE, ['customer_id' => Customer::query()->orderBy('id')->value('id')]);

        $codes = array_column(app(SalesOffers::class)->shareableCoupons(), 'code');
        $this->assertContains('CART-PAUSE', $codes);
        $this->assertNotContains('CART-DRAFT', $codes, '⛔ সই হয়নি এমন অফারের কুপন নয়');
        $this->assertNotContains('CART-ONE', $codes, '⛔ এক গ্রাহকের কুপন সবাইকে নয়');

        $this->shop->forceFill(['cart_steps' => [1], 'cart_coupon' => 'CART-PAUSE'])->save();
        $cart = app(CartReminders::class)->capture($this->shop, '01719600002', 'Paused', [['product_id' => $this->tea->id, 'qty' => '1']], true, null);

        // ⓘ দোকানে বাছার পরে অফার থামানো — পাঠানোর আগে ধরা পড়ে, কুপন ছাড়াই যায়
        $offer->forceFill(['status' => PromotionStatus::PAUSED])->save();
        $this->travel(2)->hours();
        $this->artisan('commerce:cart-reminders')->assertSuccessful();
        $this->assertSame(1, $this->sent());
        $this->assertStringNotContainsString('CART-PAUSE', $this->lastBody());
        $this->assertNull($cart->fresh()->coupon_code);
    }

    public function test_the_shop_form_takes_only_a_signed_coupon_and_only_with_steps(): void
    {
        $this->coupon('CART-OK', PromotionStatus::ACTIVE);
        $this->coupon('CART-NO', PromotionStatus::DRAFT);
        $this->actingAs($this->owner);
        $base = ['code' => 'WEB6', 'name_en' => 'Web Steps', 'default_locale' => 'en', 'currency' => 'BDT'];

        $this->put(route('commerce.shop.update', $this->shop), $base + ['cart_coupon' => 'CART-OK'])->assertSessionHasErrors('cart_coupon');
        $this->put(route('commerce.shop.update', $this->shop), $base + ['cart_steps' => '1, 24', 'cart_coupon' => 'CART-NO'])->assertSessionHasErrors('cart_coupon');
        $this->put(route('commerce.shop.update', $this->shop), $base + ['cart_steps' => '100, 100'])->assertSessionHasErrors('cart_steps');
        $this->put(route('commerce.shop.update', $this->shop), $base + ['cart_steps' => '1, 2, 3, 4, 5, 6'])->assertSessionHasErrors('cart_steps');
        $this->put(route('commerce.shop.update', $this->shop), $base + ['cart_steps' => '0, 24'])->assertSessionHasErrors('cart_steps');

        $this->put(route('commerce.shop.update', $this->shop), $base + ['cart_steps' => '1, 24, 72', 'cart_coupon' => 'cart-ok'])->assertSessionHasNoErrors();
        $this->shop->refresh();
        $this->assertSame([1, 24, 72], $this->shop->cartSteps());
        $this->assertSame('CART-OK', $this->shop->cart_coupon);

        $this->get(route('commerce.shop.edit', $this->shop))->assertOk()->assertSee('CART-OK')->assertDontSee('CART-NO');
    }

    private function sent(): int
    {
        return SmsOutbox::query()->where('source', 'commerce_cart')->count();
    }

    private function lastBody(): string
    {
        return (string) SmsOutbox::query()->where('source', 'commerce_cart')->latest('id')->value('body');
    }

    /** @param  array<string, mixed>  $terms */
    private function coupon(string $code, PromotionStatus $status, array $terms = []): Promotion
    {
        $offer = new Promotion(['name_en' => 'Offer '.$code, 'starts_on' => Carbon::today()->subDay(), 'ends_on' => Carbon::today()->addMonth()]);
        $offer->code = $code;
        $offer->type = PromotionType::COUPON;
        $offer->status = $status;
        $offer->combines = PromotionCombines::BEST;
        $offer->created_by = $this->owner->id;
        $offer->save();
        PromotionBenefit::query()->create(['promotion_id' => $offer->id, 'kind' => BenefitKind::AMOUNT, 'amount' => '10']);
        app(CouponDesk::class)->issue($offer, 1, $code, ['max_uses' => 5] + $terms);

        return $offer;
    }
}
