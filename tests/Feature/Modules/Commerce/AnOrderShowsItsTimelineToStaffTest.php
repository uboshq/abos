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
use App\Modules\Commerce\Services\OrderTimeline;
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
 * ⭐ গ্যাপ ৪২ — কর্মীর অর্ডারের পাতায় সময়রেখা: অর্ডার, আটকানো, তৈরি, হাতে দেওয়া — সময়ের ক্রমে; কেবল পড়া।
 */
final class AnOrderShowsItsTimelineToStaffTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_order_page_lists_what_happened_in_time_order(): void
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
        $list = PriceList::query()->create(['code' => 'TWEBTL', 'name_en' => 'Web', 'is_active' => true]);
        PriceListItem::query()->create(['price_list_id' => $list->id, 'product_id' => $tea->id, 'price' => '170', 'valid_from' => now()->subDay()->toDateString()]);
        $shop = Storefront::query()->create(['code' => 'WEBTL', 'name_en' => 'Web Timeline', 'branch_id' => $branch->id, 'price_list_id' => $list->id,
            'status' => StorefrontStatus::LIVE, 'default_locale' => 'en', 'currency' => 'BDT']);
        $shop->warehouses()->create(['company_id' => $company->id, 'warehouse_id' => Warehouse::query()->where('code', 'WH-MMS')->value('id')]);
        StorefrontProduct::query()->create(['storefront_id' => $shop->id, 'product_id' => $tea->id, 'published' => true]);

        $this->post(route('commerce.storefront.checkout', $shop->public_id), ['name' => 'Timeline Buyer', 'phone' => '01719130001',
            'fulfilment' => 'pickup', 'pay_mode' => 'cod', 'qty' => [$tea->id => '1']])->assertSessionHasNoErrors();
        $order = OnlineOrder::query()->sole();

        $this->actingAs(User::query()->where('email', 'owner@abos.test')->firstOrFail());
        $this->travel(1)->minutes();
        $this->post(route('commerce.order.ready', $order))->assertSessionHasNoErrors();
        $this->travel(1)->minutes();
        $this->post(route('commerce.order.hand_over', $order))->assertSessionHasNoErrors();

        $kinds = array_column(app(OrderTimeline::class)->for($order->fresh()), 'kind');
        $this->assertSame(['placed', 'ready', 'handed_over'], $kinds);

        $this->get(route('commerce.order.show', $order))->assertOk()->assertSee('data-timeline', false)
            ->assertSeeInOrder([__('commerce::timeline.ready'), __('commerce::timeline.handed_over')]);
    }
}
