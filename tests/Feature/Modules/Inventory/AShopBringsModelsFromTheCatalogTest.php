<?php

declare(strict_types=1);

namespace Tests\Feature\Modules\Inventory;

use App\Core\Platform\Catalog\CatalogCategory;
use App\Core\Platform\Catalog\CatalogDesk;
use App\Core\Platform\Catalog\CatalogModel;
use App\Core\Support\CompanyContext;
use App\Models\Company;
use App\Models\User;
use App\Modules\Inventory\Models\Product;
use App\Modules\Inventory\Services\CatalogCopy;
use App\Modules\MasterData\Models\Brand;
use App\Modules\MasterData\Models\ProductCategory;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * ⭐ রেডিমেড ক্যাটালগ, দোকানের দিক — মালিক, ১৩ ডিসেম্বর ২০২৬ ("যার লাগবে সে এক ক্লিকে বাল্কে add করে নিল"; নমুনা পর্দা ১–২ ওকে)।
 *
 * দাবি:
 * - দোকান কেবল প্রকাশিত মডেল দেখে; আনার আগে দেখায় কত ব্র্যান্ড (নতুন কয়টা), কত বিক্রির পণ্য (সংস্করণ × রং)।
 * - আনলে প্রতিটা সংস্করণ দোকানের নিজের পণ্য (ব্র্যান্ড, ক্যাটাগরি, পিস, IMEI ধরা, বাজারদর = বিক্রির দাম), রং তার ভ্যারিয়েন্ট;
 *   ব্র্যান্ড আর ক্যাটাগরি দোকানের তালিকায় একবারই। "দাম খালি" দিলে দাম ০।
 * - ⛔ আবার আনলে কিছু দ্বিগুণ হয় না; একই নামের পণ্য আগে থেকে থাকলেও নয়। ⛔ খসড়া মডেল আনা যায় না। ⛔ পণ্য বানানোর চাবি ছাড়া ৪০৩।
 */
final class AShopBringsModelsFromTheCatalogTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    private CatalogModel $a15;

    private CatalogModel $c67;

    private CatalogModel $draft;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DemoSeeder::class);
        $company = Company::query()->where('code', 'TDEPOT')->firstOrFail();
        CompanyContext::set($company->id, $company->defaultBranch()?->id);
        $this->owner = User::query()->where('email', 'owner@abos.test')->firstOrFail();
        $this->actingAs($this->owner);

        $desk = app(CatalogDesk::class);
        $phones = CatalogCategory::query()->create(['name_en' => 'Smartphone', 'name_bn' => 'স্মার্টফোন']);
        $this->a15 = $desk->save(null, ['brand' => 'Samsung', 'category_id' => $phones->id, 'name' => 'Galaxy A15', 'track_serial' => true,
            'versions' => "6/128 | 21999 | Blue, Black=#111111, Light Blue\n8/256 | 25999 | Black"], $this->owner);
        $this->c67 = $desk->save(null, ['brand' => 'realme', 'category_id' => $phones->id, 'name' => 'realme C67', 'track_serial' => true,
            'versions' => ''], $this->owner);
        $this->draft = $desk->save(null, ['brand' => 'Samsung', 'category_id' => $phones->id, 'name' => 'Galaxy A16', 'track_serial' => true,
            'versions' => '6/128 | 22999 | Black'], $this->owner);
        $desk->publish($this->a15, $this->owner);
        $desk->publish($this->c67, $this->owner);
    }

    /**
     * ⭐ দোকানের ধরন — মোবাইলের দোকান মোবাইলের, গ্যাজেটের দোকান গ্যাজেটের মডেল; বাঁয়ের ক্যাটাগরিও সেই দলের
     *   (মালিক, ১৬ ডিসেম্বর ২০২৬: "গ্যাজেটের দোকান দিলে গ্যাজেটেরগুলো আসবে … কিছু চেঞ্জ হচ্ছে না")।
     */
    public function test_the_shop_kind_switches_the_models_and_the_category_list(): void
    {
        // ⓘ দুই দল migration-এ বসে; Two…-ধাঁচের টেস্ট শেষে সব টেবিল (migrations বাদে) খালি করে, তাই এখানে না থাকলে বসাই
        $mobile = \App\Core\Platform\Catalog\CatalogGroup::query()->firstOrCreate(['key' => 'mobile'], ['name_en' => 'Mobile shop', 'name_bn' => 'মোবাইলের দোকান', 'sort' => 1]);
        $gadget = \App\Core\Platform\Catalog\CatalogGroup::query()->firstOrCreate(['key' => 'gadget'], ['name_en' => 'Gadget shop', 'name_bn' => 'গ্যাজেটের দোকান', 'sort' => 2]);
        CatalogCategory::query()->where('name_en', 'Smartphone')->update(['group_id' => $mobile->id]);
        $watches = CatalogCategory::query()->create(['name_en' => 'Smartwatch Test', 'name_bn' => 'ঘড়ি পরীক্ষা', 'group_id' => $gadget->id]);
        $desk = app(CatalogDesk::class);
        $desk->publish($desk->save(null, ['brand' => 'Amazfit', 'category_id' => $watches->id, 'name' => 'Bip Test', 'track_serial' => true, 'versions' => ''], $this->owner), $this->owner);

        $this->get(route('inventory.product.catalog.index', ['group' => [$gadget->id]]))->assertOk()
            ->assertSee('Amazfit Bip Test')->assertDontSee('Samsung Galaxy A15')
            ->assertSee('ঘড়ি পরীক্ষা')->assertSee('data-catalog-bar', false)->assertSee('data-submit-on-change', false);
        $this->get(route('inventory.product.catalog.index', ['group' => [$mobile->id]]))
            ->assertSee('Samsung Galaxy A15')->assertDontSee('Amazfit Bip Test');

        // ⛔ মোবাইলের ক্যাটাগরিতে টিক রেখে গ্যাজেটে গেলে খালি পাতা নয় — অন্য দলের টিক বাদ পড়ে
        $phones = CatalogCategory::query()->where('name_en', 'Smartphone')->value('id');
        $this->get(route('inventory.product.catalog.index', ['group' => [$gadget->id], 'category' => [$phones]]))->assertSee('Amazfit Bip Test');

        // ⭐ কিছু বাছা না থাকলে দোকানের নিজের ধরন; "সব" (group[]=0) সবগুলো
        Company::query()->where('code', 'TDEPOT')->update(['business_type' => 'gadget_shop']);
        $this->get(route('inventory.product.catalog.index'))->assertSee('Amazfit Bip Test')->assertDontSee('Samsung Galaxy A15');
        $this->get(route('inventory.product.catalog.index', ['group' => [0]]))->assertSee('Amazfit Bip Test')->assertSee('Samsung Galaxy A15');
    }

    /** ⭐ "সব বাছুন" এই ছাঁকনির সবগুলো, টিক-তোলাগুলো বাদ (মালিক, ১৬ ডিসেম্বর ২০২৬) */
    public function test_select_all_takes_the_whole_filter_except_what_was_unticked(): void
    {
        $this->get(route('inventory.product.catalog.index'))->assertSee('data-catalog-select-all', false);

        $this->get(route('inventory.product.catalog.preview', ['all' => 1]))->assertOk()
            ->assertSee('Samsung Galaxy A15')->assertSee('realme C67')->assertDontSee('Galaxy A16');
        $this->get(route('inventory.product.catalog.preview', ['all' => 1, 'except' => [$this->c67->id]]))->assertOk()
            ->assertSee('Samsung Galaxy A15')->assertDontSee('realme C67');
        $this->get(route('inventory.product.catalog.preview', ['all' => 1, 'q' => 'realme']))->assertOk()
            ->assertSee('realme C67')->assertDontSee('Samsung Galaxy A15');
    }

    public function test_the_shop_sees_published_models_and_a_true_count_before_anything_is_added(): void
    {
        $this->get(route('inventory.product.catalog.index'))->assertOk()
            ->assertSee('Samsung Galaxy A15')->assertSee('realme C67')->assertDontSee('Galaxy A16');
        $this->get(route('inventory.product.index'))->assertOk()->assertSee('data-from-catalog', false);

        $page = $this->get(route('inventory.product.catalog.preview', ['models' => [$this->a15->id, $this->c67->id, $this->draft->id]]))->assertOk();
        // ⓘ A15: ৩ রং + ১ রং = ৪; C67: সংস্করণ/রং নেই = ১ — মোট ৫; খসড়া A16 বাদ
        $page->assertSee('data-catalog-items="5"', false)->assertDontSee('Galaxy A16');
        $this->assertSame(0, Product::query()->whereNotNull('catalog_version_id')->count(), '⛔ দেখাতেই পণ্য বসে গেল');
    }

    public function test_bringing_makes_the_shops_own_products_with_colours_imei_and_the_market_price_once(): void
    {
        $this->post(route('inventory.product.catalog.store'), ['models' => [$this->a15->id, $this->c67->id], 'price' => 'mrp'])
            ->assertRedirect(route('inventory.product.index'));

        $model = Product::query()->where('name_en', 'Samsung Galaxy A15 6/128')->firstOrFail();
        $this->assertSame(CompanyContext::id(), (int) $model->company_id);
        $this->assertTrue((bool) $model->track_serial, 'IMEI ধরা চালু');
        $this->assertSame(0, bccomp((string) $model->sale_price, '21999', 2));
        $this->assertSame('Samsung', Brand::query()->findOrFail($model->brand_id)->name_en);
        $this->assertSame('Smartphone', ProductCategory::query()->findOrFail($model->category_id)->name_en);
        $this->assertSame(['Black', 'Blue', 'Light Blue'], $model->variants()->orderBy('variant_label')->pluck('variant_label')->all());
        $this->assertSame('#111111', $model->variants()->where('variant_label', 'Black')->value('variant_swatch'));
        $this->assertSame(0, bccomp((string) $model->variants()->where('variant_label', 'Blue')->value('sale_price'), '21999', 2), 'রং মডেলের দাম নেয়');
        $this->assertTrue(Product::query()->where('name_en', 'Samsung Galaxy A15 8/256')->exists());
        $this->assertTrue(Product::query()->where('name_en', 'realme C67')->whereNull('variant_of_id')->exists(), 'সংস্করণ ছাড়া মডেল একটা পণ্য');
        $this->assertSame(1, Brand::query()->where('name_en', 'Samsung')->count());

        $this->get(route('inventory.product.catalog.preview', ['models' => [$this->a15->id, $this->c67->id]]))->assertOk()
            ->assertSee(__('inventory::catalog.nothing_new'));

        $before = Product::query()->count();
        $this->post(route('inventory.product.catalog.store'), ['models' => [$this->a15->id, $this->c67->id], 'price' => 'mrp'])->assertRedirect();
        $this->assertSame($before, Product::query()->count(), '⛔ আবার আনলে পণ্য দ্বিগুণ হলো');
        $this->assertSame(1, Brand::query()->where('name_en', 'Samsung')->count(), '⛔ ব্র্যান্ড দ্বিগুণ হলো');

        $this->get(route('inventory.product.catalog.index'))->assertSee('data-already-here', false);
    }

    public function test_the_starter_pack_lays_only_brands_and_categories_once(): void
    {
        // ⓘ ডেমো দোকানে পণ্য আছে — শুরুর প্যাকের কার্ড কেবল খালি দোকানে
        $this->get(route('inventory.product.index'))->assertOk()->assertDontSee('data-catalog-starter', false);

        $products = Product::query()->count();
        $this->post(route('inventory.product.catalog.starter.store'))->assertRedirect(route('inventory.product.index'));

        $this->assertSame(1, Brand::query()->where('name_en', 'Samsung')->count());
        $this->assertSame(1, Brand::query()->where('name_en', 'realme')->count());
        $this->assertSame(1, ProductCategory::query()->where('name_en', 'Smartphone')->count());
        $this->assertSame($products, Product::query()->count(), '⛔ শুরুর প্যাক পণ্য বসিয়ে দিল');

        $brands = Brand::query()->count();
        $this->post(route('inventory.product.catalog.starter.store'))->assertRedirect();
        $this->assertSame($brands, Brand::query()->count(), '⛔ আবার চাপলে ব্র্যান্ড দ্বিগুণ হলো');
    }

    public function test_a_new_model_of_my_brand_shows_as_news_until_i_bring_it(): void
    {
        $copy = app(CatalogCopy::class);
        $this->assertSame([], $copy->newForThisShop(), 'দোকানে Samsung নেই — খবর নয়');

        $this->post(route('inventory.product.catalog.store'), ['models' => [$this->a15->id], 'price' => 'mrp'])->assertRedirect();
        $this->assertSame([], $copy->newForThisShop(), 'A15 এনে ফেলা হয়েছে, A16 এখনো খসড়া');

        app(CatalogDesk::class)->publish($this->draft, $this->owner);
        $this->assertSame([$this->draft->id], $copy->newForThisShop(), 'Samsung-এর নতুন A16 — খবর');
        $this->get(route('inventory.product.index'))->assertSee('data-catalog-news', false);
        $this->get(route('inventory.product.catalog.index', ['new' => 1]))->assertSee('Samsung Galaxy A16')->assertDontSee('Samsung Galaxy A15')
            ->assertSee('data-new-model', false);

        $this->post(route('inventory.product.catalog.store'), ['models' => [$this->draft->id], 'price' => 'mrp'])->assertRedirect();
        $this->assertSame([], $copy->newForThisShop(), 'এনে ফেললে খবর সরে যায়');
        $this->get(route('inventory.product.index'))->assertDontSee('data-catalog-news', false);
    }

    public function test_a_blank_price_a_draft_and_a_shop_without_the_key_are_all_held_back(): void
    {
        $this->post(route('inventory.product.catalog.store'), ['models' => [$this->c67->id], 'price' => 'blank'])->assertRedirect();
        $this->assertSame(0, bccomp((string) Product::query()->where('name_en', 'realme C67')->value('sale_price'), '0', 2));

        $this->post(route('inventory.product.catalog.store'), ['models' => [$this->draft->id], 'price' => 'mrp'])
            ->assertRedirect(route('inventory.product.catalog.index'))->assertSessionHasErrors('models');
        $this->assertFalse(Product::query()->where('name_en', 'like', '%Galaxy A16%')->exists(), '⛔ খসড়া মডেল দোকানে বসে গেল');

        $clerk = User::factory()->create(['current_company_id' => CompanyContext::id(), 'is_active' => true]);
        $clerk->companies()->attach(CompanyContext::id(), ['is_active' => true]);
        $this->actingAs($clerk)->get(route('inventory.product.catalog.index'))->assertForbidden();
        $this->actingAs($clerk)->post(route('inventory.product.catalog.store'), ['models' => [$this->a15->id], 'price' => 'mrp'])->assertForbidden();
    }
}
