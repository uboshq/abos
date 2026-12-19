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
use App\Modules\Commerce\Services\ProductFeed;
use App\Modules\Commerce\Support\StorefrontStatus;
use App\Modules\Inventory\Models\Product;
use App\Modules\Inventory\Models\Warehouse;
use App\Modules\MasterData\Models\PriceList;
use App\Modules\Sales\Models\PriceListItem;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * ⭐ গ্যাপ ৬৭ — একই ফিড CSV-তে: চাবি ছাড়া 404; কলাম XML-এর নামে; মজুদ আছে = in_stock, নেই = out_of_stock, আগাম = preorder আর তারিখ;
 *    স্প্রেডশিটে সূত্র হয়ে চলে এমন শুরু (=) নিষ্ক্রিয়; দোকানে "কেবল মজুদে আছে" চালু হলে XML আর CSV দুটোতেই কেবল মজুদের পণ্য।
 */
final class TheShopFeedComesAsCsvAndCanListOnlyWhatIsInStockTest extends TestCase
{
    use RefreshDatabase;

    public function test_csv_feed_and_the_in_stock_only_switch(): void
    {
        $this->seed(DemoSeeder::class);
        $company = Company::query()->where('code', 'TDEPOT')->firstOrFail();
        $branch = Branch::query()->where('company_id', $company->id)->where('code', 'MMS')->firstOrFail();
        CompanyContext::set($company->id, $branch->id);
        app(SettingsService::class)->set('commerce.enabled', true);

        $warehouse = Warehouse::query()->where('code', 'WH-MMS')->firstOrFail();
        $tea = Product::query()->where('name_en', 'Premium Tea 250gm')->firstOrFail();
        $empty = Product::query()->create(['code' => 'FCSV-0', 'name_en' => '=HYPERLINK("x")', 'name_bn' => 'Empty', 'unit_id' => $tea->unit_id, 'is_active' => true]);
        $soon = Product::query()->create(['code' => 'FCSV-P', 'name_en' => 'Coming Tea', 'name_bn' => 'Coming Tea', 'unit_id' => $tea->unit_id, 'is_active' => true]);
        $list = PriceList::query()->create(['code' => 'TWEBFC', 'name_en' => 'Web', 'is_active' => true]);
        foreach ([$tea, $empty, $soon] as $p) {
            PriceListItem::query()->create(['price_list_id' => $list->id, 'product_id' => $p->id, 'price' => '170', 'valid_from' => now()->subDay()->toDateString()]);
        }
        $shop = Storefront::query()->create(['code' => 'WEBFC', 'name_en' => 'Web Feed CSV', 'branch_id' => $branch->id, 'price_list_id' => $list->id,
            'status' => StorefrontStatus::LIVE, 'default_locale' => 'en', 'currency' => 'BDT', 'show_sold_out' => true]);
        $shop->forceFill(['feed_token' => str_repeat('f', 40)])->save();
        $shop->warehouses()->create(['company_id' => $company->id, 'warehouse_id' => $warehouse->id]);
        StorefrontProduct::query()->create(['storefront_id' => $shop->id, 'product_id' => $tea->id, 'published' => true]);
        StorefrontProduct::query()->create(['storefront_id' => $shop->id, 'product_id' => $empty->id, 'published' => true]);
        StorefrontProduct::query()->create(['storefront_id' => $shop->id, 'product_id' => $soon->id, 'published' => true,
            'advance_mode' => StorefrontProduct::PREORDER, 'available_on' => now()->addDays(10)->toDateString()]);

        $this->get('/store/'.$shop->public_id.'/feed/'.str_repeat('a', 40).'.csv')->assertNotFound();

        $csv = (string) $this->get(route('commerce.storefront.feed_csv', [$shop->public_id, $shop->feed_token]))->assertOk()
            ->assertHeader('Content-Type', 'text/csv; charset=UTF-8')->getContent();
        $rows = array_map(fn ($l) => str_getcsv($l, ',', '"', ''), array_values(array_filter(explode("\n", $csv))));
        $this->assertSame(ProductFeed::COLUMNS, $rows[0]);
        $by = collect(array_slice($rows, 1))->keyBy(0);
        $col = fn (string $name) => array_search($name, ProductFeed::COLUMNS, true);

        $this->assertSame('in_stock', $by[$tea->code][$col('availability')]);
        $this->assertSame('170.00 BDT', $by[$tea->code][$col('price')]);
        $this->assertSame('out_of_stock', $by['FCSV-0'][$col('availability')]);
        $this->assertStringStartsWith("'=", $by['FCSV-0'][$col('title')], '⛔ সূত্র হয়ে চলে না');
        $this->assertSame('preorder', $by['FCSV-P'][$col('availability')]);
        $this->assertStringStartsWith(now()->addDays(10)->toDateString(), $by['FCSV-P'][$col('availability_date')]);

        // ⓘ কেবল মজুদে আছে — XML আর CSV দুটোতেই
        $shop->forceFill(['feed_in_stock_only' => true])->save();
        $csv = (string) $this->get(route('commerce.storefront.feed_csv', [$shop->public_id, $shop->feed_token]))->assertOk()->getContent();
        $this->assertStringContainsString($tea->code, $csv);
        $this->assertStringNotContainsString('FCSV-0', $csv);
        $this->assertStringNotContainsString('FCSV-P', $csv);
        $xml = (string) $this->get(route('commerce.storefront.feed', [$shop->public_id, $shop->feed_token]))->assertOk()->getContent();
        $this->assertStringContainsString('<g:id>'.$tea->code.'</g:id>', $xml);
        $this->assertStringNotContainsString('FCSV-', $xml);

        // ⓘ কর্মীর পাতায় CSV ঠিকানা
        $this->actingAs(User::query()->where('email', 'owner@abos.test')->firstOrFail());
        $this->get(route('commerce.shop.edit', $shop))->assertOk()->assertSee('data-feed-csv', false);
    }
}
