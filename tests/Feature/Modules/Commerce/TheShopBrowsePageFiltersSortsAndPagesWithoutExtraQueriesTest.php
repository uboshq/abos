<?php

declare(strict_types=1);

namespace Tests\Feature\Modules\Commerce;

use App\Core\Services\SettingsService;
use App\Core\Support\CompanyContext;
use App\Models\Branch;
use App\Models\Company;
use App\Modules\Commerce\Http\Controllers\StorefrontController;
use App\Modules\Commerce\Models\Storefront;
use App\Modules\Commerce\Models\StorefrontProduct;
use App\Modules\Commerce\Support\StorefrontStatus;
use App\Modules\Inventory\Models\Product;
use App\Modules\Inventory\Models\Warehouse;
use App\Modules\MasterData\Models\PriceList;
use App\Modules\Sales\Models\PriceListItem;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * Gap 79: the shop's browse page — search, colour/size, price band, sort, 24 a page, and the same number of queries
 * whether the page holds 5 rows or 24 (no query per row).
 */
final class TheShopBrowsePageFiltersSortsAndPagesWithoutExtraQueriesTest extends TestCase
{
    use RefreshDatabase;

    private Storefront $shop;

    private PriceList $list;

    private Product $tea;

    public function test_filters_sort_and_pages_and_a_bigger_page_costs_no_more_queries(): void
    {
        $this->seed(DemoSeeder::class);
        $company = Company::query()->where('code', 'TDEPOT')->firstOrFail();
        $branch = Branch::query()->where('company_id', $company->id)->where('code', 'MMS')->firstOrFail();
        CompanyContext::set($company->id, $branch->id);
        app(SettingsService::class)->set('commerce.enabled', true);

        $this->tea = Product::query()->where('name_en', 'Premium Tea 250gm')->firstOrFail();
        $this->list = PriceList::query()->create(['code' => 'TWEBBRW', 'name_en' => 'Web', 'is_active' => true]);
        $this->shop = Storefront::query()->create(['code' => 'WEBBRW', 'name_en' => 'Web Browse', 'branch_id' => $branch->id, 'price_list_id' => $this->list->id,
            'status' => StorefrontStatus::LIVE, 'default_locale' => 'en', 'currency' => 'BDT', 'show_sold_out' => true]);
        $this->shop->warehouses()->create(['company_id' => $company->id, 'warehouse_id' => Warehouse::query()->where('code', 'WH-MMS')->value('id')]);

        $model = $this->make('BRW-X1', 'Browse Phone X1', null, null, '1');
        $this->make('BRW-X1-RED', 'Browse Phone X1 Red', (int) $model->id, 'Red', '20000');
        $this->make('BRW-X1-BLU', 'Browse Phone X1 Blue', (int) $model->id, 'Blue', '21000');
        $this->make('BRW-MUG', 'Browse Mug', null, null, '300');
        $this->make('BRW-HID', 'Browse Hidden Lamp', null, null, '500', false);

        $url = fn (array $q = []) => route('commerce.storefront.browse', [$this->shop->public_id, ...$q]);

        // search + colour/size + price band
        $this->get($url(['q' => 'browse phone']))->assertOk()->assertSee('Browse Phone X1 Red')->assertDontSee('Browse Mug');
        $this->get($url(['option' => 'blue']))->assertOk()->assertSee('Browse Phone X1 Blue')->assertDontSee('Browse Phone X1 Red');
        $this->get($url(['min' => '250', 'max' => '20000']))->assertOk()->assertSee('Browse Mug')->assertSee('Browse Phone X1 Red')
            ->assertDontSee('Browse Phone X1 Blue')->assertDontSee('Browse Hidden Lamp');
        // a bad value is dropped quietly, never an error page for a guest
        $this->get($url(['min' => '-5', 'sort' => 'drop table']))->assertOk();

        // sort: price high first
        $body = (string) $this->get($url(['q' => 'browse', 'sort' => 'price_high']))->assertOk()->getContent();
        $this->assertLessThan(strpos($body, 'Browse Mug'), strpos($body, 'Browse Phone X1 Blue'));
        $this->assertLessThan(strpos($body, 'Browse Phone X1 Red'), strpos($body, 'Browse Phone X1 Blue'));

        // the unpublished product is never shown
        $this->get($url())->assertOk()->assertDontSee('Browse Hidden Lamp');

        $small = $this->queriesFor($url(['q' => 'browse']));

        foreach (range(1, 30) as $i) {
            $this->make(sprintf('BRW-N%02d', $i), sprintf('Browse Notebook %02d', $i), null, null, (string) (100 + $i));
        }

        $page = $this->get($url(['q' => 'browse']))->assertOk();
        $this->assertSame(StorefrontController::BROWSE_PER_PAGE, substr_count((string) $page->getContent(), 'data-browse-row='), '24 a page');
        $page->assertSee('page=2', false);
        $this->get($url(['q' => 'browse', 'page' => 2]))->assertOk()->assertSee('data-browse-row=', false);

        $this->assertSame($small, $this->queriesFor($url(['q' => 'browse'])), 'no query per row: 4 rows and 24 rows cost the same');

        // the shop page links here
        $this->get(route('commerce.storefront.show', $this->shop->public_id))->assertOk()->assertSee('data-browse-link', false);
    }

    private function make(string $code, string $name, ?int $of, ?string $label, string $price, bool $published = true): Product
    {
        $product = Product::query()->create(['code' => $code, 'name_en' => $name, 'name_bn' => $name, 'unit_id' => $this->tea->unit_id, 'is_active' => true,
            'variant_of_id' => $of, 'variant_label' => $label]);
        PriceListItem::query()->create(['price_list_id' => $this->list->id, 'product_id' => $product->id, 'price' => $price, 'valid_from' => now()->subDay()->toDateString()]);
        StorefrontProduct::query()->create(['storefront_id' => $this->shop->id, 'product_id' => $product->id, 'published' => $published]);

        return $product;
    }

    private function queriesFor(string $url): int
    {
        $this->get($url)->assertOk();
        DB::flushQueryLog();
        DB::enableQueryLog();
        $this->get($url)->assertOk();
        $n = count(DB::getQueryLog());
        DB::disableQueryLog();

        return $n;
    }
}
