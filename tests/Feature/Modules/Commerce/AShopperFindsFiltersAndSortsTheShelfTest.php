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
use App\Modules\Inventory\Services\StockService;
use App\Modules\MasterData\Models\PriceList;
use App\Modules\Sales\Models\PriceListItem;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * ⭐ গ্যাপ ৮ — দোকানের পাতায় খোঁজা (নাম/কোড/ব্র্যান্ড), ছাঁকা (ব্র্যান্ড, দামের সীমা — দেখানো দামে, শুধু মজুদে আছে) আর সাজানো;
 *    সব ঠিকানায় (শেয়ার করা যায়)। ⛔ ভুল মান চুপচাপ বাদ — পাতা ভাঙে না; কিছুই না মিললে তাক খালি, অর্ডার হয় না।
 */
final class AShopperFindsFiltersAndSortsTheShelfTest extends TestCase
{
    use RefreshDatabase;

    public function test_search_filters_and_sort_narrow_the_shelf_only(): void
    {
        $this->seed(DemoSeeder::class);
        $company = Company::query()->where('code', 'TDEPOT')->firstOrFail();
        $branch = Branch::query()->where('company_id', $company->id)->where('code', 'MMS')->firstOrFail();
        CompanyContext::set($company->id, $branch->id);
        app(SettingsService::class)->set('commerce.enabled', true);

        $warehouse = Warehouse::query()->where('code', 'WH-MMS')->firstOrFail();
        $stocked = Product::query()->whereNotNull('unit_id')->where('is_active', true)->orderBy('id')->get()
            ->first(fn (Product $p) => bccomp(app(StockService::class)->availableQty($p, $warehouse), '0', 4) > 0);
        $this->assertNotNull($stocked, 'ডেমোতে মজুদের পণ্য নেই');
        $stocked->forceFill(['name_en' => 'Zeta Stocked Leaf', 'brand' => 'Kettle Co'])->save();
        $empty = Product::query()->create(['code' => 'WEB-FIND-EMPTY', 'name_en' => 'Alpha Empty Jar', 'name_bn' => 'Alpha Empty Jar',
            'unit_id' => $stocked->unit_id, 'is_active' => true, 'brand' => 'Jar House']);

        $list = PriceList::query()->create(['code' => 'TWEBFIND', 'name_en' => 'Web', 'is_active' => true]);
        $shop = Storefront::query()->create(['code' => 'WEBFIND', 'name_en' => 'Web Find', 'branch_id' => $branch->id, 'price_list_id' => $list->id,
            'status' => StorefrontStatus::LIVE, 'default_locale' => 'en', 'currency' => 'BDT', 'show_sold_out' => true]);
        $shop->warehouses()->create(['company_id' => $company->id, 'warehouse_id' => $warehouse->id]);
        foreach ([[$stocked, '170'], [$empty, '30']] as [$p, $price]) {
            PriceListItem::query()->create(['price_list_id' => $list->id, 'product_id' => $p->id, 'price' => $price, 'valid_from' => now()->subDay()->toDateString()]);
            StorefrontProduct::query()->create(['storefront_id' => $shop->id, 'product_id' => $p->id, 'published' => true]);
        }

        $page = fn (array $q = []) => $this->get(route('commerce.storefront.show', [$shop->public_id, ...$q]))->assertOk();
        $a = 'id="p-'.$stocked->id.'"';
        $b = 'id="p-'.$empty->id.'"';

        $page()->assertSee($a, false)->assertSee($b, false)->assertSee(__('commerce::checkout.find.label'));

        // ⓘ নাম, কোড বা ব্র্যান্ডে খোঁজা (বড়-ছোট হাতের অক্ষর এক)
        $page(['q' => 'zeta'])->assertSee($a, false)->assertDontSee($b, false);
        $page(['q' => 'web-find-empty'])->assertSee($b, false)->assertDontSee($a, false);
        $page(['q' => 'jar house'])->assertSee($b, false)->assertDontSee($a, false);
        $page(['brand' => 'Kettle Co'])->assertSee($a, false)->assertDontSee($b, false);

        // ⓘ দামের সীমা — দেখানো দামে
        $page(['min' => '100'])->assertSee($a, false)->assertDontSee($b, false);
        $page(['max' => '100'])->assertSee($b, false)->assertDontSee($a, false);

        // ⓘ শুধু মজুদে আছে — মজুদহীনটা বাদ
        $page(['in_stock' => '1'])->assertSee($a, false)->assertDontSee($b, false);

        // ⓘ সাজানো: দাম বেশি থেকে কম, আর নাম
        $high = (string) $page(['sort' => 'price_high'])->getContent();
        $this->assertLessThan(strpos($high, $b), strpos($high, $a), 'বেশি দামেরটা আগে');
        $byName = (string) $page(['sort' => 'name'])->getContent();
        $this->assertLessThan(strpos($byName, $a), strpos($byName, $b), 'Alpha আগে');

        // ⛔ ভুল মান চুপচাপ বাদ — পুরো তাক
        $page(['min' => 'abc', 'sort' => 'evil', 'max' => '-5'])->assertSee($a, false)->assertSee($b, false);

        // ⓘ কিছুই না মিললে তাক খালি, আর কতটা মিলল তা বলা
        $page(['q' => 'nothing-like-this'])->assertDontSee($a, false)->assertDontSee($b, false)
            ->assertSee(__('commerce::checkout.find.count', ['n' => 0, 'of' => 2]));
    }
}
