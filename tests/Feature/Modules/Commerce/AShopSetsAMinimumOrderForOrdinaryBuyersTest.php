<?php

declare(strict_types=1);

namespace Tests\Feature\Modules\Commerce;

use App\Core\Services\SettingsService;
use App\Core\Support\CompanyContext;
use App\Models\Branch;
use App\Models\Company;
use App\Modules\Commerce\Models\OnlineOrder;
use App\Modules\Commerce\Models\Storefront;
use App\Modules\Commerce\Models\StorefrontProduct;
use App\Modules\Commerce\Services\OnlineOrders;
use App\Modules\Commerce\Support\StorefrontStatus;
use App\Modules\Customer\Models\Customer;
use App\Modules\Inventory\Models\Product;
use App\Modules\Inventory\Models\Warehouse;
use App\Modules\MasterData\Models\PriceList;
use App\Modules\Sales\Models\PriceListItem;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

/**
 * ⭐ গ্যাপ ৩৪ — দোকানের সর্বনিম্ন অর্ডার (সাধারণ ক্রেতা, ডেলিভারি চার্জ ছাড়া পণ্যের দামে)।
 * ⓘ 0 = নেই; কেবল দোকানের চেকআউটে — কর্মীর হাতের অর্ডারে নয়।
 */
final class AShopSetsAMinimumOrderForOrdinaryBuyersTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_checkout_refuses_below_the_minimum_and_staff_orders_are_not_held_to_it(): void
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
        $list = PriceList::query()->create(['code' => 'TWEBMO', 'name_en' => 'Web', 'is_active' => true]);
        PriceListItem::query()->create(['price_list_id' => $list->id, 'product_id' => $tea->id, 'price' => '170', 'valid_from' => now()->subDay()->toDateString()]);
        $shop = Storefront::query()->create(['code' => 'WEBMO', 'name_en' => 'Web Minimum', 'branch_id' => $branch->id, 'price_list_id' => $list->id,
            'status' => StorefrontStatus::LIVE, 'default_locale' => 'en', 'currency' => 'BDT']);
        $shop->warehouses()->create(['company_id' => $company->id, 'warehouse_id' => Warehouse::query()->where('code', 'WH-MMS')->value('id')]);
        StorefrontProduct::query()->create(['storefront_id' => $shop->id, 'product_id' => $tea->id, 'published' => true]);

        $checkout = fn (string $phone, string $qty) => $this->post(route('commerce.storefront.checkout', $shop->public_id),
            ['name' => 'Min Buyer', 'phone' => $phone, 'fulfilment' => 'pickup', 'pay_mode' => 'cod', 'qty' => [$tea->id => $qty]]);

        // ⓘ 0 = নেই
        $checkout('01719400001', '1')->assertSessionHasNoErrors();
        $this->assertSame(1, OnlineOrder::query()->count());

        $shop->update(['min_order' => '500']);
        $this->get(route('commerce.storefront.show', $shop->public_id))->assertOk()->assertSee('data-min-order', false);

        $checkout('01719400002', '2')->assertSessionHasErrors('lines');
        $this->assertSame(1, OnlineOrder::query()->count());

        $checkout('01719400003', '3')->assertSessionHasNoErrors();
        $this->assertSame(2, OnlineOrder::query()->count());

        // ⓘ কর্মীর হাতের অর্ডার (min_order চাবি ছাড়া) — সীমা লাগে না
        $customer = Customer::query()->latest('id')->firstOrFail();
        app(OnlineOrders::class)->place($shop->fresh(), ['customer_id' => (int) $customer->id, 'fulfilment' => 'pickup', 'channel' => 'manual',
            'ship_name' => 'Min Buyer', 'ship_phone' => '01719400003', 'pay_mode' => 'cod', 'pickup_branch_id' => $branch->id], [['product_id' => $tea->id, 'qty' => '1']]);
        $this->assertSame(3, OnlineOrder::query()->count());
    }
}
