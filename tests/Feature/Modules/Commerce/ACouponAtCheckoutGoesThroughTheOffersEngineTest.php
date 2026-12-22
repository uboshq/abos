<?php

declare(strict_types=1);

namespace Tests\Feature\Modules\Commerce;

use App\Core\Services\SettingsService;
use App\Core\Support\CompanyContext;
use App\Models\Branch;
use App\Models\Company;
use App\Models\User;
use App\Modules\Commerce\Models\DeliveryZone;
use App\Modules\Commerce\Models\OnlineOrder;
use App\Modules\Commerce\Models\Storefront;
use App\Modules\Commerce\Models\StorefrontProduct;
use App\Modules\Commerce\Services\OnlinePayments;
use App\Modules\Commerce\Support\StorefrontStatus;
use App\Modules\Inventory\Models\Product;
use App\Modules\Inventory\Models\Warehouse;
use App\Modules\MasterData\Models\PriceList;
use App\Modules\Promotion\Models\Promotion;
use App\Modules\Promotion\Models\PromotionBenefit;
use App\Modules\Promotion\Models\PromotionCoupon;
use App\Modules\Promotion\Models\PromotionCouponRedemption;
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
 * ⭐ গ্যাপ ৭০ — চেকআউটে কুপন, অফারের ইঞ্জিনে: খাটলে অর্ডারে ছাড় লেখা আর ক্রেতার পাওনা কমে; ক্রেতা-প্রতি একবার হলে একই ফোনে দ্বিতীয়বার ফেরে;
 *    অচেনা কোড ফেরে; প্রচার বন্ধ হলে ফেরে — প্রতিবার অর্ডারই বসে না (fail-closed), কুপন চুপচাপ বাদ নয়।
 */
final class ACouponAtCheckoutGoesThroughTheOffersEngineTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_coupon_takes_money_off_once_per_buyer_and_fails_closed(): void
    {
        $this->seed(DemoSeeder::class);
        Queue::fake();
        $company = Company::query()->where('code', 'TDEPOT')->firstOrFail();
        $branch = Branch::query()->where('company_id', $company->id)->where('code', 'MMS')->firstOrFail();
        CompanyContext::set($company->id, $branch->id);
        app(SettingsService::class)->set('commerce.enabled', true);
        // ⓘ নতুন ক্রেতার শুরুর বাকি-সীমা — ক্যাশ অন ডেলিভারি সীমায় মাপা হয় (নিয়ম ক, মালিক ১৭ ডিসেম্বর ২০২৬), শূন্য মানে শূন্য (১ অক্টোবর),
        //    নতুন ক্রেতা সীমা পান কেবল দোকানের সেটিং থেকে (CO, ২০ ডিসেম্বর; ডিফল্ট ০) — এই পরীক্ষা সীমা নিয়ে নয়, তাই যথেষ্ট সীমা
        app(SettingsService::class)->set('commerce.new_buyer_credit_limit', '100000');
        app(SettingsService::class)->set('sales.reserve_on_order', false);
        $owner = User::query()->where('email', 'owner@abos.test')->firstOrFail();

        $tea = Product::query()->where('name_en', 'Premium Tea 250gm')->firstOrFail();
        $list = PriceList::query()->create(['code' => 'TWEBCP', 'name_en' => 'Web', 'is_active' => true]);
        PriceListItem::query()->create(['price_list_id' => $list->id, 'product_id' => $tea->id, 'price' => '170', 'valid_from' => now()->subDay()->toDateString()]);
        $shop = Storefront::query()->create(['code' => 'WEBCP', 'name_en' => 'Web Coupon', 'branch_id' => $branch->id, 'price_list_id' => $list->id,
            'status' => StorefrontStatus::LIVE, 'default_locale' => 'en', 'currency' => 'BDT']);
        $shop->warehouses()->create(['company_id' => $company->id, 'warehouse_id' => Warehouse::query()->where('code', 'WH-MMS')->value('id')]);
        StorefrontProduct::query()->create(['storefront_id' => $shop->id, 'product_id' => $tea->id, 'published' => true]);
        DeliveryZone::query()->create(['name' => 'Mymensingh city', 'areas' => 'Mymensingh', 'charge' => '60', 'days' => 2, 'is_active' => true]);

        $offer = new Promotion(['name_en' => 'Web coupon', 'starts_on' => Carbon::today()->subDay(), 'ends_on' => Carbon::today()->addWeek()]);
        $offer->code = 'PROM-WEB-70';
        $offer->type = PromotionType::COUPON;
        $offer->status = PromotionStatus::ACTIVE;
        $offer->combines = PromotionCombines::BEST;
        $offer->created_by = $owner->id;
        $offer->save();
        PromotionBenefit::query()->create(['promotion_id' => $offer->id, 'kind' => BenefitKind::AMOUNT, 'amount' => '25']);
        (new PromotionCoupon)->forceFill(['promotion_id' => $offer->id, 'code' => 'WEB-25', 'max_uses' => 10, 'max_uses_per_customer' => 1, 'used_count' => 0,
            'is_active' => true, 'issued_by' => $owner->id])->save();

        $send = fn (string $phone, ?string $coupon) => $this->post(route('commerce.storefront.checkout', $shop->public_id), array_filter(['name' => 'Coupon Buyer', 'phone' => $phone,
            'fulfilment' => 'delivery', 'ship_address' => 'House 1', 'ship_area' => 'Mymensingh', 'pay_mode' => 'cod', 'qty' => [$tea->id => '2'], 'coupon' => $coupon]));

        $this->get(route('commerce.storefront.show', $shop->public_id))->assertOk()->assertSee('data-coupon-field', false);

        // ⓘ খাটল — ছাড় অর্ডারে, পাওনা কম
        $send('01719700001', 'web-25')->assertSessionHasNoErrors();
        $order = OnlineOrder::query()->sole();
        $this->assertSame('WEB-25', $order->coupon_code);
        $this->assertSame(0, bccomp('25', (string) $order->coupon_discount, 4));
        $this->assertSame(0, bccomp(bcsub(bcadd((string) $order->salesOrder->total, '60', 4), '25', 4), app(OnlinePayments::class)->due($order), 4));
        $this->assertSame(1, PromotionCouponRedemption::query()->where('source_type', 'sales_order')->where('source_id', $order->sales_order_id)->count());
        $this->get(route('commerce.pay.show', $order->pay_token))->assertOk()->assertSee('data-coupon-line', false);

        // ⛔ একই ফোন (একই গ্রাহক) দ্বিতীয়বার — ফেরে, অর্ডার বসে না
        $send('01719700001', 'WEB-25')->assertSessionHasErrors('coupon');
        $this->assertSame(1, OnlineOrder::query()->count());

        // ⛔ অচেনা কোড
        $send('01719700002', 'NOPE-1')->assertSessionHasErrors('coupon');
        $this->assertSame(1, OnlineOrder::query()->count());

        // ⛔ প্রচার বন্ধ — কুপন খাটে না, অর্ডারও বসে না
        app(SettingsService::class)->set('promotion.enabled', false);
        $send('01719700003', 'WEB-25')->assertSessionHasErrors('coupon');
        $this->assertSame(1, OnlineOrder::query()->count());

        // ⓘ কুপন ছাড়া অর্ডার চলে — ছাড় শূন্য
        $send('01719700003', null)->assertSessionHasNoErrors();
        $this->assertSame(0, bccomp('0', (string) OnlineOrder::query()->latest('id')->first()->coupon_discount, 4));
        $this->assertSame(1, PromotionCouponRedemption::query()->count());
    }
}
