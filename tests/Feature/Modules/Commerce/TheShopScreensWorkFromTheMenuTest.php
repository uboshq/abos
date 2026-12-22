<?php

declare(strict_types=1);

namespace Tests\Feature\Modules\Commerce;

use App\Core\Support\CompanyContext;
use App\Models\Company;
use App\Models\User;
use App\Modules\Commerce\Models\ProductPage;
use App\Modules\Commerce\Models\Storefront;
use App\Modules\Commerce\Models\StorefrontProduct;
use App\Modules\Commerce\Support\StorefrontStatus;
use App\Modules\Inventory\Models\Product;
use App\Modules\Inventory\Models\Warehouse;
use App\Modules\MasterData\Models\PriceList;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * ⭐ ডিজিটাল কমার্স D1 পর্দা (নমুনায় মালিকের "ok", 16 Dec 2026): দোকান খোলা, ঠিকানা আর গুদাম যোগ, চালু;
 * পণ্য দোকানে তোলা আর পণ্যের পাতা লেখা — আর চাবি ছাড়া কেউ কিছু বদলাতে পারে না।
 */
final class TheShopScreensWorkFromTheMenuTest extends TestCase
{
    use RefreshDatabase;

    private Company $company;

    private User $owner;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DemoSeeder::class);

        $this->company = Company::query()->where('code', 'TDEPOT')->firstOrFail();
        CompanyContext::set($this->company->id, $this->company->defaultBranch()?->id);
        // ⓘ কমার্স ডিফল্টে চালু (Managio ছাড়া) — তবু স্পষ্ট করে বসানো, যাতে পরীক্ষা কোনো সংস্করণের ওপর না দাঁড়ায়
        app(\App\Core\Services\SettingsService::class)->set('commerce.enabled', true);
        $this->owner = User::query()->where('email', 'owner@abos.test')->firstOrFail();
        $this->actingAs($this->owner);
    }

    public function test_a_shop_is_opened_given_an_address_and_a_warehouse_and_put_live(): void
    {
        $this->get(route('commerce.shop.index'))->assertOk();
        $this->get(route('commerce.shop.create'))->assertOk();

        // ⓘ web-only lists — the shop form refuses a general list, which would reprice the counter ([[ShopPriceLists]], CO 22 Dec 2026)
        $list = \App\Modules\Commerce\Support\ShopPriceLists::webOnly(PriceList::query()->create(['code' => 'TWEB', 'name_en' => 'Web', 'is_active' => true]));
        $this->post(route('commerce.shop.store'), [
            'code' => 'WEB1', 'name_en' => 'Web shop', 'name_bn' => 'ওয়েব দোকান', 'price_list_id' => $list->id,
            'default_locale' => 'bn', 'currency' => 'BDT', 'show_sold_out' => '1',
        ])->assertRedirect();

        $shop = Storefront::query()->where('code', 'WEB1')->firstOrFail();
        $this->assertSame(StorefrontStatus::DRAFT, $shop->status);
        $this->assertTrue($shop->noindex, 'খসড়া দোকান সার্চে খোলা');

        // ⛔ গুদাম আর ঠিকানা ছাড়া চালু হয় না
        $this->from(route('commerce.shop.edit', $shop))->post(route('commerce.shop.live', $shop))->assertSessionHasErrors();
        $this->assertSame(StorefrontStatus::DRAFT, $shop->fresh()?->status);

        $warehouse = Warehouse::query()->where(fn ($q) => $q->whereNull('branch_id')->orWhere('branch_id', CompanyContext::branchId()))->orderBy('id')->firstOrFail();
        $this->post(route('commerce.shop.warehouse.store', $shop), ['warehouse_id' => $warehouse->id])->assertSessionHasNoErrors();
        $this->post(route('commerce.shop.domain.store', $shop), ['host' => 'HTTPS://Shop.Example.COM/'])->assertSessionHasNoErrors();
        $this->get(route('commerce.shop.edit', $shop))->assertOk()->assertSee('shop.example.com');

        $this->post(route('commerce.shop.live', $shop))->assertSessionHasNoErrors();
        $shop->refresh();
        $this->assertSame(StorefrontStatus::LIVE, $shop->status);
        $this->assertFalse($shop->noindex);
        $this->get(route('commerce.shop.index'))->assertOk()->assertSee('WEB1');
    }

    public function test_a_product_is_put_in_the_shop_hidden_and_given_its_page(): void
    {
        $shop = Storefront::query()->create(['code' => 'WEB2', 'name_en' => 'Web', 'branch_id' => CompanyContext::branchId(), 'status' => StorefrontStatus::DRAFT, 'default_locale' => 'bn', 'currency' => 'BDT']);
        $product = Product::query()->where('is_active', true)->orderBy('id')->firstOrFail();

        $this->get(route('commerce.listing.index', ['shop' => $shop->id]))->assertOk()->assertSee($product->code);

        $this->post(route('commerce.listing.store'), ['storefront_id' => $shop->id, 'product_id' => $product->id])->assertSessionHasNoErrors();
        $row = StorefrontProduct::query()->where('storefront_id', $shop->id)->where('product_id', $product->id)->firstOrFail();
        $this->assertTrue($row->published);

        $this->put(route('commerce.listing.update', $row), ['published' => '0'])->assertSessionHasNoErrors();
        $this->assertFalse($row->fresh()?->published);

        $this->get(route('commerce.listing.page.edit', $product))->assertOk();
        $this->put(route('commerce.listing.page.update', $product), ['slug' => 'Not A Slug', 'title_en' => 'X'])->assertSessionHasErrors('slug');
        $this->put(route('commerce.listing.page.update', $product), ['slug' => 'red-tea-pack', 'title_en' => 'Red tea', 'seo_title' => 'Red tea'])
            ->assertSessionHasNoErrors();
        $this->assertSame('red-tea-pack', ProductPage::query()->where('product_id', $product->id)->value('slug'));
    }

    public function test_without_the_keys_nothing_opens_or_changes(): void
    {
        $shop = Storefront::query()->create(['code' => 'WEB3', 'name_en' => 'Web', 'branch_id' => CompanyContext::branchId(), 'status' => StorefrontStatus::DRAFT, 'default_locale' => 'bn', 'currency' => 'BDT']);
        $stranger = User::factory()->create();
        $stranger->companies()->attach($this->company->id, ['is_active' => true]);

        $this->actingAs($stranger);
        $this->get(route('commerce.shop.index'))->assertForbidden();
        $this->get(route('commerce.listing.index'))->assertForbidden();
        $this->post(route('commerce.shop.live', $shop))->assertForbidden();
        $this->put(route('commerce.shop.update', $shop), ['code' => 'HACK', 'name_en' => 'x', 'default_locale' => 'bn', 'currency' => 'BDT'])->assertForbidden();
        $this->assertSame('WEB3', $shop->fresh()?->code);
    }
}
