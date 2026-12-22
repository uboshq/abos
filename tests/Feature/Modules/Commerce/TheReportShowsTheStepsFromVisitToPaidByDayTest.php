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
use App\Modules\Commerce\Services\ShopReports;
use App\Modules\Commerce\Support\StorefrontStatus;
use App\Modules\Inventory\Models\Product;
use App\Modules\Inventory\Models\Warehouse;
use App\Modules\MasterData\Models\PriceList;
use App\Modules\Sales\Models\PriceListItem;
use Carbon\CarbonImmutable;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

/**
 * ⭐ গ্যাপ ৬৩ — রিপোর্টে দিনপিছু ধাপ: দর্শক → চেকআউট শুরু → অর্ডার (বাতিল বাদ) → টাকা পাওয়া; মোট আর আগের ধাপের ভাগ।
 */
final class TheReportShowsTheStepsFromVisitToPaidByDayTest extends TestCase
{
    use RefreshDatabase;

    public function test_each_day_counts_visitors_checkouts_orders_and_paid(): void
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
        $list = PriceList::query()->create(['code' => 'TWEBFN', 'name_en' => 'Web', 'is_active' => true]);
        PriceListItem::query()->create(['price_list_id' => $list->id, 'product_id' => $tea->id, 'price' => '170', 'valid_from' => now()->subDay()->toDateString()]);
        $shop = Storefront::query()->create(['code' => 'WEBFN', 'name_en' => 'Web Funnel', 'branch_id' => $branch->id, 'price_list_id' => $list->id,
            'status' => StorefrontStatus::LIVE, 'default_locale' => 'en', 'currency' => 'BDT']);
        $shop->warehouses()->create(['company_id' => $company->id, 'warehouse_id' => Warehouse::query()->where('code', 'WH-MMS')->value('id')]);
        StorefrontProduct::query()->create(['storefront_id' => $shop->id, 'product_id' => $tea->id, 'published' => true]);

        $today = CarbonImmutable::today();
        foreach (range(1, 5) as $i) {
            DB::table('commerce_visits')->insert(['company_id' => $company->id, 'storefront_id' => $shop->id, 'visitor' => str_pad((string) $i, 40, 'v'),
                'day' => $today->toDateString(), 'views' => 1, 'last_seen_at' => now()]);
        }
        DB::table('commerce_visits')->insert(['company_id' => $company->id, 'storefront_id' => $shop->id, 'visitor' => str_repeat('y', 40),
            'day' => $today->subDay()->toDateString(), 'views' => 1, 'last_seen_at' => now()->subDay()]);

        // ⓘ তিনটে চেকআউট (প্রতিটায় কার্ট রাখা হয়), একটা বাতিল, একটা টাকা পাওয়া
        foreach (['01719630001', '01719630002', '01719630003'] as $phone) {
            $this->post(route('commerce.storefront.checkout', $shop->public_id),
                ['name' => 'Funnel Buyer', 'phone' => $phone, 'fulfilment' => 'pickup', 'pay_mode' => 'cod', 'qty' => [$tea->id => '1']])->assertSessionHasNoErrors();
        }
        [$a, $b] = OnlineOrder::query()->orderBy('id')->get()->all();
        app(OnlineOrders::class)->cancel($a, 'buyer asked');
        $b->forceFill(['payment_state' => 'paid'])->save();

        $f = app(ShopReports::class)->funnel($today->subDay(), $today);
        $this->assertSame(['day' => $today->toDateString(), 'visitors' => 5, 'checkouts' => 3, 'orders' => 2, 'paid' => 1], $f['days'][0]);
        $this->assertSame(['day' => $today->subDay()->toDateString(), 'visitors' => 1, 'checkouts' => 0, 'orders' => 0, 'paid' => 0], $f['days'][1]);
        $this->assertSame(['visitors' => 6, 'checkouts' => 3, 'orders' => 2, 'paid' => 1], $f['total']);
        $this->assertSame('50.0%', ShopReports::step(6, 3));
        $this->assertNull(ShopReports::step(0, 3));

        $this->actingAs(User::query()->where('email', 'owner@abos.test')->firstOrFail());
        $this->get(route('commerce.report.index', ['period' => '7d']))->assertOk()->assertSee('data-funnel', false)
            ->assertSee('data-funnel-day="'.$today->toDateString().'"', false)->assertSee(__('commerce::report.funnel.title'));
    }
}
