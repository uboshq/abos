<?php

declare(strict_types=1);

namespace Tests\Feature\Modules\Commerce;

use App\Core\Services\SettingsService;
use App\Core\Support\CompanyContext;
use App\Models\Branch;
use App\Models\Company;
use App\Models\SmsOutbox;
use App\Models\User;
use App\Modules\Commerce\Models\Storefront;
use App\Modules\Commerce\Models\StorefrontProduct;
use App\Modules\Commerce\Models\WishlistItem;
use App\Modules\Commerce\Services\OnlineOrders;
use App\Modules\Commerce\Services\Recommendations;
use App\Modules\Commerce\Support\StorefrontStatus;
use App\Modules\Customer\Models\Customer;
use App\Modules\Inventory\Models\Product;
use App\Modules\Inventory\Models\Warehouse;
use App\Modules\MasterData\Models\PriceList;
use App\Modules\Sales\Models\PriceListItem;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Tests\Concerns\HasBranchCustomers;
use Tests\TestCase;

/**
 * ⭐ D5ঝ (26 Dec 2026) — পছন্দের তালিকা আর সুপারিশ:
 *    লগইন করা ক্রেতা নিজের তালিকায় রাখেন/সরান, কেবল এই দোকানের প্রকাশিত পণ্য; পণ্য তাক থেকে সরে আবার এলে একবারই SMS;
 *    সুপারিশ দোকানের নিজের অর্ডার থেকে, বাতিল অর্ডার গোনা নয়, কেবল তাকের পণ্য।
 */
final class AWishIsKeptAndTheShopSuggestsFromItsOwnOrdersTest extends TestCase
{
    use HasBranchCustomers;
    use RefreshDatabase;

    private Storefront $shop;

    private Product $tea;

    private PriceListItem $price;

    private Customer $buyer;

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
        $list = PriceList::query()->create(['code' => 'TWEBW', 'name_en' => 'Web', 'is_active' => true]);
        $this->price = PriceListItem::query()->create(['price_list_id' => $list->id, 'product_id' => $this->tea->id, 'price' => '170', 'valid_from' => now()->subDay()->toDateString()]);
        $this->shop = Storefront::query()->create(['code' => 'WEBW', 'name_en' => 'Web Wish', 'branch_id' => $branch->id, 'price_list_id' => $list->id,
            'status' => StorefrontStatus::LIVE, 'default_locale' => 'en', 'currency' => 'BDT', 'show_sold_out' => true]);
        $this->shop->warehouses()->create(['company_id' => $company->id, 'warehouse_id' => $warehouse->id]);
        StorefrontProduct::query()->create(['storefront_id' => $this->shop->id, 'product_id' => $this->tea->id, 'published' => true]);

        $this->buyer = $this->branchCustomers((int) $branch->id, 1)[0];
        $this->buyer->forceFill(['phone' => '01719500001'])->save();
    }

    public function test_a_logged_in_buyer_keeps_and_drops_a_wish_only_for_this_shops_items(): void
    {
        // ⓘ লগইন ছাড়া — 403, কিছুই বসে না
        $this->post(route('commerce.account.wish', [$this->shop->public_id, $this->tea->id]))->assertForbidden();
        $this->assertSame(0, WishlistItem::query()->count());

        $this->logIn();
        $this->post(route('commerce.account.wish', [$this->shop->public_id, $this->tea->id]))->assertSessionHasNoErrors();
        $this->assertSame(1, WishlistItem::query()->where('customer_id', $this->buyer->id)->count());
        $this->get(route('commerce.account.show', $this->shop->public_id))->assertOk()->assertSee($this->tea->name_en);

        $this->post(route('commerce.account.wish', [$this->shop->public_id, $this->tea->id]))->assertSessionHasNoErrors();
        $this->assertSame(0, WishlistItem::query()->count(), 'দ্বিতীয় চাপে সরে');

        // ⛔ দোকানে নেই এমন পণ্য
        $other = Product::query()->whereKeyNot($this->tea->id)->orderBy('id')->firstOrFail();
        $this->post(route('commerce.account.wish', [$this->shop->public_id, $other->id]))->assertSessionHasErrors('wish');
        $this->assertSame(0, WishlistItem::query()->count());
    }

    public function test_back_on_the_shelf_is_told_once(): void
    {
        WishlistItem::query()->create(['company_id' => CompanyContext::id(), 'storefront_id' => $this->shop->id, 'customer_id' => $this->buyer->id,
            'product_id' => $this->tea->id]);

        $this->artisan('commerce:back-in-stock')->assertSuccessful();
        $this->assertSame(0, $this->sent(), 'তাকে আছে, সরেইনি — কিছু নয়');

        // ⓘ দাম সরল — তাকে বিক্রি নেই
        $this->price->delete();
        $this->artisan('commerce:back-in-stock')->assertSuccessful();
        $this->assertTrue(WishlistItem::query()->sole()->was_out);
        $this->assertSame(0, $this->sent());

        PriceListItem::query()->create(['price_list_id' => $this->shop->price_list_id, 'product_id' => $this->tea->id, 'price' => '165', 'valid_from' => now()->subDay()->toDateString()]);
        $this->artisan('commerce:back-in-stock')->assertSuccessful();
        $this->artisan('commerce:back-in-stock')->assertSuccessful();
        $this->assertSame(1, $this->sent(), 'একবারই');
        $this->assertFalse(WishlistItem::query()->sole()->was_out);
    }

    public function test_suggestions_come_from_this_shops_live_orders_and_only_the_shelf(): void
    {
        $this->assertSame([], app(Recommendations::class)->pick($this->shop, null, [$this->tea->id]), 'অর্ডার নেই — সুপারিশ নেই');

        $order = app(OnlineOrders::class)->place($this->shop, [
            'customer_id' => (int) $this->buyer->id, 'fulfilment' => 'pickup', 'pay_mode' => 'cod', 'pickup_branch_id' => (int) $this->shop->branch_id,
        ], [['product_id' => $this->tea->id, 'qty' => '2']]);
        cache()->flush();

        $this->assertSame([$this->tea->id => 'popular'], app(Recommendations::class)->pick($this->shop, null, [$this->tea->id]));
        $this->assertSame([], app(Recommendations::class)->pick($this->shop, null, [999999]), '⛔ তাকে না থাকলে সুপারিশ নয়');

        $this->actingAs(User::query()->where('email', 'owner@abos.test')->firstOrFail());
        app(OnlineOrders::class)->cancel($order->fresh(), 'test');
        cache()->flush();
        $this->assertSame([], app(Recommendations::class)->pick($this->shop, null, [$this->tea->id]), '⛔ বাতিল অর্ডার গোনা নয়');
    }

    private function sent(): int
    {
        return SmsOutbox::query()->where('source', 'commerce_wishlist')->count();
    }

    private function logIn(): void
    {
        $this->post(route('commerce.account.code', $this->shop->public_id), ['phone' => '01719500001'])->assertSessionHasNoErrors();
        $body = (string) SmsOutbox::query()->where('source', 'commerce_login')->latest('id')->value('body');
        $this->assertSame(1, preg_match('/\b(\d{6})\b/', $body, $m));
        $this->post(route('commerce.account.enter', $this->shop->public_id), ['phone' => '01719500001', 'code' => $m[1]])->assertRedirect();
    }
}
