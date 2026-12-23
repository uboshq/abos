<?php

declare(strict_types=1);

namespace Tests\Feature\Modules\Commerce;

use App\Core\Security\PublicAddress;
use App\Core\Services\SettingsService;
use App\Core\Support\CompanyContext;
use App\Models\Branch;
use App\Models\Company;
use App\Models\User;
use App\Modules\Commerce\Models\MarketplaceLink;
use App\Modules\Commerce\Models\MarketplaceOrder;
use App\Modules\Commerce\Models\OnlineOrder;
use App\Modules\Commerce\Models\Storefront;
use App\Modules\Commerce\Models\StorefrontProduct;
use App\Modules\Commerce\Services\Marketplaces;
use App\Modules\Commerce\Support\StorefrontStatus;
use App\Modules\Customer\Models\Customer;
use App\Modules\Inventory\Models\Product;
use App\Modules\Inventory\Models\Warehouse;
use App\Modules\MasterData\Models\PriceList;
use App\Modules\Sales\Models\PriceListItem;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request as SentRequest;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;
use Tests\Concerns\HasBranchCustomers;
use Tests\TestCase;

/**
 * ⭐ D6ঘ (28 Dec 2026) — Daraz/Shopify/WooCommerce:
 *    সই মেলা webhook-এর অর্ডার বসে জোড়ার দোকানে, জোড়ার গ্রাহকে, একই নম্বর একবারই; সই না মিললে কিছুই নয়;
 *    অচেনা SKU-তে বসে না, "কেন"-সহ সারি থাকে; মজুদ আর দাম বাইরে যায় দোকানের তাক থেকে; চাবি JSON-এ নয়।
 */
final class AnOutsideShopOrderLandsOnceAndStockGoesBackOutTest extends TestCase
{
    use HasBranchCustomers;
    use RefreshDatabase;

    private Storefront $shop;

    private Product $tea;

    private Customer $market;

    private MarketplaceLink $link;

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

        $warehouse = Warehouse::query()->where('code', 'WH-MMS')->firstOrFail();
        $this->tea = Product::query()->where('name_en', 'Premium Tea 250gm')->firstOrFail();
        $list = PriceList::query()->create(['code' => 'TMKT', 'name_en' => 'Shopify', 'is_active' => true]);
        PriceListItem::query()->create(['price_list_id' => $list->id, 'product_id' => $this->tea->id, 'price' => '180', 'valid_from' => now()->subDay()->toDateString()]);
        $this->shop = Storefront::query()->create(['code' => 'SHPF', 'name_en' => 'Shopify shop', 'branch_id' => $branch->id, 'price_list_id' => $list->id,
            'status' => StorefrontStatus::LIVE, 'default_locale' => 'en', 'currency' => 'BDT']);
        $this->shop->warehouses()->create(['company_id' => $company->id, 'warehouse_id' => $warehouse->id]);
        StorefrontProduct::query()->create(['storefront_id' => $this->shop->id, 'product_id' => $this->tea->id, 'published' => true]);

        $this->market = $this->branchCustomers((int) $branch->id, 1)[0];
        $this->market->forceFill(['credit_limit' => '1000000000'])->save();

        $this->link = MarketplaceLink::query()->create(['company_id' => $company->id, 'storefront_id' => $this->shop->id, 'customer_id' => $this->market->id,
            'kind' => 'shopify', 'name' => 'Our Shopify', 'hook_token' => Str::random(40), 'is_active' => true, 'push_stock' => true,
            'credentials' => ['shop_domain' => 'ours.myshopify.com', 'admin_token' => 'SHP-SECRET', 'webhook_secret' => 'whsec', 'location_id' => '77']]);
    }

    public function test_a_signed_order_lands_once_in_the_links_shop_and_customer(): void
    {
        $body = json_encode(['id' => 5550001, 'line_items' => [['sku' => $this->tea->code, 'quantity' => 2]],
            'shipping_address' => ['name' => 'Outside Buyer', 'phone' => '01719800001', 'address1' => 'Road 1', 'city' => 'Dhaka']]);

        // ⛔ ভুল সই — কিছুই নয়
        $this->call('POST', route('api.commerce.marketplace.hook', $this->link->hook_token), [], [], [],
            ['CONTENT_TYPE' => 'application/json', 'HTTP_X_SHOPIFY_HMAC_SHA256' => 'bad'], $body)->assertStatus(401);
        $this->assertSame(0, MarketplaceOrder::query()->count());

        foreach ([1, 2] as $_) {
            $this->call('POST', route('api.commerce.marketplace.hook', $this->link->hook_token), [], [], [],
                ['CONTENT_TYPE' => 'application/json', 'HTTP_X_SHOPIFY_HMAC_SHA256' => $this->sign($body)], $body)->assertOk();
        }

        $row = MarketplaceOrder::query()->sole();
        $this->assertSame(MarketplaceOrder::IMPORTED, $row->status, (string) $row->reason);
        $order = OnlineOrder::query()->sole();
        $this->assertSame('marketplace', $order->channel);
        $this->assertSame('shopify', $order->source);
        $this->assertSame((int) $this->market->id, (int) $order->customer_id, 'বিল জোড়ার গ্রাহকে');
        $this->assertSame((int) $this->shop->id, (int) $order->storefront_id);
        $this->assertSame(0, bccomp('180', (string) $order->salesOrder->lines()->firstOrFail()->rate, 2), 'দাম জোড়ার দোকানের তাকের');
        $this->assertStringNotContainsString('SHP-SECRET', json_encode($this->link->fresh()->toArray()));
    }

    public function test_an_unknown_sku_is_kept_with_its_reason_and_places_nothing(): void
    {
        $row = app(Marketplaces::class)->import($this->link, 'X1', [['sku' => 'NO-SUCH', 'qty' => '1']], ['name' => 'A']);

        $this->assertSame(MarketplaceOrder::REFUSED, $row->status);
        $this->assertStringContainsString('NO-SUCH', (string) $row->reason);
        $this->assertSame(0, OnlineOrder::query()->count());

        $this->actingAs(User::query()->where('email', 'owner@abos.test')->firstOrFail())
            ->get(route('commerce.marketplace.index'))->assertOk()->assertSee('NO-SUCH')->assertDontSee('SHP-SECRET')->assertDontSee('whsec');
    }

    protected function tearDown(): void
    {
        PublicAddress::$resolver = null;

        parent::tearDown();
    }

    public function test_stock_and_price_go_out_from_the_shelf_to_woocommerce(): void
    {
        // ⓘ পরীক্ষায় DNS নেই — দোকানের নাম সাধারণ ইন্টারনেটের একটা IP ([[PublicAddress]])
        PublicAddress::$resolver = fn (string $host): array => ['93.184.216.34'];
        $this->link->forceFill(['kind' => 'woocommerce', 'credentials' => ['base_url' => 'https://shop.example.com', 'consumer_key' => 'ck',
            'consumer_secret' => 'cs', 'webhook_secret' => 'w']])->save();
        Http::fake([
            'shop.example.com/wp-json/wc/v3/products?*' => Http::response([['id' => 42]], 200),
            'shop.example.com/wp-json/wc/v3/products/42' => Http::response(['id' => 42], 200),
        ]);

        $this->assertSame(1, app(Marketplaces::class)->pushStock($this->link->fresh()->load('storefront')));
        Http::assertSent(fn (SentRequest $r) => $r->method() === 'PUT' && str_ends_with($r->url(), '/products/42')
            && $r['regular_price'] === '180.00' && is_int($r['stock_quantity']));
        $this->assertNotNull($this->link->fresh()->last_push_at);
    }

    /** ⛔ নিরাপত্তা-নিরীক্ষা, ২৩ ডিসেম্বর ২০২৬ (SSRF): দোকানের নাম ভেতরের IP-তে গেলে আমাদের সার্ভার সেটা ডাকে না */
    public function test_a_woocommerce_address_inside_a_private_network_is_never_called(): void
    {
        $this->link->forceFill(['kind' => 'woocommerce', 'credentials' => ['base_url' => 'https://shop.example.com', 'consumer_key' => 'ck',
            'consumer_secret' => 'cs', 'webhook_secret' => 'w']])->save();
        PublicAddress::$resolver = fn (string $host): array => ['10.0.0.5'];
        Http::fake();

        try {
            app(Marketplaces::class)->pushStock($this->link->fresh()->load('storefront'));
            $this->fail('⛔ ভেতরের ঠিকানায় মজুদ পাঠানো হলো।');
        } catch (\RuntimeException $e) {
            $this->assertStringContainsString('public internet', $e->getMessage());
        }
        Http::assertNothingSent();
    }

    public function test_the_daraz_signature_follows_its_rule(): void
    {
        $sign = Marketplaces::darazSign('/orders/get', ['b' => '2', 'a' => '1', 'sign' => 'x'], 'secret');
        $this->assertSame(strtoupper(hash_hmac('sha256', '/orders/geta1b2', 'secret')), $sign);
    }

    private function sign(string $body): string
    {
        return base64_encode(hash_hmac('sha256', $body, 'whsec', true));
    }
}
