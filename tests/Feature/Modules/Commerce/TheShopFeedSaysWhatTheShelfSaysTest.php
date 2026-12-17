<?php

declare(strict_types=1);

namespace Tests\Feature\Modules\Commerce;

use App\Core\Services\SettingsService;
use App\Core\Support\CompanyContext;
use App\Models\Branch;
use App\Models\Company;
use App\Models\User;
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
 * ⭐ D6খ (27 Dec 2026) — পণ্যের ফিড:
 *    চাবি ছাড়া বা ভুল চাবিতে 404; নতুন চাবি বানালে পুরনোটা বন্ধ; ফিডে কেবল প্রকাশিত আর দামওয়ালা পণ্য, দাম দোকানের তাকের;
 *    ছবির পথ কেবল প্রকাশিত পণ্যে; চাবি বানানো কর্মীর চাবিতে।
 */
final class TheShopFeedSaysWhatTheShelfSaysTest extends TestCase
{
    use RefreshDatabase;

    private Storefront $shop;

    private Product $tea;

    private Product $hidden;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DemoSeeder::class);

        $company = Company::query()->where('code', 'TDEPOT')->firstOrFail();
        $branch = Branch::query()->where('company_id', $company->id)->where('code', 'MMS')->firstOrFail();
        CompanyContext::set($company->id, $branch->id);
        app(SettingsService::class)->set('commerce.enabled', true);

        $warehouse = Warehouse::query()->where('code', 'WH-MMS')->firstOrFail();
        $this->tea = Product::query()->where('name_en', 'Premium Tea 250gm')->firstOrFail();
        $this->hidden = Product::query()->whereKeyNot($this->tea->id)->where('is_active', true)->orderBy('id')->firstOrFail();
        $list = PriceList::query()->create(['code' => 'TWEBF', 'name_en' => 'Web', 'is_active' => true]);
        foreach ([$this->tea, $this->hidden] as $p) {
            PriceListItem::query()->create(['price_list_id' => $list->id, 'product_id' => $p->id, 'price' => '170', 'valid_from' => now()->subDay()->toDateString()]);
        }
        $this->shop = Storefront::query()->create(['code' => 'WEBF', 'name_en' => 'Web Feed', 'branch_id' => $branch->id, 'price_list_id' => $list->id,
            'status' => StorefrontStatus::LIVE, 'default_locale' => 'en', 'currency' => 'BDT', 'show_sold_out' => true]);
        $this->shop->warehouses()->create(['company_id' => $company->id, 'warehouse_id' => $warehouse->id]);
        StorefrontProduct::query()->create(['storefront_id' => $this->shop->id, 'product_id' => $this->tea->id, 'published' => true]);
        StorefrontProduct::query()->create(['storefront_id' => $this->shop->id, 'product_id' => $this->hidden->id, 'published' => false]);
    }

    public function test_the_feed_opens_only_with_its_key_and_a_new_key_closes_the_old(): void
    {
        $this->get('/store/'.$this->shop->public_id.'/feed/'.str_repeat('a', 40).'.xml')->assertNotFound();

        $owner = User::query()->where('email', 'owner@abos.test')->firstOrFail();
        $this->actingAs($owner)->post(route('commerce.shop.feed_token', $this->shop))->assertSessionHasNoErrors();
        $old = (string) $this->shop->fresh()->feed_token;
        $this->assertSame(40, strlen($old));

        $xml = $this->get(route('commerce.storefront.feed', [$this->shop->public_id, $old]))->assertOk()
            ->assertHeader('Content-Type', 'application/xml; charset=UTF-8')->getContent();
        $this->assertStringContainsString('<g:id>'.$this->tea->code.'</g:id>', (string) $xml);
        $this->assertStringContainsString('<g:price>170.00 BDT</g:price>', (string) $xml);
        $this->assertMatchesRegularExpression('#<g:availability>(in_stock|out_of_stock)</g:availability>#', (string) $xml);
        $this->assertStringNotContainsString('<g:id>'.$this->hidden->code.'</g:id>', (string) $xml, '⛔ প্রকাশিত নয় — ফিডে নয়');
        $this->assertStringNotContainsString('feed_token', json_encode($this->shop->fresh()->toArray()), '⛔ চাবি JSON-এ নয়');

        $this->post(route('commerce.shop.feed_token', $this->shop))->assertSessionHasNoErrors();
        cache()->flush();
        $this->get(route('commerce.storefront.feed', [$this->shop->public_id, $old]))->assertNotFound();

        // ⛔ চাবি ছাড়া কর্মী নতুন চাবি বানাতে পারেন না
        $stranger = User::factory()->create();
        $stranger->companies()->attach(CompanyContext::id(), ['is_active' => true]);
        $this->actingAs($stranger)->post(route('commerce.shop.feed_token', $this->shop))->assertForbidden();
    }

    public function test_the_picture_path_opens_only_for_a_published_item_with_a_picture(): void
    {
        $this->get(route('commerce.storefront.image', [$this->shop->public_id, $this->hidden->id]))->assertNotFound();
        $this->tea->forceFill(['primary_image_id' => null])->save();
        $this->get(route('commerce.storefront.image', [$this->shop->public_id, $this->tea->id]))->assertNotFound();
    }
}
