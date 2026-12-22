<?php

declare(strict_types=1);

namespace Tests\Feature\Modules\Commerce;

use App\Core\Services\DataScope;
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
 * ⭐ দোকানের নিজের পাতা (ছোট CMS): কর্মী Markdown-এ লেখেন, কয়েকটা প্রকাশিত পণ্য সাজান; প্রকাশ না হলে 404;
 *    ⛔ লেখকের HTML/স্ক্রিপ্ট আর javascript: লিংক পাতায় যায় না; পাদটীকায় লিংক, sitemap-এ ঠিকানা; অন্য শাখার দোকানের পাতায় হাত নেই।
 */
final class AShopPageIsWrittenInMarkdownAndShowsItsProductsTest extends TestCase
{
    use RefreshDatabase;

    private Storefront $shop;

    private Product $tea;

    private User $owner;

    private Company $company;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DemoSeeder::class);
        $this->company = Company::query()->where('code', 'TDEPOT')->firstOrFail();
        $branch = Branch::query()->where('company_id', $this->company->id)->where('code', 'MMS')->firstOrFail();
        CompanyContext::set($this->company->id, $branch->id);
        app(SettingsService::class)->set('commerce.enabled', true);

        $this->tea = Product::query()->where('name_en', 'Premium Tea 250gm')->firstOrFail();
        $list = \App\Modules\Commerce\Support\ShopPriceLists::webOnly(PriceList::query()->create(['code' => 'TWEBCMS', 'name_en' => 'Web', 'is_active' => true]));
        PriceListItem::query()->create(['price_list_id' => $list->id, 'product_id' => $this->tea->id, 'price' => '170', 'valid_from' => now()->subDay()->toDateString()]);
        $this->shop = Storefront::query()->create(['code' => 'WEBCMS', 'name_en' => 'Web Pages', 'branch_id' => $branch->id, 'price_list_id' => $list->id,
            'status' => StorefrontStatus::LIVE, 'default_locale' => 'en', 'currency' => 'BDT', 'noindex' => false]); // ⓘ a noindex shop gives no sitemap (404 by design)
        $this->shop->warehouses()->create(['company_id' => $this->company->id, 'warehouse_id' => Warehouse::query()->where('code', 'WH-MMS')->value('id')]);
        StorefrontProduct::query()->create(['storefront_id' => $this->shop->id, 'product_id' => $this->tea->id, 'published' => true]);
        $this->owner = User::query()->where('email', 'owner@abos.test')->firstOrFail();
    }

    public function test_a_page_is_saved_shown_safely_with_its_products_and_listed(): void
    {
        $other = Product::query()->whereKeyNot($this->tea->id)->orderBy('id')->firstOrFail();
        $form = ['storefront_id' => $this->shop->id, 'slug' => 'eid-offer', 'title_en' => 'Eid Tea Week',
            'body_en' => "# Fresh leaf\n\n**Strong** morning tea.\n\n<script>alert(1)</script>\n\n[bad](javascript:alert(1))"];

        $this->actingAs($this->owner);
        $this->post(route('commerce.content.save'), $form + ['products' => $other->code])->assertSessionHasErrors('products');
        // ⓘ the override goes on the left — $form + [...] keeps $form's own valid 'eid-offer', so the bad slug was never sent (and the page got saved early)
        $this->post(route('commerce.content.save'), ['slug' => 'Eid Offer'] + $form)->assertSessionHasErrors('slug');
        $this->post(route('commerce.content.save'), $form + ['products' => $this->tea->code, 'in_footer' => '1'])->assertSessionHasNoErrors();
        $page = ContentPage::query()->sole();
        $this->assertSame([(int) $this->tea->id], $page->products);
        $this->post(route('commerce.content.save'), $form)->assertSessionHasErrors('slug');
        auth()->logout();

        // ⓘ খসড়া — দোকানে নেই
        $url = route('commerce.storefront.page', [$this->shop->public_id, 'eid-offer']);
        $this->get($url)->assertNotFound();

        $page->forceFill(['is_published' => true])->save();
        $this->get($url)->assertOk()->assertSee('<h1>Fresh leaf</h1>', false)->assertSee('<strong>Strong</strong>', false)
            ->assertDontSee('<script>alert(1)</script>', false)->assertDontSee('javascript:alert', false)
            ->assertSee('Premium Tea 250gm')->assertSee('BDT 170.00', false);

        $this->get(route('commerce.storefront.show', $this->shop->public_id))->assertOk()->assertSee($url, false);
        $this->get(route('commerce.storefront.sitemap', $this->shop->public_id))->assertOk()->assertSee($url, false);
    }

    public function test_another_branchs_page_cannot_be_changed(): void
    {
        $ntk = Branch::query()->withoutGlobalScopes()->where('company_id', $this->company->id)->where('code', 'NTK')->firstOrFail();
        $page = ContentPage::query()->create(['company_id' => $this->company->id, 'storefront_id' => $this->shop->id, 'slug' => 'about-us', 'title_en' => 'About us']);

        $this->actingAs($this->owner)->post(route('branch.switch'), ['branch_id' => (string) $ntk->id])->assertRedirect();
        $this->owner = $this->owner->fresh();
        CompanyContext::set($this->company->id, $this->owner->current_branch_id);
        app(DataScope::class)->forget();
        $this->app->forgetScopedInstances();
        $this->actingAs($this->owner);

        $this->get(route('commerce.content.index'))->assertOk()->assertDontSee('About us');
        $this->post(route('commerce.content.save', $page), ['storefront_id' => $this->shop->id, 'slug' => 'about-us', 'title_en' => 'Changed'])->assertNotFound();
        $this->delete(route('commerce.content.destroy', $page))->assertNotFound();
        $this->assertSame('About us', $page->fresh()->title_en);
    }
}
