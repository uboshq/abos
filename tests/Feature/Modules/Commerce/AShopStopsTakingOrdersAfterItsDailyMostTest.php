<?php

declare(strict_types=1);

namespace Tests\Feature\Modules\Commerce;

use App\Core\Services\SettingsService;
use App\Core\Support\CompanyContext;
use App\Models\Branch;
use App\Models\Company;
use App\Models\User;
use App\Modules\Commerce\Models\OnlineOrder;
use App\Modules\Commerce\Models\Storefront;
use App\Modules\Commerce\Models\StorefrontProduct;
use App\Modules\Commerce\Services\OnlineOrders;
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
 * ⭐ গ্যাপ ৫১ — দোকানে দিনে সর্বোচ্চ অর্ডার: সীমায় পৌঁছালে চেকআউট ফেরে, বাতিল অর্ডার জায়গা ফেরায়, পরের দিন আবার; খালি = সীমা নেই।
 */
final class AShopStopsTakingOrdersAfterItsDailyMostTest extends TestCase
{
    use RefreshDatabase;

    public function test_checkout_stops_at_the_daily_most_and_starts_again_tomorrow(): void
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
        $list = PriceList::query()->create(['code' => 'TWEBDY', 'name_en' => 'Web', 'is_active' => true]);
        PriceListItem::query()->create(['price_list_id' => $list->id, 'product_id' => $tea->id, 'price' => '170', 'valid_from' => now()->subDay()->toDateString()]);
        $shop = Storefront::query()->create(['code' => 'WEBDY', 'name_en' => 'Web Daily', 'branch_id' => $branch->id, 'price_list_id' => $list->id,
            'status' => StorefrontStatus::LIVE, 'default_locale' => 'en', 'currency' => 'BDT']);
        $shop->warehouses()->create(['company_id' => $company->id, 'warehouse_id' => Warehouse::query()->where('code', 'WH-MMS')->value('id')]);
        StorefrontProduct::query()->create(['storefront_id' => $shop->id, 'product_id' => $tea->id, 'published' => true]);

        $order = fn (string $phone) => $this->post(route('commerce.storefront.checkout', $shop->public_id),
            ['name' => 'Daily Buyer', 'phone' => $phone, 'fulfilment' => 'pickup', 'pay_mode' => 'cod', 'qty' => [$tea->id => '1']]);

        // ⓘ খালি = সীমা নেই
        $order('01719510001')->assertSessionHasNoErrors();

        $shop->forceFill(['max_orders_per_day' => 2])->save();
        $order('01719510002')->assertSessionHasNoErrors();
        $order('01719510003')->assertSessionHasErrors(['lines' => __('commerce::limits.refuse.per_day')]);
        $this->assertSame(2, OnlineOrder::query()->count());

        // ⓘ বাতিল অর্ডার জায়গা ফেরায়
        app(OnlineOrders::class)->cancel(OnlineOrder::query()->latest('id')->firstOrFail(), 'buyer asked');
        $order('01719510004')->assertSessionHasNoErrors();
        $order('01719510005')->assertSessionHasErrors('lines');

        // ⓘ পরের দিন আবার
        $this->travel(1)->days();
        $order('01719510006')->assertSessionHasNoErrors();

        // ⓘ দোকানের ফর্মে ঘর আছে
        $this->actingAs(User::query()->where('email', 'owner@abos.test')->firstOrFail());
        $this->get(route('commerce.shop.edit', $shop))->assertOk()->assertSee('name="max_orders_per_day"', false);
    }
}
