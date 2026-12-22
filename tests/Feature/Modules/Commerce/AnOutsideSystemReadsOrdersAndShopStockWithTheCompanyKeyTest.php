<?php

declare(strict_types=1);

namespace Tests\Feature\Modules\Commerce;

use App\Core\Platform\Models\CompanyApiKey;
use App\Core\Services\SettingsService;
use App\Core\Support\CompanyContext;
use App\Models\Branch;
use App\Models\Company;
use App\Modules\Commerce\Models\OnlineOrder;
use App\Modules\Commerce\Models\Storefront;
use App\Modules\Commerce\Models\StorefrontProduct;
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
 * Commerce gap 62: an outside system reads online orders and shop stock with the company's own API key
 * (`commerce` scope), like the Shopify Admin API's orders and inventory levels.
 *
 * - The order looks the same as the webhook letter, plus its lines; no pay link token, no pickup code.
 * - A key without the `commerce` scope gets 403; another company's key sees none of these orders and not the shop.
 * - Stock is per shop, from the shop's own warehouses only.
 * - Commerce switched off for the company = 404.
 */
final class AnOutsideSystemReadsOrdersAndShopStockWithTheCompanyKeyTest extends TestCase
{
    use RefreshDatabase;

    private Company $company;

    private Storefront $shop;

    private Product $tea;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DemoSeeder::class);
        Queue::fake();
        config(['abos.platform.enabled' => true]);

        $this->company = Company::query()->where('code', 'TDEPOT')->firstOrFail();
        $branch = Branch::query()->where('company_id', $this->company->id)->where('code', 'MMS')->firstOrFail();
        CompanyContext::set($this->company->id, $branch->id);
        app(SettingsService::class)->set('commerce.enabled', true);
        // ⓘ নতুন ক্রেতার শুরুর বাকি-সীমা — ক্যাশ অন ডেলিভারি সীমায় মাপা হয় (নিয়ম ক, মালিক ১৭ ডিসেম্বর ২০২৬), শূন্য মানে শূন্য (১ অক্টোবর),
        //    নতুন ক্রেতা সীমা পান কেবল দোকানের সেটিং থেকে (CO, ২০ ডিসেম্বর; ডিফল্ট ০) — এই পরীক্ষা সীমা নিয়ে নয়, তাই যথেষ্ট সীমা
        app(SettingsService::class)->set('commerce.new_buyer_credit_limit', '100000');
        app(SettingsService::class)->set('sales.reserve_on_order', false);

        $this->tea = Product::query()->where('name_en', 'Premium Tea 250gm')->firstOrFail();
        $list = PriceList::query()->create(['code' => 'TWEBAPI', 'name_en' => 'Web', 'is_active' => true]);
        PriceListItem::query()->create(['price_list_id' => $list->id, 'product_id' => $this->tea->id, 'price' => '170', 'valid_from' => now()->subDay()->toDateString()]);
        $this->shop = Storefront::query()->create(['code' => 'WEBAPI', 'name_en' => 'Web API', 'branch_id' => $branch->id, 'price_list_id' => $list->id,
            'status' => StorefrontStatus::LIVE, 'default_locale' => 'en', 'currency' => 'BDT']);
        $this->shop->warehouses()->create(['company_id' => $this->company->id, 'warehouse_id' => Warehouse::query()->where('code', 'WH-MMS')->value('id')]);
        StorefrontProduct::query()->create(['storefront_id' => $this->shop->id, 'product_id' => $this->tea->id, 'published' => true]);

        $this->post(route('commerce.storefront.checkout', $this->shop->public_id), ['name' => 'Api Buyer', 'phone' => '01719600071', 'fulfilment' => 'pickup',
            'pay_mode' => 'cod', 'qty' => [$this->tea->id => '2']])->assertSessionHasNoErrors();
    }

    public function test_the_commerce_key_reads_the_orders_as_the_webhook_tells_them_with_lines_and_no_secrets(): void
    {
        $order = OnlineOrder::query()->firstOrFail();
        $as = $this->key(['commerce']);

        $list = $this->getJson(route('api.commerce.read.orders'), $as)->assertOk()
            ->assertHeader('X-Robots-Tag', 'noindex');
        $this->assertSame(1, $list->json('meta.total'));
        $this->assertSame((string) $order->public_id, $list->json('data.0.id'));
        $this->assertSame('WEBAPI', $list->json('data.0.shop'));
        $this->assertSame('placed', $list->json('data.0.status'));

        // The same shape as the webhook letter
        $expected = app(\App\Modules\Commerce\Services\Webhooks::class)->payload($order->fresh());
        foreach (array_keys($expected) as $field) {
            $this->assertArrayHasKey($field, $list->json('data.0'), "The read API lost the webhook field {$field}");
        }

        $one = $this->getJson(route('api.commerce.read.order', $order->public_id), $as)->assertOk();
        $this->assertSame((string) $this->tea->code, $one->json('data.lines.0.product'));
        $this->assertSame(2.0, (float) $one->json('data.lines.0.qty'));

        $body = (string) $one->getContent().(string) $list->getContent();
        foreach (['pay_token', 'pickup_code', (string) $order->fresh()->pay_token] as $secret) {
            if ($secret !== '') {
                $this->assertStringNotContainsString($secret, $body);
            }
        }

        // Filters: shop, status, updated_since; an unknown shop is empty, not an error
        $this->assertSame(1, $this->getJson(route('api.commerce.read.orders', ['shop' => $this->shop->public_id, 'status' => 'placed']), $as)->json('meta.total'));
        $this->assertSame(0, $this->getJson(route('api.commerce.read.orders', ['status' => 'cancelled']), $as)->json('meta.total'));
        $this->assertSame(0, $this->getJson(route('api.commerce.read.orders', ['updated_since' => now()->addDay()->toIso8601String()]), $as)->json('meta.total'));
        $this->assertSame(0, $this->getJson(route('api.commerce.read.orders', ['shop' => '00000000-0000-0000-0000-000000000000']), $as)->json('meta.total'));
        $this->getJson(route('api.commerce.read.orders', ['per_page' => 101]), $as)->assertStatus(422);
        $this->getJson(route('api.commerce.read.order', 'not-an-id'), $as)->assertNotFound();

        $shops = $this->getJson(route('api.commerce.read.shops'), $as)->assertOk();
        $this->assertContains((string) $this->shop->public_id, array_column((array) $shops->json('data'), 'id'));
    }

    public function test_stock_is_the_shops_own_and_a_read_only_key_or_another_companys_key_gets_nothing(): void
    {
        $as = $this->key(['commerce']);

        $stock = $this->getJson(route('api.commerce.read.stock', ['shop' => $this->shop->public_id]), $as)->assertOk();
        $this->assertSame((string) $this->shop->public_id, $stock->json('shop'));
        $this->assertSame((string) $this->tea->code, $stock->json('data.0.product'));
        $this->assertArrayHasKey('sellable', (array) $stock->json('data.0'));
        $this->assertArrayHasKey('state', (array) $stock->json('data.0'));
        $this->getJson(route('api.commerce.read.stock'), $as)->assertStatus(422);

        // A key without the commerce scope: 403
        $read = $this->key(['read']);
        $this->getJson(route('api.commerce.read.orders'), $read)->assertStatus(403);
        $this->getJson(route('api.commerce.read.stock', ['shop' => $this->shop->public_id]), $read)->assertStatus(403);

        // Another company's commerce key: none of these orders, not this shop
        $orderId = (string) OnlineOrder::query()->value('public_id');
        $other = Company::query()->create(['code' => 'APIOTH', 'name_en' => 'Other Traders']);
        [, $plain] = CompanyApiKey::issue((int) $other->id, 'Other', ['commerce'], null);
        CompanyContext::set($other->id);
        app(SettingsService::class)->set('commerce.enabled', true);
        // ⓘ নতুন ক্রেতার শুরুর বাকি-সীমা — ক্যাশ অন ডেলিভারি সীমায় মাপা হয় (নিয়ম ক, মালিক ১৭ ডিসেম্বর ২০২৬), শূন্য মানে শূন্য (১ অক্টোবর),
        //    নতুন ক্রেতা সীমা পান কেবল দোকানের সেটিং থেকে (CO, ২০ ডিসেম্বর; ডিফল্ট ০) — এই পরীক্ষা সীমা নিয়ে নয়, তাই যথেষ্ট সীমা
        app(SettingsService::class)->set('commerce.new_buyer_credit_limit', '100000');
        CompanyContext::set($this->company->id);
        $theirs = ['Authorization' => 'Bearer '.$plain];
        $this->assertSame(0, $this->getJson(route('api.commerce.read.orders'), $theirs)->assertOk()->json('meta.total'));
        $this->getJson(route('api.commerce.read.order', $orderId), $theirs)->assertNotFound();
        $this->getJson(route('api.commerce.read.stock', ['shop' => $this->shop->public_id]), $theirs)->assertNotFound();
        $this->assertNotContains((string) $this->shop->public_id, array_column((array) $this->getJson(route('api.commerce.read.shops'), $theirs)->json('data'), 'id'));
    }

    public function test_with_commerce_switched_off_the_api_is_not_there(): void
    {
        $as = $this->key(['commerce']);
        app(SettingsService::class)->set('commerce.enabled', false);

        $this->getJson(route('api.commerce.read.orders'), $as)->assertNotFound();
        $this->getJson(route('api.commerce.read.stock', ['shop' => $this->shop->public_id]), $as)->assertNotFound();
    }

    /**
     * @param  list<string>  $scopes
     * @return array<string, string>
     */
    private function key(array $scopes): array
    {
        [, $plain] = CompanyApiKey::issue((int) $this->company->id, 'Shop sync', $scopes, null);

        return ['Authorization' => 'Bearer '.$plain];
    }
}
