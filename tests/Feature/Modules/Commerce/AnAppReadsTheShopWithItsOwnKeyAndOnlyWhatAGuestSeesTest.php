<?php

declare(strict_types=1);

namespace Tests\Feature\Modules\Commerce;

use App\Core\Services\SettingsService;
use App\Core\Support\CompanyContext;
use App\Models\Branch;
use App\Models\Company;
use App\Models\User;
use App\Modules\Commerce\Models\ContentPage;
use App\Modules\Commerce\Models\Storefront;
use App\Modules\Commerce\Models\StorefrontProduct;
use App\Modules\Commerce\Support\StorefrontStatus;
use App\Modules\Inventory\Models\Product;
use App\Modules\Inventory\Models\Warehouse;
use App\Modules\MasterData\Models\PriceList;
use App\Modules\Sales\Models\PriceListItem;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * ⭐ গ্যাপ ৬ — হেডলেস দোকান: অ্যাপ দোকানের নিজের চাবিতে শুধু-পড়ার JSON পায়।
 * ⛔ চাবি না থাকলে API বন্ধ (404), ভুল বা পুরনো চাবিতে 401; চাবি খাতায় সরাসরি নেই;
 *    দেখায় কেবল অতিথি যা দেখেন — প্রকাশিত পণ্য, দোকানের দাম (পাইকারি নয়), মজুদের সংখ্যা নয়; লেখা কিছুই নয়।
 */
final class AnAppReadsTheShopWithItsOwnKeyAndOnlyWhatAGuestSeesTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_app_reads_only_with_the_current_key_and_only_the_guest_shelf(): void
    {
        $this->seed(DemoSeeder::class);
        $company = Company::query()->where('code', 'TDEPOT')->firstOrFail();
        $branch = Branch::query()->where('company_id', $company->id)->where('code', 'MMS')->firstOrFail();
        CompanyContext::set($company->id, $branch->id);
        app(SettingsService::class)->set('commerce.enabled', true);

        $tea = Product::query()->where('name_en', 'Premium Tea 250gm')->firstOrFail();
        $biscuit = Product::query()->where('name_en', 'Cosmos Biscuit 40gm')->firstOrFail();
        $list = PriceList::query()->create(['code' => 'TWEBAPI', 'name_en' => 'Web', 'is_active' => true]);
        $trade = PriceList::query()->create(['code' => 'TTRADEAPI', 'name_en' => 'Trade', 'is_active' => true]);
        foreach ([$tea, $biscuit] as $p) {
            PriceListItem::query()->create(['price_list_id' => $list->id, 'product_id' => $p->id, 'price' => '170', 'valid_from' => now()->subDay()->toDateString()]);
            PriceListItem::query()->create(['price_list_id' => $trade->id, 'product_id' => $p->id, 'price' => '150', 'valid_from' => now()->subDay()->toDateString()]);
        }
        $shop = Storefront::query()->create(['code' => 'WEBAPI', 'name_en' => 'Web API', 'branch_id' => $branch->id, 'price_list_id' => $list->id,
            'status' => StorefrontStatus::LIVE, 'default_locale' => 'en', 'currency' => 'BDT', 'trade_open' => true, 'trade_price_list_id' => $trade->id]);
        $shop->warehouses()->create(['company_id' => $company->id, 'warehouse_id' => Warehouse::query()->where('code', 'WH-MMS')->value('id')]);
        StorefrontProduct::query()->create(['storefront_id' => $shop->id, 'product_id' => $tea->id, 'published' => true]);
        // ⓘ বিস্কুট দোকানে তোলা কিন্তু লুকানো
        StorefrontProduct::query()->create(['storefront_id' => $shop->id, 'product_id' => $biscuit->id, 'published' => false]);
        ContentPage::query()->create(['company_id' => $company->id, 'storefront_id' => $shop->id, 'slug' => 'about-us', 'title_en' => 'About us',
            'body_en' => "**Fresh** tea.\n\n<script>alert(1)</script>", 'products' => [(int) $tea->id], 'is_published' => true]);

        $products = route('api.commerce.storefront.products', $shop->public_id);

        // ⛔ চাবি নেই — API বন্ধ
        $this->getJson($products)->assertNotFound();

        $owner = User::query()->where('email', 'owner@abos.test')->firstOrFail();
        $this->actingAs($owner)->put(route('commerce.listing.page.update', $tea), ['slug' => 'premium-tea', 'title_en' => 'Premium Tea'])->assertSessionHasNoErrors();
        $this->post(route('commerce.shop.api_key', $shop))->assertSessionHasNoErrors();
        $key = (string) session('api_key');
        $this->assertStringStartsWith('sfk_', $key);
        $shop->refresh();
        $this->assertSame(hash('sha256', $key), $shop->api_key_hash, '⛔ চাবি সরাসরি খাতায় নেই, কেবল sha256');
        $this->assertSame(substr($key, -4), $shop->api_key_hint);
        auth()->logout();

        // ⛔ চাবি ছাড়া বা ভুল চাবিতে 401
        $this->getJson($products)->assertUnauthorized();
        $this->getJson($products, ['X-Storefront-Key' => 'sfk_wrong'])->assertUnauthorized();

        $res = $this->getJson($products, ['X-Storefront-Key' => $key])->assertOk()->assertJsonPath('meta.total', 1);
        $item = $res->json('data.0');
        $this->assertSame($tea->code, $item['code']);
        $this->assertSame(0, bccomp('170', (string) $item['price'], 2), '⛔ অতিথির দাম — পাইকারি নয়');
        $this->assertTrue($item['available']);
        $this->assertSame('premium-tea', $item['slug']);
        foreach (['qty', 'stock', 'sellable', 'cost', 'rate'] as $secret) {
            $this->assertArrayNotHasKey($secret, $item, "⛔ {$secret} API-তে গেল");
        }
        $this->assertStringNotContainsString($biscuit->code, (string) $res->getContent(), '⛔ লুকানো পণ্য API-তে');

        // ⓘ Bearer-এও চলে; একটা পণ্য, দোকানের তথ্য, পাতা
        $this->getJson(route('api.commerce.storefront.product', [$shop->public_id, 'premium-tea']), ['Authorization' => 'Bearer '.$key])
            ->assertOk()->assertJsonPath('data.code', $tea->code);
        $this->getJson(route('api.commerce.storefront.product', [$shop->public_id, 'no-such-thing']), ['X-Storefront-Key' => $key])->assertNotFound();
        $this->getJson(route('api.commerce.storefront.shop', $shop->public_id), ['X-Storefront-Key' => $key])
            ->assertOk()->assertJsonPath('currency', 'BDT')->assertJsonPath('pages.0.slug', 'about-us');
        $page = $this->getJson(route('api.commerce.storefront.page', [$shop->public_id, 'about-us']), ['X-Storefront-Key' => $key])
            ->assertOk()->assertJsonPath('data.products.0.code', $tea->code);
        $this->assertStringContainsString('<strong>Fresh</strong>', (string) $page->json('data.html_en'));
        $this->assertStringNotContainsString('<script', (string) $page->json('data.html_en'));

        // ⛔ লেখা নেই — কেবল GET
        $this->postJson($products, [], ['X-Storefront-Key' => $key])->assertStatus(405);

        // ⭐ গ্যাপ ৩৮-এর রিভিউ — কেবল নিজের ক্রেতার দোকানে হেডলেস API-ও বন্ধ (চাবি ব্রাউজারে থাকলেও তালিকা আর দাম বাইরে যায় না)
        $shop->update(['buyers_only' => true]);
        $this->getJson($products, ['X-Storefront-Key' => $key])->assertNotFound();
        $shop->update(['buyers_only' => false]);
        $this->getJson($products, ['X-Storefront-Key' => $key])->assertOk();

        // ⛔ নতুন চাবি দিলে পুরনোটা বন্ধ; API বন্ধ করলে সব বন্ধ
        $this->actingAs($owner)->post(route('commerce.shop.api_key', $shop))->assertSessionHasNoErrors();
        $newKey = (string) session('api_key');
        auth()->logout();
        $this->getJson($products, ['X-Storefront-Key' => $key])->assertUnauthorized();
        $this->getJson($products, ['X-Storefront-Key' => $newKey])->assertOk();

        $this->actingAs($owner)->delete(route('commerce.shop.api_key_off', $shop))->assertSessionHasNoErrors();
        auth()->logout();
        $this->getJson($products, ['X-Storefront-Key' => $newKey])->assertNotFound();
    }

    public function test_without_the_shop_key_staff_cannot_make_one(): void
    {
        $this->seed(DemoSeeder::class);
        $company = Company::query()->where('code', 'TDEPOT')->firstOrFail();
        CompanyContext::set($company->id, $company->defaultBranch()?->id);
        app(SettingsService::class)->set('commerce.enabled', true);
        $shop = Storefront::query()->create(['code' => 'WEBAPI2', 'name_en' => 'Web', 'branch_id' => CompanyContext::branchId(),
            'status' => StorefrontStatus::DRAFT, 'default_locale' => 'en', 'currency' => 'BDT']);

        $stranger = User::factory()->create();
        $stranger->companies()->attach($company->id, ['is_active' => true]);
        $this->actingAs($stranger)->post(route('commerce.shop.api_key', $shop))->assertForbidden();
        $this->assertNull($shop->fresh()?->api_key_hash);
    }
}
