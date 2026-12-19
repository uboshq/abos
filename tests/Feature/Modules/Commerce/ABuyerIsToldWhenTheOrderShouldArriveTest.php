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
use App\Modules\Commerce\Services\DeliveryPromise;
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
 * ⭐ গ্যাপ ৩৫ — অর্ডারের মুহূর্তে জোনের দিন ধরে আনুমানিক পৌঁছানোর দিন লেখা হয়, ক্রেতা আর কর্মী দেখেন;
 *    পরে জোনের দিন বদলালেও আগের কথা বদলায় না; পিকআপে কিছু নয়; দিন পেরোলে কর্মীর পাতায় লাল।
 */
final class ABuyerIsToldWhenTheOrderShouldArriveTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_zone_days_become_a_fixed_expected_day_on_the_order(): void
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
        $list = PriceList::query()->create(['code' => 'TWEBEX', 'name_en' => 'Web', 'is_active' => true]);
        PriceListItem::query()->create(['price_list_id' => $list->id, 'product_id' => $tea->id, 'price' => '170', 'valid_from' => now()->subDay()->toDateString()]);
        $shop = Storefront::query()->create(['code' => 'WEBEX', 'name_en' => 'Web Expected', 'branch_id' => $branch->id, 'price_list_id' => $list->id,
            'status' => StorefrontStatus::LIVE, 'default_locale' => 'en', 'currency' => 'BDT']);
        $shop->warehouses()->create(['company_id' => $company->id, 'warehouse_id' => Warehouse::query()->where('code', 'WH-MMS')->value('id')]);
        StorefrontProduct::query()->create(['storefront_id' => $shop->id, 'product_id' => $tea->id, 'published' => true]);
        $zone = DeliveryZone::query()->create(['name' => 'Mymensingh city', 'areas' => 'Mymensingh, Ganginarpar', 'charge' => '60', 'days' => 3, 'is_active' => true]);

        $this->get(route('commerce.storefront.show', $shop->public_id))->assertOk()->assertSee(__('commerce::delivery_promise.days', ['n' => 3]));

        $this->post(route('commerce.storefront.checkout', $shop->public_id), ['name' => 'Far Buyer', 'phone' => '01719500001', 'fulfilment' => 'delivery',
            'ship_address' => 'House 5, Road 9', 'ship_area' => 'Mymensingh', 'pay_mode' => 'cod', 'qty' => [$tea->id => '1']])->assertSessionHasNoErrors();
        $sent = OnlineOrder::query()->latest('id')->firstOrFail();
        $this->assertSame(now()->addDays(3)->toDateString(), $sent->expected_on?->toDateString());

        $this->post(route('commerce.storefront.checkout', $shop->public_id), ['name' => 'Near Buyer', 'phone' => '01719500002', 'fulfilment' => 'pickup',
            'pay_mode' => 'cod', 'qty' => [$tea->id => '1']])->assertSessionHasNoErrors();
        $this->assertNull(OnlineOrder::query()->latest('id')->firstOrFail()->expected_on);

        // ⓘ কথা বদলায় না — জোনের দিন পরে বদলালেও
        $zone->update(['days' => 7]);
        $this->assertSame(now()->addDays(3)->toDateString(), $sent->fresh()->expected_on?->toDateString());

        $this->get(route('commerce.pay.show', $sent->pay_token))->assertOk()->assertSee('data-expected-on', false);

        // ⓘ দিন পেরোলে, অর্ডার এখনো দোকানে — দেরি
        $this->assertFalse(app(DeliveryPromise::class)->late($sent->fresh()));
        $this->travel(4)->days();
        $this->assertTrue(app(DeliveryPromise::class)->late($sent->fresh()));

        $owner = User::query()->where('email', 'owner@abos.test')->firstOrFail();
        $this->actingAs($owner)->get(route('commerce.order.show', $sent))->assertOk()->assertSee(__('commerce::delivery_promise.late'));
    }
}
