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
use App\Modules\Customer\Models\Customer;
use App\Modules\Inventory\Models\Product;
use App\Modules\Inventory\Models\Warehouse;
use App\Modules\MasterData\Models\PriceList;
use App\Modules\Sales\Models\PriceListItem;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Tests\Concerns\HasBranchCustomers;
use Tests\TestCase;

/**
 * ⭐ D6ঙ (28 Dec 2026) — রিপোর্ট আর লাইভ ভিউ:
 *    টাকা বিক্রয় আদেশের মোট থেকে, বাতিল মোটে নয়; ভিজিটর একজন একবার (দিনে), যন্ত্র গোনা নয়, নাম/IP রাখা নয়;
 *    "এখন" = শেষ ৫ মিনিট; পুরোনো ছাপ ৯০ দিন পরে মোছে।
 */
final class TheShopReportCountsFromTheOrdersAndSeesWhoIsInTest extends TestCase
{
    use HasBranchCustomers;
    use RefreshDatabase;

    private Storefront $shop;

    private Product $tea;

    private Customer $buyer;

    private User $owner;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DemoSeeder::class);
        Queue::fake();

        $company = Company::query()->where('code', 'TDEPOT')->firstOrFail();
        $branch = Branch::query()->where('company_id', $company->id)->where('code', 'MMS')->firstOrFail();
        CompanyContext::set($company->id, $branch->id);
        app(SettingsService::class)->set('commerce.enabled', true);
        app(SettingsService::class)->set('sales.reserve_on_order', false);
        app(SettingsService::class)->set('commerce.online_credit_rule', 'never');

        $warehouse = Warehouse::query()->where('code', 'WH-MMS')->firstOrFail();
        $this->tea = Product::query()->where('name_en', 'Premium Tea 250gm')->firstOrFail();
        $list = PriceList::query()->create(['code' => 'TWEBR', 'name_en' => 'Web', 'is_active' => true]);
        PriceListItem::query()->create(['price_list_id' => $list->id, 'product_id' => $this->tea->id, 'price' => '170', 'valid_from' => now()->subDay()->toDateString()]);
        $this->shop = Storefront::query()->create(['code' => 'WEBR', 'name_en' => 'Web Report', 'branch_id' => $branch->id, 'price_list_id' => $list->id,
            'status' => StorefrontStatus::LIVE, 'default_locale' => 'en', 'currency' => 'BDT']);
        $this->shop->warehouses()->create(['company_id' => $company->id, 'warehouse_id' => $warehouse->id]);
        StorefrontProduct::query()->create(['storefront_id' => $this->shop->id, 'product_id' => $this->tea->id, 'published' => true]);

        $this->buyer = $this->branchCustomers((int) $branch->id, 1)[0];
        $this->owner = User::query()->where('email', 'owner@abos.test')->firstOrFail();
    }

    public function test_money_comes_from_the_orders_and_a_cancelled_one_is_counted_apart(): void
    {
        $kept = $this->order(2);
        $gone = $this->order(1);
        $this->actingAs($this->owner);
        app(OnlineOrders::class)->cancel($gone, 'test');

        $sum = app(ShopReports::class)->summary(today(), today(), (int) $this->shop->id);

        $this->assertSame(1, $sum['orders']);
        $this->assertSame(1, $sum['cancelled']);
        $this->assertSame(0, bccomp((string) $kept->salesOrder->fresh()->total, $sum['gross'], 2));
        $this->assertSame($this->tea->code, $sum['top'][0]->code);

        $this->get(route('commerce.report.index', ['period' => 'today', 'shop' => $this->shop->id]))->assertOk()
            ->assertSee($kept->salesOrder->document_no)->assertDontSee($gone->salesOrder->document_no);
    }

    public function test_a_visitor_is_one_mark_a_day_a_bot_is_none_and_old_marks_go(): void
    {
        $page = route('commerce.storefront.show', $this->shop->public_id);

        /*
         * ⓘ একজন ক্রেতা = একটা ব্রাউজার, যে সেশনের কুকি ফেরত পাঠায় — ছাপ সেশন ধরে ([[ShopReports]]: IP/ফোন নয়); পরীক্ষার অনুরোধ
         *   কুকি বয় না, তাই দ্বিতীয়টা নতুন সেশন আর নতুন ছাপ হত (rt22b) — প্রথম উত্তরের সেশন-কুকি দ্বিতীয়টায়
         */
        $first = $this->withHeader('User-Agent', 'Mozilla/5.0 Test')->get($page)->assertOk();
        $session = $first->getCookie((string) config('session.cookie'));
        $this->assertNotNull($session, 'দোকানের পাতা সেশন খোলেনি');
        $this->withHeader('User-Agent', 'Mozilla/5.0 Test')->withCookie((string) config('session.cookie'), (string) $session->getValue())->get($page)->assertOk();
        $this->withHeader('User-Agent', 'Googlebot/2.1')->get($page)->assertOk();

        $rows = DB::table('commerce_visits')->where('storefront_id', $this->shop->id)->get();
        $this->assertCount(1, $rows);
        $this->assertSame(2, (int) $rows[0]->views);
        // ⛔ IP/ফোন নয় — কেবল ৪০ অক্ষরের ছাপ
        $this->assertSame(40, strlen((string) $rows[0]->visitor));
        $this->assertSame(1, app(ShopReports::class)->live((int) $this->shop->id)['now']);

        DB::table('commerce_visits')->update(['last_seen_at' => now()->subMinutes(ShopReports::LIVE_MINUTES + 1)]);
        $this->assertSame(0, app(ShopReports::class)->live((int) $this->shop->id)['now']);

        DB::table('commerce_visits')->update(['day' => today()->subDays(ShopReports::KEEP_DAYS + 1)->toDateString()]);
        $this->artisan('commerce:visits-prune')->assertSuccessful();
        $this->assertSame(0, DB::table('commerce_visits')->count());
    }

    private function order(int $qty): OnlineOrder
    {
        return app(OnlineOrders::class)->place($this->shop, [
            'customer_id' => (int) $this->buyer->id, 'fulfilment' => 'pickup', 'pay_mode' => 'cod', 'pickup_branch_id' => (int) $this->shop->branch_id,
        ], [['product_id' => $this->tea->id, 'qty' => (string) $qty]]);
    }
}
