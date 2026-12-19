<?php

declare(strict_types=1);

namespace Tests\Feature\Modules\Commerce;

use App\Core\Services\SettingsService;
use App\Core\Support\CompanyContext;
use App\Models\Branch;
use App\Models\Company;
use App\Modules\Commerce\Models\DeliveryZone;
use App\Modules\Commerce\Models\OnlineOrder;
use App\Modules\Commerce\Models\Storefront;
use App\Modules\Commerce\Models\StorefrontProduct;
use App\Modules\Commerce\Support\StorefrontStatus;
use App\Modules\Inventory\Models\Product;
use App\Modules\Inventory\Models\Warehouse;
use App\Modules\MasterData\Models\PriceList;
use App\Modules\Sales\Models\PriceListItem;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

/**
 * ⭐ গ্যাপ ৩৭ — "কেবল জোনের এলাকায়" চালু হলে জোন না মেলা এলাকায় ওয়েবের হোম ডেলিভারি অর্ডার নয়; বন্ধ থাকলে আগের মতো; পিকআপে লাগে না।
 */
final class AShopDeliversOnlyWhereItHasAZoneTest extends TestCase
{
    use RefreshDatabase;

    public function test_an_area_without_a_zone_is_refused_only_when_the_shop_says_so(): void
    {
        $this->seed(DemoSeeder::class);
        Queue::fake();
        $company = Company::query()->where('code', 'TDEPOT')->firstOrFail();
        $branch = Branch::query()->where('company_id', $company->id)->where('code', 'MMS')->firstOrFail();
        CompanyContext::set($company->id, $branch->id);
        app(SettingsService::class)->set('commerce.enabled', true);
        // ⓘ নতুন অনলাইন ক্রেতার শুরুর বাকি-সীমা (CO, 20 Dec 2026) — নিয়ম ক-তে ক্যাশ অন ডেলিভারি সীমায় মাপা হয়, আর নতুন ক্রেতা সীমা ০ নিয়ে
        //   জন্মান; এই পরীক্ষা বাকির নিয়মের নয়, তাই দোকানের নিজের সেটিংয়ে শুরুর সীমা (ch1, 20 Dec 2026)
        app(SettingsService::class)->set('commerce.new_buyer_credit_limit', '1000000');
        app(SettingsService::class)->set('sales.reserve_on_order', false);

        $tea = Product::query()->where('name_en', 'Premium Tea 250gm')->firstOrFail();
        $list = PriceList::query()->create(['code' => 'TWEBZO', 'name_en' => 'Web', 'is_active' => true]);
        PriceListItem::query()->create(['price_list_id' => $list->id, 'product_id' => $tea->id, 'price' => '170', 'valid_from' => now()->subDay()->toDateString()]);
        $shop = Storefront::query()->create(['code' => 'WEBZO', 'name_en' => 'Web Zones', 'branch_id' => $branch->id, 'price_list_id' => $list->id,
            'status' => StorefrontStatus::LIVE, 'default_locale' => 'en', 'currency' => 'BDT']);
        $shop->warehouses()->create(['company_id' => $company->id, 'warehouse_id' => Warehouse::query()->where('code', 'WH-MMS')->value('id')]);
        StorefrontProduct::query()->create(['storefront_id' => $shop->id, 'product_id' => $tea->id, 'published' => true]);
        DeliveryZone::query()->create(['name' => 'Mymensingh city', 'areas' => 'Mymensingh, Ganginarpar', 'charge' => '60', 'days' => 2, 'is_active' => true]);

        $send = fn (string $phone, string $area) => $this->post(route('commerce.storefront.checkout', $shop->public_id), ['name' => 'Zone Buyer', 'phone' => $phone,
            'fulfilment' => 'delivery', 'ship_address' => 'House 1', 'ship_area' => $area, 'pay_mode' => 'cod', 'qty' => [$tea->id => '1']]);

        // ⓘ বন্ধ (ডিফল্ট) — আগের মতো, চার্জ 0
        $send('01719700001', 'Sylhet')->assertSessionHasNoErrors();
        $this->assertSame(1, OnlineOrder::query()->count());

        $shop->update(['zones_only' => true]);
        $send('01719700002', 'Sylhet')->assertSessionHasErrors('ship_area');
        $this->assertSame(1, OnlineOrder::query()->count());

        $send('01719700003', 'Ganginarpar')->assertSessionHasNoErrors();
        $this->assertSame(2, OnlineOrder::query()->count());

        $this->post(route('commerce.storefront.checkout', $shop->public_id), ['name' => 'Zone Buyer', 'phone' => '01719700004',
            'fulfilment' => 'pickup', 'pay_mode' => 'cod', 'qty' => [$tea->id => '1']])->assertSessionHasNoErrors();
        $this->assertSame(3, OnlineOrder::query()->count());

        // ⓘ রিভিউ — নিয়মিত অর্ডারের পরের দফা (channel web, কিন্তু চেকআউট নয়, যেমন [[Subscriptions::runOne()]]) আটকায় না
        $buyer = OnlineOrder::query()->firstOrFail()->customer_id;
        app(\App\Modules\Commerce\Services\OnlineOrders::class)->place($shop->fresh(), ['customer_id' => (int) $buyer, 'fulfilment' => 'delivery',
            'channel' => 'web', 'pay_mode' => 'cod', 'ship_name' => 'Zone Buyer', 'ship_phone' => '01719700001', 'ship_address' => 'House 1', 'ship_area' => 'Sylhet'],
            [['product_id' => $tea->id, 'qty' => '1']]);
        $this->assertSame(4, OnlineOrder::query()->count());
    }
}
