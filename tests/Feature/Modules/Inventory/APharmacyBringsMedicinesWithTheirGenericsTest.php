<?php

declare(strict_types=1);

namespace Tests\Feature\Modules\Inventory;

use App\Core\Platform\Catalog\CatalogBrand;
use App\Core\Platform\Catalog\CatalogCategory;
use App\Core\Platform\Catalog\CatalogGroup;
use App\Core\Platform\Catalog\CatalogModel;
use App\Core\Platform\Catalog\CatalogVersion;
use App\Core\Platform\Catalog\StartingPharmacyList;
use App\Core\Support\CompanyContext;
use App\Models\Company;
use App\Models\User;
use App\Modules\Inventory\Models\Product;
use App\Modules\Inventory\Services\CatalogCopy;
use App\Modules\MasterData\Models\DosageForm;
use App\Modules\MasterData\Models\Generic;
use App\Modules\MasterData\Models\Manufacturer;
use App\Modules\MasterData\Models\Strength;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * ⭐ ফার্মেসির ক্যাটালগ আর মাস্টার ডাটা — মালিক, ১৮ ডিসেম্বর ২০২৬ ("জেনারিক নাম সহ, স্ট্রেংথ সহ … ফর্ম";
 *   "সবগুলো মাস্টার ডাটাতে যাতে ক্রিয়েট করা যায়"; "ইম্পোর্টার কোম্পানি তো লাগবে")।
 *
 * দাবি:
 * - ওষুধ আনলে পণ্যে জেনেরিক, শক্তি, পাতায় কয়টা, প্রেসক্রিপশন, MRP বসে; কোম্পানি প্রস্তুতকারক হয়, ফর্ম মাস্টারের ফর্ম;
 *   জেনেরিক আর শক্তি দোকানের মাস্টার তালিকায় একবারই।
 * - ক্যাটালগে জেনেরিক নামে খুঁজলে সব ব্র্যান্ড আসে; কার্ডে জেনেরিক দেখায়।
 * - মাস্টার ডাটার পাঁচটা নতুন তালিকা (আমদানিকারক, জেনেরিক, শক্তি, ফর্ম, শ্রেণি) খোলে; পণ্যের ফর্মে আমদানিকারক আর ফর্ম বসে।
 * - শুরুর তালিকায় প্রতিটা ওষুধের কোম্পানি আর শ্রেণি ঘোষিত, নাম কোম্পানির ভেতরে একবারই।
 */
final class APharmacyBringsMedicinesWithTheirGenericsTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    private CatalogModel $napa;

    private CatalogModel $ace;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DemoSeeder::class);
        $company = Company::query()->where('code', 'TDEPOT')->firstOrFail();
        CompanyContext::set($company->id, $company->defaultBranch()?->id);
        $this->owner = User::query()->where('email', 'owner@abos.test')->firstOrFail();
        $this->actingAs($this->owner);

        $group = CatalogGroup::query()->firstOrCreate(['key' => 'pharmacy'], ['name_en' => 'Pharmacy', 'name_bn' => 'ফার্মেসি', 'sort' => 5]);
        $pain = CatalogCategory::query()->create(['name_en' => 'Pain & Fever', 'name_bn' => 'ব্যথা ও জ্বর', 'group_id' => $group->id]);
        $bex = CatalogBrand::query()->create(['name' => 'Beximco Pharmaceuticals', 'origin' => 'bd', 'country' => 'Bangladesh']);
        $sq = CatalogBrand::query()->create(['name' => 'Square Pharmaceuticals', 'origin' => 'bd', 'country' => 'Bangladesh']);
        $this->napa = $this->medicine($bex, $pain, 'Napa', '12.00');
        $this->ace = $this->medicine($sq, $pain, 'Ace', null);
    }

    public function test_a_brought_medicine_carries_generic_strength_form_and_maker(): void
    {
        $done = app(CatalogCopy::class)->bring(CatalogModel::query()->whereKey([$this->napa->id, $this->ace->id])->with(['brand', 'category', 'versions.colours'])->get(), true);
        $this->assertSame(2, $done['products']);

        $napa = Product::query()->where('name_en', 'Napa 500 mg Tablet')->firstOrFail();
        $this->assertSame('Paracetamol', $napa->generic_name);
        $this->assertSame('500 mg', $napa->strength);
        $this->assertSame(10, $napa->pack_size);
        $this->assertFalse($napa->rx_required);
        $this->assertSame('12.0000', (string) $napa->mrp);
        $this->assertSame('Beximco Pharmaceuticals', Manufacturer::query()->findOrFail($napa->manufacturer_id)->name_en);
        $this->assertSame('ট্যাবলেট', DosageForm::query()->findOrFail($napa->dosage_form_id)->name_bn);

        // ⛔ দুই ব্র্যান্ড, একই জেনেরিক আর শক্তি — মাস্টারে একবারই
        $this->assertSame(1, Generic::query()->where('name_en', 'Paracetamol')->count());
        $this->assertSame(1, Strength::query()->where('name_en', '500 mg')->count());
        $this->assertSame(1, DosageForm::query()->where('name_en', 'Tablet')->count());
    }

    public function test_the_catalog_finds_every_brand_by_its_generic(): void
    {
        $this->get(route('inventory.product.catalog.index', ['q' => 'Paracetamol', 'group' => [0]]))->assertOk()
            ->assertSee('Napa 500 mg Tablet')->assertSee('Ace 500 mg Tablet')->assertSee('data-catalog-generic', false);
        $this->get(route('inventory.product.catalog.index', ['form' => ['Tablet'], 'origin' => 'bd', 'group' => [0]]))->assertOk()
            ->assertSee('Napa 500 mg Tablet')->assertSee('data-catalog-facet="form"', false)->assertSee('data-catalog-facet="origin"', false);
        $this->get(route('inventory.product.catalog.index', ['origin' => 'import', 'group' => [0]]))->assertOk()->assertDontSee('Napa 500 mg Tablet');
    }

    /** ⭐ দোকান ড্রপডাউনে; ফার্মেসিতে "কোম্পানি" আর "ওষুধের গ্রুপ"; গ্যাজেটে মাথার ক্যাটাগরি বাছলে নিচের সব (মালিক, ১৮ ডিসেম্বর ২০২৬) */
    public function test_the_shop_dropdown_opens_the_groups_of_that_shop(): void
    {
        $pharmacy = CatalogGroup::query()->where('key', 'pharmacy')->firstOrFail();
        $this->get(route('inventory.product.catalog.index', ['group' => [$pharmacy->id], 'class' => ['Analgesic & Antipyretic']]))->assertOk()
            ->assertSee('data-catalog-kind', false)->assertSee('data-catalog-facet="class"', false)
            ->assertSee(__('inventory::catalog.companies'))->assertSee('Napa 500 mg Tablet');
        $this->get(route('inventory.product.catalog.index', ['group' => [$pharmacy->id], 'class' => ['NSAID']]))->assertOk()->assertDontSee('Napa 500 mg Tablet');

        $gadget = CatalogGroup::query()->firstOrCreate(['key' => 'gadget'], ['name_en' => 'Gadget shop', 'name_bn' => 'গ্যাজেটের দোকান', 'sort' => 2]);
        $audio = CatalogCategory::query()->create(['name_en' => 'Audio Test', 'name_bn' => 'অডিও পরীক্ষা', 'group_id' => $gadget->id]);
        $buds = CatalogCategory::query()->create(['name_en' => 'Earbuds Test', 'name_bn' => 'ইয়ারবাড পরীক্ষা', 'group_id' => $gadget->id, 'parent_id' => $audio->id]);
        $brand = CatalogBrand::query()->create(['name' => 'Soundtest']);
        CatalogModel::query()->create(['brand_id' => $brand->id, 'category_id' => $buds->id, 'name' => 'Buds One', 'status' => CatalogModel::PUBLISHED, 'published_at' => now()]);
        $this->get(route('inventory.product.catalog.index', ['group' => [$gadget->id], 'category' => [$audio->id]]))->assertOk()
            ->assertSee('data-catalog-parent="'.$audio->id.'"', false)->assertSee('Soundtest Buds One');
    }

    /** ⭐ Ryans-এর ধরনের ছাঁকনি (মালিক, ১৮ ডিসেম্বর ২০২৬): দামের সর্বনিম্ন/সর্বোচ্চ, শক্তি, রিসেট, নিচে শব্দে খোঁজা */
    public function test_the_ryans_style_filters_narrow_by_price_and_strength(): void
    {
        $page = $this->get(route('inventory.product.catalog.index', ['group' => [0]]))->assertOk();
        $page->assertSee('name="min"', false)->assertSee('name="max"', false)->assertSee('data-catalog-clear', false)
            ->assertSee('data-catalog-keyword', false)->assertSee('data-catalog-facet="strength"', false);

        // ⓘ Napa-র MRP ১২, Ace-এর নেই — ১০–২০ দিলে কেবল Napa
        $this->get(route('inventory.product.catalog.index', ['group' => [0], 'min' => '10', 'max' => '20']))->assertOk()
            ->assertSee('Napa 500 mg Tablet')->assertDontSee('Ace 500 mg Tablet');
        $this->get(route('inventory.product.catalog.index', ['group' => [0], 'strength' => ['250 mg']]))->assertOk()->assertDontSee('Napa 500 mg Tablet');
        $this->get(route('inventory.product.catalog.index', ['group' => [0], 'min' => '1.234']))->assertSessionHasErrors('min');
    }

    public function test_the_pharmacy_master_lists_open_and_the_product_form_offers_them(): void
    {
        foreach (['importer', 'generic', 'strength', 'dosage_form', 'drug_class'] as $route) {
            $this->get(route('master_data.'.$route.'.index'))->assertOk();
            $this->get(route('master_data.'.$route.'.create'))->assertOk();
        }
        $this->post(route('master_data.importer.store'), ['name_en' => 'Radiant Import Test'])->assertSessionHasNoErrors();
        $this->get(route('inventory.product.create'))->assertOk()->assertSee('name="importer_id"', false);
    }

    public function test_the_starting_list_names_each_medicine_once_under_a_known_company_and_class(): void
    {
        $companies = array_column(StartingPharmacyList::COMPANIES, 0);
        $classes = array_column(StartingPharmacyList::CATEGORIES, 0);
        $seen = [];
        foreach (StartingPharmacyList::MEDICINES as [$company, $class, $brand, $generic, $strength, $form]) {
            $this->assertContains($company, $companies, $brand);
            $this->assertContains($class, $classes, $brand);
            $this->assertNotNull(StartingPharmacyList::formBn($form), $form);
            $key = $company.'|'.StartingPharmacyList::modelName($brand, $strength, $form);
            $this->assertArrayNotHasKey($key, $seen, $key);
            $seen[$key] = true;
        }
    }

    /** ⭐ কসমেটিক্সের শুরুর তালিকা — প্রতিটা পণ্যের ব্র্যান্ড আর ক্যাটাগরি ঘোষিত, নাম ব্র্যান্ডে একবারই, মাপ ৪০ অক্ষরের ভেতরে */
    public function test_the_cosmetics_list_names_each_product_once_under_a_known_brand_and_category(): void
    {
        $brands = array_column(\App\Core\Platform\Catalog\StartingCosmeticsList::BRANDS, 0);
        $categories = [];
        foreach (\App\Core\Platform\Catalog\StartingCosmeticsList::PARENTS as [, , $children]) {
            foreach ($children as [$en]) {
                $categories[] = $en;
            }
        }
        $this->assertSame(count($categories), count(array_unique($categories)));
        $seen = [];
        foreach (\App\Core\Platform\Catalog\StartingCosmeticsList::PRODUCTS as [$brand, $category, $name, $sizes]) {
            $this->assertContains($brand, $brands, $name);
            $this->assertContains($category, $categories, $name);
            $this->assertArrayNotHasKey($brand.'|'.$name, $seen, $name);
            $seen[$brand.'|'.$name] = true;
            foreach ($sizes as $size) {
                $this->assertLessThanOrEqual(40, mb_strlen($size), $name);
            }
        }
    }

    private function medicine(CatalogBrand $brand, CatalogCategory $category, string $name, ?string $mrp): CatalogModel
    {
        $model = CatalogModel::query()->create(['brand_id' => $brand->id, 'category_id' => $category->id, 'name' => $name.' 500 mg Tablet',
            'generic_name' => 'Paracetamol', 'drug_class' => 'Analgesic & Antipyretic', 'strength' => '500 mg', 'dosage_form' => 'Tablet', 'pack_size' => 10, 'rx_required' => false,
            'status' => CatalogModel::PUBLISHED, 'published_at' => now()]);
        CatalogVersion::query()->create(['model_id' => $model->id, 'label' => '', 'mrp' => $mrp, 'sort' => 0]);

        return $model;
    }
}
