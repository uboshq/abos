<?php

declare(strict_types=1);

namespace Tests\Feature\Modules\Commerce;

use App\Core\Services\SettingsService;
use App\Core\Support\CompanyContext;
use App\Models\Branch;
use App\Models\Company;
use App\Models\User;
use App\Modules\Commerce\Models\PageRedirect;
use App\Modules\Commerce\Models\ProductPage;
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
 * ⭐ E1 (31 Dec 2026) — পণ্যের নিজের পাতা `/store/{shop}/p/{slug}`:
 *    সার্চের শিরোনাম/বিবরণ/canonical/JSON-LD; ঠিকানা বদলালে পুরনোটা 301 (শিকল নয়); অপ্রকাশিত পণ্যে 404;
 *    sitemap.xml-এ দোকান আর পাতা, noindex দোকানে 404।
 */
final class AProductPageHasItsOwnAddressAndAnOldOneStillLandsTest extends TestCase
{
    use RefreshDatabase;

    private Storefront $shop;

    private Product $tea;

    private User $owner;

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
        $list = PriceList::query()->create(['code' => 'TWEBP', 'name_en' => 'Web', 'is_active' => true]);
        PriceListItem::query()->create(['price_list_id' => $list->id, 'product_id' => $this->tea->id, 'price' => '170', 'valid_from' => now()->subDay()->toDateString()]);
        $this->shop = Storefront::query()->create(['code' => 'WEBP', 'name_en' => 'Web Page', 'branch_id' => $branch->id, 'price_list_id' => $list->id,
            // ⓘ চালু দোকান সার্চে খোলা — আসল পথে চালু করলে noindex নামে ([[Storefronts::goLive()]]); ঘরের ডিফল্ট true (খসড়া গুগলে নয়), হাতে বানানো দোকান তা পেত (rt22b)
            'status' => StorefrontStatus::LIVE, 'noindex' => false, 'default_locale' => 'en', 'currency' => 'BDT']);
        $this->shop->warehouses()->create(['company_id' => $company->id, 'warehouse_id' => $warehouse->id]);
        StorefrontProduct::query()->create(['storefront_id' => $this->shop->id, 'product_id' => $this->tea->id, 'published' => true]);
        $this->owner = User::query()->where('email', 'owner@abos.test')->firstOrFail();
    }

    public function test_the_page_opens_with_search_facts_and_the_shop_links_to_it(): void
    {
        $this->savePage('premium-tea');

        $page = $this->get(route('commerce.storefront.product', [$this->shop->public_id, 'premium-tea']))->assertOk();
        $page->assertSee('<title>Best tea in Dhaka', false)
            ->assertSee('<meta name="description" content="Strong morning tea">', false)
            ->assertSee('rel="canonical" href="'.route('commerce.storefront.product', [$this->shop->public_id, 'premium-tea']).'"', false)
            ->assertSee('"@type":"Product"', false)
            ->assertSee('"price":"170.00"', false)
            ->assertSee('Leaf from Sylhet');

        $this->get(route('commerce.storefront.show', $this->shop->public_id))->assertOk()
            ->assertSee(route('commerce.storefront.product', [$this->shop->public_id, 'premium-tea']), false);
    }

    /** Gap 83: link previews — OpenGraph and Twitter card on the product page and the shop page */
    public function test_link_previews_carry_the_products_own_title_text_and_price(): void
    {
        $this->savePage('premium-tea');
        $url = route('commerce.storefront.product', [$this->shop->public_id, 'premium-tea']);

        $this->get($url)->assertOk()
            ->assertSee('<meta property="og:type" content="product">', false)
            ->assertSee('<meta property="og:title" content="Premium Tea">', false)
            ->assertSee('<meta property="og:description" content="Strong morning tea">', false)
            ->assertSee('<meta property="og:url" content="'.$url.'">', false)
            ->assertSee('<meta property="product:price:amount" content="170.00">', false)
            ->assertSee('<meta name="twitter:card"', false);

        $this->get(route('commerce.storefront.show', $this->shop->public_id))->assertOk()
            ->assertSee('<meta property="og:type" content="website">', false)
            ->assertSee('<meta property="og:title" content="'.e($this->shop->name()).'">', false);
    }

    public function test_a_changed_address_sends_every_old_one_straight_to_the_new_one(): void
    {
        $this->savePage('premium-tea');
        $this->savePage('sylhet-tea');
        $this->savePage('sylhet-tea-250');

        foreach (['premium-tea', 'sylhet-tea'] as $old) {
            $this->get(route('commerce.storefront.product', [$this->shop->public_id, $old]))
                ->assertStatus(301)->assertRedirect(route('commerce.storefront.product', [$this->shop->public_id, 'sylhet-tea-250']));
        }

        $this->assertSame(2, PageRedirect::query()->count());
        $this->assertSame(1, PageRedirect::query()->where('from_slug', 'premium-tea')->value('hits'));

        // ⓘ ফিরে পুরনো ঠিকানায় — সেটা আর পাঠায় না (নিজেকেই পাঠাত)
        $this->savePage('premium-tea');
        $this->get(route('commerce.storefront.product', [$this->shop->public_id, 'premium-tea']))->assertOk();
        $this->assertFalse(PageRedirect::query()->where('from_slug', 'premium-tea')->exists());
    }

    public function test_an_unpublished_product_or_an_unknown_address_is_not_found(): void
    {
        $this->savePage('premium-tea');
        $this->get(route('commerce.storefront.product', [$this->shop->public_id, 'no-such-tea']))->assertNotFound();

        StorefrontProduct::query()->where('product_id', $this->tea->id)->update(['published' => false]);
        $this->get(route('commerce.storefront.product', [$this->shop->public_id, 'premium-tea']))->assertNotFound();
    }

    public function test_the_sitemap_lists_the_shop_and_its_pages_unless_the_shop_hides_from_search(): void
    {
        $this->savePage('premium-tea');

        $xml = $this->get(route('commerce.storefront.sitemap', $this->shop->public_id))->assertOk()
            ->assertHeader('Content-Type', 'application/xml; charset=UTF-8')->getContent();
        $this->assertStringContainsString('<loc>'.route('commerce.storefront.show', $this->shop->public_id).'</loc>', (string) $xml);
        $this->assertStringContainsString('<loc>'.route('commerce.storefront.product', [$this->shop->public_id, 'premium-tea']).'</loc>', (string) $xml);

        $this->shop->forceFill(['noindex' => true])->save();
        $this->get(route('commerce.storefront.sitemap', $this->shop->public_id))->assertNotFound();
    }

    private function savePage(string $slug): void
    {
        $this->actingAs($this->owner)->put(route('commerce.listing.page.update', $this->tea), [
            'slug' => $slug, 'title_en' => 'Premium Tea', 'description_en' => 'Leaf from Sylhet',
            'seo_title' => 'Best tea in Dhaka', 'seo_description' => 'Strong morning tea',
        ])->assertSessionHasNoErrors();
        auth()->logout();
        $this->assertSame($slug, ProductPage::query()->where('product_id', $this->tea->id)->value('slug'));
    }
}
