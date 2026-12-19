<?php

declare(strict_types=1);

namespace Tests\Feature\Modules\Inventory;

use App\Core\Services\ImportRunner;
use App\Core\Support\CompanyContext;
use App\Models\Company;
use App\Models\User;
use App\Modules\Inventory\Imports\PriceUpdateImporter;
use App\Modules\Inventory\Models\Product;
use App\Modules\MasterData\Models\ProductCategory;
use App\Modules\MasterData\Models\Unit;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * ⭐ আগে থেকে থাকা পণ্যের দাম একসাথে, Excel দিয়ে (MRG, ২১ ডিসেম্বর ২০২৬; [[PriceUpdateImporter]])।
 *
 * ⛔ পাহারা: নমুনায় এখনকার দাম ভরা, শ্রেণিতে ছাঁকা; খালি ঘর = বদল নেই; শূন্য, অচেনা কোড বা একই পণ্য দুবার হলে ফাইলের কোনো দামই
 *   বদলায় না; বিক্রয় আর পাইকারি দাম [[SalesPriceSetter]] দিয়ে (অডিটে আগের → নতুন); কেনা দাম কেবল পণ্যের ঘর — খরচ-স্তর অটুট;
 *   যাচাইয়ে প্রতি সারিতে "আগে → পরে"।
 */
final class PricesChangeFromOneExcelFileTest extends TestCase
{
    use RefreshDatabase;

    private ProductCategory $phones;

    private Product $a;

    private Product $b;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(DemoSeeder::class);
        $company = Company::query()->where('code', 'TDEPOT')->firstOrFail();
        CompanyContext::set($company->id, $company->defaultBranch()?->id);
        $this->actingAs(User::query()->where('email', 'owner@abos.test')->firstOrFail());

        $this->phones = ProductCategory::query()->create(['code' => 'PF-PH', 'name_en' => 'Price File Phones', 'is_active' => true]);
        $unit = Unit::query()->where('code', 'PCS')->firstOrFail()->id;
        $this->a = Product::query()->create(['code' => 'PF-A', 'name_en' => 'Price A', 'barcode' => '2000000000017', 'unit_id' => $unit,
            'category_id' => $this->phones->id, 'sale_price' => '700', 'wholesale_price' => '650', 'purchase_price' => '600', 'is_active' => true]);
        $this->b = Product::query()->create(['code' => 'PF-B', 'name_en' => 'Price B', 'unit_id' => $unit,
            'sale_price' => '120', 'purchase_price' => '100', 'is_active' => true]);
    }

    private function runner(): ImportRunner
    {
        return app(ImportRunner::class);
    }

    /** @param  list<array<string, string>>  $rows */
    private function file(array $rows): UploadedFile
    {
        $columns = PriceUpdateImporter::columns();
        $out = fopen('php://temp', 'r+');
        fputcsv($out, array_keys($columns), ',', '"', '');
        foreach ($rows as $row) {
            fputcsv($out, array_map(fn (string $k): string => $row[$k] ?? '', array_keys($columns)), ',', '"', '');
        }
        rewind($out);
        $path = tempnam(sys_get_temp_dir(), 'abos-price').'.csv';
        file_put_contents($path, (string) stream_get_contents($out));

        return new UploadedFile($path, 'prices.csv', 'text/csv', null, true);
    }

    public function test_the_sample_comes_filled_with_todays_prices_and_a_category_narrows_it(): void
    {
        $this->assertArrayHasKey('price_update', $this->runner()->available());

        $all = $this->runner()->template('price_update');
        $this->assertStringContainsString('PF-A,2000000000017,"Price A",700,650,600', str_replace("\r", '', $all));
        $this->assertStringContainsString('PF-B', $all);

        $narrow = $this->get(route('system_admin.import.template', ['kind' => 'price_update', 'category' => (string) $this->phones->id]))
            ->assertOk()->streamedContent();
        $this->assertStringContainsString('PF-A', $narrow);
        $this->assertStringNotContainsString('PF-B', $narrow, '⛔ শ্রেণির ছাঁকনি কাজ করেনি।');

        // ⓘ নমুনাটাই অপরিবর্তিত ফেরত দিলে কিছুই বদলায় না, ভুলও নয়
        $path = tempnam(sys_get_temp_dir(), 'abos-price').'.csv';
        file_put_contents($path, $narrow);
        $checked = $this->runner()->check('price_update', new UploadedFile($path, 'p.csv', 'text/csv', null, true));
        $this->assertSame(0, $checked['bad'], json_encode($checked['rows'], JSON_UNESCAPED_UNICODE));
        // ⓘ বদলহীন সারি পাতায় আসে না, কেবল গোনা
        $this->assertSame(1, $checked['unchanged']);
        $this->assertSame([], $checked['rows']);
    }

    public function test_prices_change_through_the_one_door_and_the_stock_cost_stays(): void
    {
        $layers = DB::table('inv_cost_layers')->where('product_id', $this->a->id)->get()->toArray();

        $checked = $this->runner()->check('price_update', $this->file([
            ['code' => 'PF-A', 'sale_price' => '750', 'wholesale_price' => '', 'purchase_price' => '620'],
            ['barcode' => '', 'code' => 'PF-B', 'wholesale_price' => '110'],
        ]));
        $this->assertSame(2, $checked['ok']);
        $this->assertStringContainsString('700 → 750', $checked['rows'][0]['preview'], '⛔ যাচাইয়ে আগে → পরে নেই।');
        $this->assertStringContainsString('600 → 620', $checked['rows'][0]['preview']);
        $this->assertStringContainsString('- → 110', $checked['rows'][1]['preview']);
        $this->assertSame('700.0000', (string) $this->a->fresh()->sale_price, '⛔ যাচাইয়েই দাম বদলাল।');

        $result = $this->runner()->run('price_update', $this->file([
            ['code' => 'PF-A', 'sale_price' => '750', 'wholesale_price' => '', 'purchase_price' => '620'],
            ['code' => 'PF-B', 'wholesale_price' => '110'],
        ]));
        $this->assertSame(2, $result['imported'], json_encode($result['failed'], JSON_UNESCAPED_UNICODE));

        $a = $this->a->fresh();
        $this->assertSame(0, bccomp((string) $a->sale_price, '750', 4));
        $this->assertSame(0, bccomp((string) $a->wholesale_price, '650', 4), '⛔ খালি ঘরে পাইকারি দাম বদলাল।');
        $this->assertSame(0, bccomp((string) $a->purchase_price, '620', 4));
        $this->assertSame(0, bccomp((string) $this->b->fresh()->sale_price, '120', 4), '⛔ খালি ঘরে বিক্রয় দাম বদলাল।');
        $this->assertSame(0, bccomp((string) $this->b->fresh()->wholesale_price, '110', 4));

        $this->assertDatabaseHas('audit_trails', ['auditable_id' => $a->id, 'action' => 'price_changed',
            'reason' => __('inventory::message.price_changed', ['old' => '700', 'new' => '750', 'paper' => __('inventory::price_file.paper')])]);
        $this->assertEquals($layers, DB::table('inv_cost_layers')->where('product_id', $this->a->id)->get()->toArray(), '⛔ খরচ-স্তরে হাত পড়ল।');
    }

    public function test_a_zero_an_unknown_code_or_a_product_twice_changes_no_price(): void
    {
        $bad = [
            'zero' => ['code' => 'PF-B', 'sale_price' => '0'],
            'unknown' => ['code' => 'NO-SUCH', 'sale_price' => '10'],
            'twice' => ['barcode' => '2000000000017', 'sale_price' => '10'],
            'excel barcode' => ['barcode' => '2E+12', 'sale_price' => '10'],
            'not a number' => ['code' => 'PF-B', 'sale_price' => '1,200'],
        ];

        foreach ($bad as $why => $row) {
            $result = $this->runner()->run('price_update', $this->file([
                ['code' => 'PF-A', 'sale_price' => '999'],
                $row,
            ]));

            $this->assertSame(0, $result['imported'], "⛔ {$why}: ভুল সারি থাকা সত্ত্বেও বসল।");
            $this->assertSame([3], array_column($result['failed'], 'line'), "⛔ {$why}: ভুলটা ঠিক সারিতে দেখায়নি।");
        }

        $this->assertSame(0, bccomp((string) $this->a->fresh()->sale_price, '700', 4), '⛔ সব-বা-কিছুই-না ভাঙল।');
    }

    public function test_the_product_list_carries_the_button_and_the_import_page_the_filters(): void
    {
        $this->get(route('inventory.product.index'))->assertOk()->assertSee('data-price-file', false);

        $this->get(route('system_admin.import.index', ['kind' => 'price_update', 'category' => (string) $this->phones->id]))
            ->assertOk()
            ->assertSee('data-prefill-form="price_update"', false)
            ->assertSee('Price File Phones');
    }
}
