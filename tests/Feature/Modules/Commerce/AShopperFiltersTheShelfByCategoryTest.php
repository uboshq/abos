<?php

declare(strict_types=1);

namespace Tests\Feature\Modules\Commerce;

use App\Core\Services\SettingsService;
use App\Core\Support\CompanyContext;
use App\Models\Branch;
use App\Models\Company;
use App\Modules\Commerce\Models\Storefront;
use App\Modules\Commerce\Models\StorefrontProduct;
use App\Modules\Commerce\Support\StorefrontStatus;
use App\Modules\Inventory\Models\Product;
use App\Modules\Inventory\Models\Warehouse;
use App\Modules\MasterData\Models\PriceList;
use App\Modules\MasterData\Models\ProductCategory;
use App\Modules\Sales\Models\PriceListItem;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * ⭐ গ্যাপ ১৬ — দোকানের তাক পণ্যের শ্রেণি দিয়ে ছাঁকা: তাকে থাকা পণ্যের শ্রেণিগুলোই বাছার তালিকায়; অচেনা কোডে কিছুই মেলে না।
 */
final class AShopperFiltersTheShelfByCategoryTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_category_filter_keeps_only_that_categorys_products(): void
    {
        $this->seed(DemoSeeder::class);
        $company = Company::query()->where('code', 'TDEPOT')->firstOrFail();
        $branch = Branch::query()->where('company_id', $company->id)->where('code', 'MMS')->firstOrFail();
        CompanyContext::set($company->id, $branch->id);
        app(SettingsService::class)->set('commerce.enabled', true);

        $tea = Product::query()->where('name_en', 'Premium Tea 250gm')->firstOrFail();
        $phones = ProductCategory::query()->create(['code' => 'TCAT-PH', 'name_en' => 'Test Phones Cat', 'name_bn' => 'Test Phones Cat', 'is_active' => true]);
        $bags = ProductCategory::query()->create(['code' => 'TCAT-BG', 'name_en' => 'Test Bags Cat', 'name_bn' => 'Test Bags Cat', 'is_active' => true]);
        $unused = ProductCategory::query()->create(['code' => 'TCAT-UN', 'name_en' => 'Test Unused Cat', 'name_bn' => 'Test Unused Cat', 'is_active' => true]);

        $list = PriceList::query()->create(['code' => 'TWEBCATF', 'name_en' => 'Web', 'is_active' => true]);
        $shop = Storefront::query()->create(['code' => 'WEBCATF', 'name_en' => 'Web Category', 'branch_id' => $branch->id, 'price_list_id' => $list->id,
            'status' => StorefrontStatus::LIVE, 'default_locale' => 'en', 'currency' => 'BDT', 'show_sold_out' => true]);
        $shop->warehouses()->create(['company_id' => $company->id, 'warehouse_id' => Warehouse::query()->where('code', 'WH-MMS')->value('id')]);

        foreach ([['CATF-1', 'Shelf Phone One', $phones], ['CATF-2', 'Shelf Bag Two', $bags]] as [$code, $name, $cat]) {
            $p = Product::query()->create(['code' => $code, 'name_en' => $name, 'name_bn' => $name, 'unit_id' => $tea->unit_id, 'is_active' => true, 'category_id' => $cat->id]);
            PriceListItem::query()->create(['price_list_id' => $list->id, 'product_id' => $p->id, 'price' => '100', 'valid_from' => now()->subDay()->toDateString()]);
            StorefrontProduct::query()->create(['storefront_id' => $shop->id, 'product_id' => $p->id, 'published' => true]);
        }

        $this->get(route('commerce.storefront.show', $shop->public_id))->assertOk()
            ->assertSee('Test Phones Cat')->assertSee('Test Bags Cat')->assertDontSee('Test Unused Cat');

        $this->get(route('commerce.storefront.show', [$shop->public_id, 'category' => 'TCAT-PH']))->assertOk()
            ->assertSee('Shelf Phone One')->assertDontSee('Shelf Bag Two');

        $this->get(route('commerce.storefront.show', [$shop->public_id, 'category' => $unused->code]))->assertOk()
            ->assertDontSee('Shelf Phone One')->assertDontSee('Shelf Bag Two');
    }
}
