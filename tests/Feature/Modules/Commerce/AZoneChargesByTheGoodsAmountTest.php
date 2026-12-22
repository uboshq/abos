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
use App\Modules\Commerce\Models\ZoneRate;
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
 * ⭐ গ্যাপ ৫৬ — জোনের চার্জের ধাপ মালের অঙ্ক ধরে: ফর্মে "মাল=চার্জ", ভুল লাইন/দুবার/মূল চার্জের কম ফেরত;
 *    অর্ডারে মিলানো ধাপের চার্জ; ধাপ মুছলে মূল চার্জ।
 */
final class AZoneChargesByTheGoodsAmountTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_charge_steps_up_with_the_goods_and_never_below_the_zone_charge(): void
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

        $tea = Product::query()->where('name_en', 'Premium Tea 250gm')->firstOrFail();
        $list = PriceList::query()->create(['code' => 'TWEBZR', 'name_en' => 'Web', 'is_active' => true]);
        PriceListItem::query()->create(['price_list_id' => $list->id, 'product_id' => $tea->id, 'price' => '170', 'valid_from' => now()->subDay()->toDateString()]);
        $shop = Storefront::query()->create(['code' => 'WEBZR', 'name_en' => 'Web Rates', 'branch_id' => $branch->id, 'price_list_id' => $list->id,
            'status' => StorefrontStatus::LIVE, 'default_locale' => 'en', 'currency' => 'BDT']);
        $shop->warehouses()->create(['company_id' => $company->id, 'warehouse_id' => Warehouse::query()->where('code', 'WH-MMS')->value('id')]);
        StorefrontProduct::query()->create(['storefront_id' => $shop->id, 'product_id' => $tea->id, 'published' => true]);
        $zone = DeliveryZone::query()->create(['name' => 'Mymensingh city', 'areas' => 'Mymensingh', 'charge' => '60', 'days' => 2, 'is_active' => true]);

        $form = ['name' => 'Mymensingh city', 'areas' => 'Mymensingh', 'charge' => '60', 'days' => '2', 'is_active' => '1'];
        $this->actingAs(User::query()->where('email', 'owner@abos.test')->firstOrFail());
        $this->put(route('commerce.zone.update', $zone), $form + ['rates' => "300=80\nabc"])->assertSessionHasErrors('rates');
        $this->put(route('commerce.zone.update', $zone), $form + ['rates' => "300=80\n300=90"])->assertSessionHasErrors('rates');
        $this->put(route('commerce.zone.update', $zone), $form + ['rates' => '300=50'])->assertSessionHasErrors('rates');
        $this->assertSame(0, ZoneRate::query()->count());

        $this->put(route('commerce.zone.update', $zone), $form + ['rates' => "300=80\n\n 600 = 100 "])->assertSessionHasNoErrors();
        $this->assertSame(2, ZoneRate::query()->where('zone_id', $zone->id)->count());
        $this->assertSame("300=80\n600=100", $zone->fresh()->ratesText());
        $this->assertSame('60.0000', $zone->fresh()->chargeFor('299.9999'));
        $this->assertSame('80.0000', $zone->fresh()->chargeFor('300'));
        $this->assertSame('100.0000', $zone->fresh()->chargeFor('5000'));
        auth()->logout();

        $charge = function (string $phone, string $qty) use ($shop, $tea): string {
            $this->post(route('commerce.storefront.checkout', $shop->public_id), ['name' => 'Rate Buyer', 'phone' => $phone,
                'fulfilment' => 'delivery', 'ship_address' => 'House 1', 'ship_area' => 'Mymensingh', 'pay_mode' => 'cod', 'qty' => [$tea->id => $qty]])
                ->assertSessionHasNoErrors();

            return rtrim(rtrim((string) OnlineOrder::query()->latest('id')->value('delivery_charge'), '0'), '.');
        };

        $this->assertSame('60', $charge('01719560001', '1'));
        $this->assertSame('80', $charge('01719560002', '2'));
        $this->assertSame('100', $charge('01719560003', '4'));

        // ⓘ ধাপ মুছলে মূল চার্জ
        $this->actingAs(User::query()->where('email', 'owner@abos.test')->firstOrFail());
        $this->put(route('commerce.zone.update', $zone), $form + ['rates' => ''])->assertSessionHasNoErrors();
        $this->assertSame(0, ZoneRate::query()->count());
        auth()->logout();
        $this->assertSame('60', $charge('01719560004', '4'));
    }

    /** ⭐ গ্যাপ ৬৬ — ওজনের ধাপ: সব পণ্যের ওজন জানা থাকলে দুই ধাপের বড়টা; ওজন না জানা থাকলে কেবল অঙ্কের ধাপ; পণ্যের ফর্মে ওজন */
    public function test_the_charge_also_steps_by_weight_when_every_product_has_one(): void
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

        $tea = Product::query()->where('name_en', 'Premium Tea 250gm')->firstOrFail();
        $list = PriceList::query()->create(['code' => 'TWEBZW', 'name_en' => 'Web', 'is_active' => true]);
        PriceListItem::query()->create(['price_list_id' => $list->id, 'product_id' => $tea->id, 'price' => '170', 'valid_from' => now()->subDay()->toDateString()]);
        $shop = Storefront::query()->create(['code' => 'WEBZW', 'name_en' => 'Web Weight', 'branch_id' => $branch->id, 'price_list_id' => $list->id,
            'status' => StorefrontStatus::LIVE, 'default_locale' => 'en', 'currency' => 'BDT']);
        $shop->warehouses()->create(['company_id' => $company->id, 'warehouse_id' => Warehouse::query()->where('code', 'WH-MMS')->value('id')]);
        StorefrontProduct::query()->create(['storefront_id' => $shop->id, 'product_id' => $tea->id, 'published' => true]);
        $zone = DeliveryZone::query()->create(['name' => 'Mymensingh city', 'areas' => 'Mymensingh', 'charge' => '60', 'days' => 2, 'is_active' => true]);

        $this->actingAs(User::query()->where('email', 'owner@abos.test')->firstOrFail());
        $this->get(route('inventory.product.edit', $tea))->assertOk()->assertSee('name="weight_grams"', false);
        $form = ['name' => 'Mymensingh city', 'areas' => 'Mymensingh', 'charge' => '60', 'days' => '2', 'is_active' => '1'];
        $this->put(route('commerce.zone.update', $zone), $form + ['weight_rates' => '1000=50'])->assertSessionHasErrors('weight_rates');
        $this->put(route('commerce.zone.update', $zone), $form + ['rates' => '600=70', 'weight_rates' => "1000=90
3000=150"])->assertSessionHasNoErrors();
        $this->assertSame("1000=90\n3000=150", $zone->fresh()->ratesText(ZoneRate::WEIGHT));
        auth()->logout();

        $fresh = $zone->fresh();
        $this->assertSame('60.0000', $fresh->chargeFor('170', 250));
        $this->assertSame('90.0000', $fresh->chargeFor('170', 1000));
        $this->assertSame('70.0000', $fresh->chargeFor('700', null), 'weight not known: goods steps only');
        $this->assertSame('150.0000', $fresh->chargeFor('700', 3500), 'the higher of the two');

        $charge = function (string $phone, string $qty) use ($shop, $tea): string {
            $this->post(route('commerce.storefront.checkout', $shop->public_id), ['name' => 'Weight Buyer', 'phone' => $phone,
                'fulfilment' => 'delivery', 'ship_address' => 'House 1', 'ship_area' => 'Mymensingh', 'pay_mode' => 'cod', 'qty' => [$tea->id => $qty]])
                ->assertSessionHasNoErrors();

            return rtrim(rtrim((string) OnlineOrder::query()->latest('id')->value('delivery_charge'), '0'), '.');
        };

        // ⓘ ওজন না জানা — 4 x 170 = 680 মাল → অঙ্কের ধাপ 70
        $this->assertSame('70', $charge('01719660001', '4'));

        // ⓘ ওজন 300g: 4টা = 1200g → ওজনের ধাপ 90 (অঙ্কের 70-এর চেয়ে বড়)
        $tea->forceFill(['weight_grams' => 300])->save();
        $this->assertSame('90', $charge('01719660002', '4'));
        $this->assertSame('60', $charge('01719660003', '1'));
    }
}
