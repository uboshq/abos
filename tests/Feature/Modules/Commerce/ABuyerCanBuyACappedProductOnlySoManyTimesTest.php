<?php

declare(strict_types=1);

namespace Tests\Feature\Modules\Commerce;

use App\Core\Services\SettingsService;
use App\Core\Support\CompanyContext;
use App\Models\Branch;
use App\Models\Company;
use App\Models\User;
use App\Modules\Commerce\Models\OnlineOrder;
use App\Modules\Commerce\Models\OnlineReturn;
use App\Modules\Commerce\Models\Storefront;
use App\Modules\Commerce\Models\StorefrontProduct;
use App\Modules\Commerce\Services\OnlineOrders;
use App\Modules\Commerce\Support\StorefrontStatus;
use App\Modules\Customer\Models\Customer;
use App\Modules\Inventory\Models\Product;
use App\Modules\Inventory\Models\Warehouse;
use App\Modules\MasterData\Models\PriceList;
use App\Modules\Sales\Models\PriceListItem;
use App\Modules\Sales\Models\SalesOrderLine;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/**
 * ⭐ গ্যাপ ৪৫ — দোকানের পণ্যে ক্রেতাপিছু মোট সীমা: আগের অর্ডার মিলিয়ে বেশি হলে চেকআউট ফেরে (চাবি qty.{পণ্য}),
 *    বাতিল অর্ডার গোনা হয় না, অন্য ক্রেতা আলাদা; দোকানের পাতায় ছোট লেখা; তালিকার ফর্ম রাখে আর উল্টো সীমা ফেরায়।
 */
final class ABuyerCanBuyACappedProductOnlySoManyTimesTest extends TestCase
{
    use RefreshDatabase;

    private Storefront $shop;

    private Product $tea;

    private StorefrontProduct $listing;

    protected function setUp(): void
    {
        parent::setUp();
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
        app(SettingsService::class)->set('commerce.online_credit_rule', 'never');
        Customer::query()->update(['credit_limit' => '1000000000']);

        $this->tea = Product::query()->where('name_en', 'Premium Tea 250gm')->firstOrFail();
        $list = PriceList::query()->create(['code' => 'TWEBPB', 'name_en' => 'Web', 'is_active' => true]);
        PriceListItem::query()->create(['price_list_id' => $list->id, 'product_id' => $this->tea->id, 'price' => '170', 'valid_from' => now()->subDay()->toDateString()]);
        $this->shop = Storefront::query()->create(['code' => 'WEBPB', 'name_en' => 'Web Caps', 'branch_id' => $branch->id, 'price_list_id' => $list->id,
            'status' => StorefrontStatus::LIVE, 'default_locale' => 'en', 'currency' => 'BDT']);
        $this->shop->warehouses()->create(['company_id' => $company->id, 'warehouse_id' => Warehouse::query()->where('code', 'WH-MMS')->value('id')]);
        $this->listing = StorefrontProduct::query()->create(['storefront_id' => $this->shop->id, 'product_id' => $this->tea->id, 'published' => true]);
    }

    public function test_earlier_orders_count_and_cancelled_ones_do_not(): void
    {
        $this->listing->forceFill(['max_per_buyer' => '3'])->save();

        $this->get(route('commerce.storefront.show', $this->shop->public_id))->assertOk()
            ->assertSee('data-per-buyer', false)->assertSee(__('commerce::limits.hint.each', ['each' => '3']));

        $this->checkout('01719450001', '2')->assertSessionHasNoErrors();
        $this->checkout('01719450001', '2')->assertSessionHasErrors('qty.'.$this->tea->id);
        $this->assertSame(1, OnlineOrder::query()->count(), 'সীমার বেশি — অর্ডার বসে না');

        // ⓘ যা বাকি আছে ততটা চলে
        $this->checkout('01719450001', '1')->assertSessionHasNoErrors();
        $this->assertSame(2, OnlineOrder::query()->count());

        // ⓘ অন্য ক্রেতা নিজের হিসাবে
        $this->checkout('01719450002', '3')->assertSessionHasNoErrors();

        // ⓘ বাতিল অর্ডারের পরিমাণ আবার খোলে
        $this->actingAs(User::query()->where('email', 'owner@abos.test')->firstOrFail());
        $first = OnlineOrder::query()->orderBy('id')->firstOrFail();
        app(OnlineOrders::class)->cancel($first, 'test');
        auth()->logout();
        $this->checkout('01719450001', '2')->assertSessionHasNoErrors();
        $this->assertSame(4, OnlineOrder::query()->count());
    }

    /** ⓘ রিভিউ (abos-64) — নিট পরিমাণ: ফেরানো সারি আর মেনে নেওয়া ফেরত বাদ, কেবল চাওয়া ফেরত নয় */
    public function test_rejected_lines_and_accepted_returns_free_the_cap(): void
    {
        $this->listing->forceFill(['max_per_buyer' => '3'])->save();

        $this->checkout('01719450011', '3')->assertSessionHasNoErrors();
        $this->checkout('01719450011', '1')->assertSessionHasErrors('qty.'.$this->tea->id);

        $first = OnlineOrder::query()->orderBy('id')->firstOrFail();
        SalesOrderLine::query()->where('sales_order_id', $first->sales_order_id)->where('product_id', $this->tea->id)->update(['rejected_qty' => '1']);
        $this->checkout('01719450011', '1')->assertSessionHasNoErrors();
        $this->checkout('01719450011', '1')->assertSessionHasErrors('qty.'.$this->tea->id);

        $back = fn (string $status) => OnlineReturn::query()->create(['company_id' => $first->company_id, 'online_order_id' => $first->id, 'status' => $status,
            'lines' => [['product_id' => (int) $this->tea->id, 'qty' => '1']], 'reason' => 'Damaged']);
        $back(OnlineReturn::REQUESTED);
        $this->checkout('01719450011', '1')->assertSessionHasErrors('qty.'.$this->tea->id);

        $back(OnlineReturn::APPROVED);
        $this->checkout('01719450011', '1')->assertSessionHasNoErrors();
        $this->assertSame(3, OnlineOrder::query()->count());
    }

    public function test_no_cap_means_the_old_way(): void
    {
        $this->checkout('01719450003', '4')->assertSessionHasNoErrors();
        $this->checkout('01719450003', '4')->assertSessionHasNoErrors();
        $this->assertSame(2, OnlineOrder::query()->count());
        $this->get(route('commerce.storefront.show', $this->shop->public_id))->assertOk()->assertDontSee('data-per-buyer', false);
    }

    public function test_the_listing_form_keeps_the_cap_and_refuses_one_below_the_min(): void
    {
        $this->actingAs(User::query()->where('email', 'owner@abos.test')->firstOrFail());
        $url = route('commerce.listing.limits', $this->listing);

        $this->put($url, ['min_qty' => '2', 'max_per_buyer' => '1'])->assertSessionHasErrors('max_per_buyer');
        $this->put($url, ['max_per_buyer' => '0'])->assertSessionHasErrors('max_per_buyer');
        $this->put($url, ['min_qty' => '', 'max_qty' => '', 'max_per_buyer' => '6'])->assertSessionHasNoErrors();
        $this->assertSame(0, bccomp('6', (string) $this->listing->fresh()->max_per_buyer, 4));

        $this->put($url, ['max_per_buyer' => ''])->assertSessionHasNoErrors();
        $this->assertNull($this->listing->fresh()->max_per_buyer);
    }

    private function checkout(string $phone, string $qty): TestResponse
    {
        /*
         * ⓘ চেকআউটের গতির সীমা ফোনপ্রতি ৩/মিনিট (commerce-checkout) — একই ফোনের চতুর্থ চেষ্টা 429 পেত, সেশনে ভুল নেই বলে "ঠিক আছে"
         *   মনে হত অথচ অর্ডার বসত না (rt22b: 3≠4)। মানুষ এক সেকেন্ডে চারবার কেনে না — প্রতিবার ২১ সেকেন্ড পরে; সীমা নিজে বহাল।
         */
        $this->travel(21)->seconds();

        return $this->post(route('commerce.storefront.checkout', $this->shop->public_id), [
            'name' => 'Cap Buyer', 'phone' => $phone, 'fulfilment' => 'pickup', 'pay_mode' => 'cod', 'qty' => [$this->tea->id => $qty],
        ]);
    }
}
