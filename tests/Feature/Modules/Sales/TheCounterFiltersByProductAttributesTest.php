<?php

declare(strict_types=1);

namespace Tests\Feature\Modules\Sales;

use App\Core\Platform\Catalog\CatalogCategory;
use App\Core\Platform\Catalog\CatalogDesk;
use App\Core\Services\SettingsService;
use App\Core\Support\CompanyContext;
use App\Models\Company;
use App\Models\User;
use App\Modules\Inventory\Models\Product;
use App\Modules\Inventory\Models\ProductAttributeValue;
use App\Modules\Inventory\Services\CatalogCopy;
use App\Modules\Inventory\Services\ProductAttributeValues;
use App\Modules\MasterData\Models\ProductAttribute;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * ⭐ নমুনা-v2 s7 — কাউন্টারের ছাঁকনিতে RAM / স্টোরেজ, 5G … (CO, ১৯ ডিসেম্বর ২০২৬, ধাপ ৪)।
 *
 * দাবি:
 * - পণ্যের ফর্মে কোম্পানির চালু বৈশিষ্ট্যের ঘর; জমা দিলে মান বসে, খালি দিলে মোছে; বন্ধ বা অন্য কোম্পানির বৈশিষ্ট্য বসে না।
 * - প্ল্যাটফর্ম ক্যাটালগ থেকে আনা পণ্যে সংস্করণের নাম ("6/128") থেকে "RAM / স্টোরেজ" = 6GB/128GB নিজে বসে; পুরনোগুলো কমান্ডে।
 * - কাউন্টারের প্রতিটা পণ্যে `attrs` [নাম => মান] — পপআপের দল সেখান থেকে।
 */
final class TheCounterFiltersByProductAttributesTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DemoSeeder::class);
        $company = Company::query()->where('code', 'TDEPOT')->firstOrFail();
        CompanyContext::set($company->id, $company->defaultBranch()?->id);
        $this->owner = User::query()->where('email', 'owner@abos.test')->firstOrFail();
        $this->actingAs($this->owner);
        app(SettingsService::class)->set('sales.screen_pos', true);
    }

    private function attribute(string $code, string $name, string $values = '', bool $active = true): ProductAttribute
    {
        return ProductAttribute::query()->create([
            'company_id' => CompanyContext::id(), 'code' => $code, 'name_en' => $name, 'name_bn' => $name,
            'values' => $values, 'is_active' => $active, 'created_by' => $this->owner->id,
        ]);
    }

    public function test_the_product_form_keeps_and_clears_attribute_values(): void
    {
        $fiveG = $this->attribute('five_g', '5G', 'Yes,No');
        $off = $this->attribute('old_attr', 'Old', '', false);
        $product = Product::query()->where('is_active', true)->firstOrFail();

        $this->get(route('inventory.product.edit', $product))->assertOk()
            ->assertSee('data-product-attributes', false)->assertSee('data-product-attribute="five_g"', false)->assertDontSee('data-product-attribute="old_attr"', false);

        $this->post(route('inventory.product.update', $product), [
            '_method' => 'PUT', 'name_en' => $product->name_en, 'unit_id' => $product->unit_id,
            'attribute_values' => [$fiveG->id => 'Yes', $off->id => 'x'],
        ])->assertSessionHasNoErrors();

        $this->assertSame(['5G' => 'Yes'], ProductAttributeValue::query()->where('product_id', $product->id)->with('attribute')->get()
            ->mapWithKeys(fn ($v) => [$v->attribute->name_en => $v->value])->all(), 'বন্ধ বৈশিষ্ট্যের মান বসে না');

        $this->post(route('inventory.product.update', $product), [
            '_method' => 'PUT', 'name_en' => $product->name_en, 'unit_id' => $product->unit_id,
            'attribute_values' => [$fiveG->id => ''],
        ])->assertSessionHasNoErrors();
        $this->assertSame(0, ProductAttributeValue::query()->where('product_id', $product->id)->count(), 'খালি দিলে মোছে');
    }

    public function test_a_product_brought_from_the_catalog_gets_its_ram_and_storage(): void
    {
        $desk = app(CatalogDesk::class);
        $phones = CatalogCategory::query()->create(['name_en' => 'Smartphone', 'name_bn' => 'স্মার্টফোন']);
        $model = $desk->save(null, ['brand' => 'Samsung', 'category_id' => $phones->id, 'name' => 'Galaxy A15', 'track_serial' => true,
            'versions' => "6/128 | 21999 | Black\n8GB/256GB | 25999 | Black"], $this->owner);
        $desk->publish($model, $this->owner);

        $copy = app(CatalogCopy::class);
        $copy->bring($copy->picked([$model->id]), true);

        $ram = ProductAttribute::query()->where('code', ProductAttributeValues::RAM_STORAGE)->firstOrFail();
        $values = ProductAttributeValue::query()->where('attribute_id', $ram->id)->pluck('value')->sort()->values()->all();
        $this->assertSame(['6GB/128GB', '8GB/256GB'], $values);

        // ⓘ পুরনো কপির জন্য কমান্ড — আগে বসানো থাকলে হাত দেয় না
        $this->artisan('abos:attributes-from-catalog')->assertSuccessful();
        $this->assertSame(2, ProductAttributeValue::query()->where('attribute_id', $ram->id)->count());
    }

    public function test_the_counter_hands_each_product_its_attributes(): void
    {
        $ram = $this->attribute('ram_test', 'RAM Test', '8GB,12GB');
        $id = (int) collect($this->get(route('sales.pos.index'))->assertOk()->viewData('products'))->first()->id;
        app(ProductAttributeValues::class)->sync(Product::query()->findOrFail($id), [$ram->id => '8GB']);

        $row = collect($this->get(route('sales.pos.index'))->assertOk()->viewData('products'))->firstWhere('id', $id);
        $this->assertSame(['RAM Test' => '8GB'], (array) $row->attrs);
        $this->get(route('sales.pos.index'))->assertSee('data-pos-attr-group', false);
    }
}
