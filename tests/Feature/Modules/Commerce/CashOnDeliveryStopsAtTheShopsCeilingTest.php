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
 * ⭐ গ্যাপ ৪১ — ক্যাশ অন ডেলিভারির সর্বোচ্চ (পণ্য + ডেলিভারি চার্জ): বেশি হলে COD ফেরত, আগাম টাকায় চলে; 0 = নেই।
 */
final class CashOnDeliveryStopsAtTheShopsCeilingTest extends TestCase
{
    use \Tests\Concerns\HasABankLeaf;
    use RefreshDatabase;

    public function test_cod_above_the_ceiling_is_refused_and_prepaid_still_goes(): void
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
        $list = PriceList::query()->create(['code' => 'TWEBCM', 'name_en' => 'Web', 'is_active' => true]);
        PriceListItem::query()->create(['price_list_id' => $list->id, 'product_id' => $tea->id, 'price' => '170', 'valid_from' => now()->subDay()->toDateString()]);
        $shop = Storefront::query()->create(['code' => 'WEBCM', 'name_en' => 'Web COD Max', 'branch_id' => $branch->id, 'price_list_id' => $list->id,
            'status' => StorefrontStatus::LIVE, 'default_locale' => 'en', 'currency' => 'BDT']);
        $shop->warehouses()->create(['company_id' => $company->id, 'warehouse_id' => Warehouse::query()->where('code', 'WH-MMS')->value('id')]);
        StorefrontProduct::query()->create(['storefront_id' => $shop->id, 'product_id' => $tea->id, 'published' => true]);
        // ⓘ আগাম টাকার ঘর দেখায় কেবল চালু গেটওয়ে থাকলে (0c8969e0e, ১৭ ডিসেম্বর ২০২৬) — এই পরীক্ষা আগের, গেটওয়ে বসাত না (rt22b)
        $method = \App\Modules\MasterData\Models\PaymentMethod::query()->create(['code' => 'WEBPCM', 'name_en' => 'Web card', 'kind' => 'card', 'account_id' => $this->aBankLeaf()->id, 'is_active' => true]);
        \App\Modules\Commerce\Models\PaymentGateway::query()->create(['gateway' => 'sslcommerz', 'payment_method_id' => $method->id,
            'credentials' => ['store_id' => 's', 'store_password' => 'p'], 'sandbox' => true, 'is_active' => true]);
        DeliveryZone::query()->create(['name' => 'Mymensingh city', 'areas' => 'Mymensingh', 'charge' => '60', 'days' => 2, 'is_active' => true]);

        $buy = fn (string $phone, string $qty, string $mode) => $this->post(route('commerce.storefront.checkout', $shop->public_id), ['name' => 'COD Buyer',
            'phone' => $phone, 'fulfilment' => 'delivery', 'ship_address' => 'House 2', 'ship_area' => 'Mymensingh', 'pay_mode' => $mode, 'qty' => [$tea->id => $qty]]);

        // ⓘ 0 = নেই
        $buy('01719120001', '3', 'cod')->assertSessionHasNoErrors();

        // ⓘ 2 × 170 + 60 = 400 ঠিক সীমায় চলে; 3 × 170 + 60 = 570 বেশি — ডেলিভারি চার্জসহ গোনা
        $shop->update(['cod_max' => '400']);
        $this->get(route('commerce.storefront.show', $shop->public_id))->assertOk()->assertSee('data-cod-max', false);
        $buy('01719120002', '2', 'cod')->assertSessionHasNoErrors();
        $buy('01719120003', '3', 'cod')->assertSessionHasErrors('pay_mode');
        $this->assertSame(2, OnlineOrder::query()->count());

        $buy('01719120004', '3', 'prepaid')->assertSessionHasNoErrors();
        $this->assertSame(3, OnlineOrder::query()->count());

        // ⓘ রিভিউ — দোকান থেকে নেওয়ায় সীমা নেই (কুরিয়ারের ঝুঁকি নেই)
        $this->post(route('commerce.storefront.checkout', $shop->public_id), ['name' => 'COD Buyer', 'phone' => '01719120005',
            'fulfilment' => 'pickup', 'pay_mode' => 'cod', 'qty' => [$tea->id => '3']])->assertSessionHasNoErrors();
        $this->assertSame(4, OnlineOrder::query()->count());
    }
}
