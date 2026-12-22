<?php

declare(strict_types=1);

namespace Tests\Feature\Modules\Commerce;

use App\Core\Services\SettingsService;
use App\Core\Support\CompanyContext;
use App\Models\Branch;
use App\Models\Company;
use App\Models\SmsOutbox;
use App\Modules\Commerce\Models\DeliveryZone;
use App\Modules\Commerce\Models\OnlineOrder;
use App\Modules\Commerce\Models\Storefront;
use App\Modules\Commerce\Models\StorefrontProduct;
use App\Modules\Commerce\Services\OnlineOrders;
use App\Modules\Commerce\Support\StorefrontStatus;
use App\Modules\Inventory\Models\Product;
use App\Modules\Inventory\Models\Warehouse;
use App\Modules\MasterData\Models\PriceList;
use App\Modules\Promotion\Services\LoyaltyLedger;
use App\Modules\Sales\Models\PriceListItem;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

/**
 * ⭐ গ্যাপ ৭১ — চেকআউটে পয়েন্ট খরচ: কেবল লগইন করা ক্রেতা; টাকাটা আদেশের সারির ছাড়ে (বিল নিট দামেই); খাতা থেকে কাটা আদেশের বিপরীতে;
 *    ব্যালান্সের বেশি বা বিলের সর্বোচ্চ % ছাড়ালে ফেরে (অর্ডারই বসে না); বাতিলে পয়েন্ট ফেরত।
 */
final class ABuyerSpendsPointsAtCheckoutTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_signed_in_buyer_spends_points_and_gets_them_back_on_cancel(): void
    {
        $this->seed(DemoSeeder::class);
        Queue::fake();
        $company = Company::query()->where('code', 'TDEPOT')->firstOrFail();
        $branch = Branch::query()->where('company_id', $company->id)->where('code', 'MMS')->firstOrFail();
        CompanyContext::set($company->id, $branch->id);
        $settings = app(SettingsService::class);
        $settings->set('commerce.enabled', true);
        // ⓘ নতুন ক্রেতার শুরুর বাকি-সীমা — ক্যাশ অন ডেলিভারি সীমায় মাপা হয় (নিয়ম ক, মালিক ১৭ ডিসেম্বর ২০২৬), শূন্য মানে শূন্য (১ অক্টোবর),
        //    নতুন ক্রেতা সীমা পান কেবল দোকানের সেটিং থেকে (CO, ২০ ডিসেম্বর; ডিফল্ট ০) — এই পরীক্ষা সীমা নিয়ে নয়, তাই যথেষ্ট সীমা
        app(SettingsService::class)->set('commerce.new_buyer_credit_limit', '100000');
        $settings->set('sales.reserve_on_order', false);
        $settings->set('promotion.loyalty_point_value', '1');
        $settings->set('promotion.points_max_bill_percent', '50');

        $tea = Product::query()->where('name_en', 'Premium Tea 250gm')->firstOrFail();
        $list = PriceList::query()->create(['code' => 'TWEBPT', 'name_en' => 'Web', 'is_active' => true]);
        PriceListItem::query()->create(['price_list_id' => $list->id, 'product_id' => $tea->id, 'price' => '170', 'valid_from' => now()->subDay()->toDateString()]);
        $shop = Storefront::query()->create(['code' => 'WEBPT', 'name_en' => 'Web Points', 'branch_id' => $branch->id, 'price_list_id' => $list->id,
            'status' => StorefrontStatus::LIVE, 'default_locale' => 'en', 'currency' => 'BDT']);
        $shop->warehouses()->create(['company_id' => $company->id, 'warehouse_id' => Warehouse::query()->where('code', 'WH-MMS')->value('id')]);
        StorefrontProduct::query()->create(['storefront_id' => $shop->id, 'product_id' => $tea->id, 'published' => true]);
        DeliveryZone::query()->create(['name' => 'Mymensingh city', 'areas' => 'Mymensingh', 'charge' => '60', 'days' => 2, 'is_active' => true]);

        $send = fn (array $extra = []) => $this->post(route('commerce.storefront.checkout', $shop->public_id), ['name' => 'Points Buyer', 'phone' => '01719710001',
            'fulfilment' => 'delivery', 'ship_address' => 'House 1', 'ship_area' => 'Mymensingh', 'pay_mode' => 'cod', 'qty' => [$tea->id => '2'], ...$extra]);

        // ⓘ প্রথম অর্ডারে গ্রাহক তৈরি; ⛔ অতিথি হয়ে পয়েন্ট নয়
        $send()->assertSessionHasNoErrors();
        $customerId = (int) OnlineOrder::query()->sole()->customer_id;
        app(LoyaltyLedger::class)->adjust($customerId, '200', 'test grant');
        $send(['points' => '50'])->assertSessionHasErrors('points');
        $this->assertSame(1, OnlineOrder::query()->count());

        // ⓘ লগইন — ফোনের কোডে
        $this->post(route('commerce.account.code', $shop->public_id), ['phone' => '01719710001'])->assertSessionHas('saved');
        preg_match('/\b(\d{6})\b/', (string) SmsOutbox::query()->where('source', 'commerce_login')->latest('id')->value('body'), $m);
        $this->post(route('commerce.account.enter', $shop->public_id), ['phone' => '01719710001', 'code' => $m[1]])->assertRedirect();
        $this->get(route('commerce.storefront.show', $shop->public_id))->assertOk()->assertSee('data-points-field', false);

        // ⛔ ব্যালান্সের বেশি, আর বিলের ৫০%-এর বেশি (340 টাকার বিলে 200 পয়েন্ট = 200 টাকা) — ফেরে
        $send(['points' => '500'])->assertSessionHasErrors('points');
        // ⓘ the 4th checkout from one phone inside a minute meets commerce-checkout's 3/min limit — a 429 has no session errors, so the refusal under test never ran (com2)
        $this->travel(61)->seconds();
        $send(['points' => '200'])->assertSessionHasErrors('points');
        $this->assertSame(1, OnlineOrder::query()->count());

        // ⓘ ১০০ পয়েন্ট — আদেশের মোট ১০০ কম, খাতায় ১০০ কাটা
        $send(['points' => '100'])->assertSessionHasNoErrors();
        $order = OnlineOrder::query()->latest('id')->firstOrFail();
        $this->assertSame(0, bccomp('100', (string) $order->points_used, 4));
        $this->assertSame(0, bccomp('100', (string) $order->points_discount, 4));
        $plain = (string) OnlineOrder::query()->orderBy('id')->firstOrFail()->salesOrder->total;
        $this->assertSame(0, bccomp(bcsub($plain, '100', 4), (string) $order->salesOrder->total, 4), 'বিক্রয় আদেশ নিট দামে — বিলও তাই হবে');
        $this->assertSame(0, bccomp('100', app(LoyaltyLedger::class)->balance($customerId), 4));

        // ⓘ বাতিল — পয়েন্ট ফেরত
        app(OnlineOrders::class)->cancel($order, 'buyer changed mind');
        $this->assertSame(0, bccomp('200', app(LoyaltyLedger::class)->balance($customerId), 4));

        // ⛔ প্রচার বন্ধ — পয়েন্ট নয়
        $settings->set('promotion.enabled', false);
        $send(['points' => '10'])->assertSessionHasErrors('points');
    }
}
