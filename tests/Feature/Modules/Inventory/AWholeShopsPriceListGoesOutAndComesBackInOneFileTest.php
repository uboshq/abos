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
use App\Modules\Supplier\Imports\SupplierImporter;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

/**
 * ⭐ দোকানের পুরো দামের তালিকা এক ফাইলে — নামানো, বদলানো, তোলা (MRG, ২১ ডিসেম্বর ২০২৬: ~২,৭৫৮ পণ্য, আর ২,০০০ সারির সীমায়
 *   একবারে হত না; [[PriceUpdateImporter::MAX_ROWS]] = ১০,০০০, অন্য ধরন [[ImportRunner::MAX_ROWS]]-এই)।
 *
 * ⛔ পাহারা: ৩,০০০ পণ্যের নমুনা পুরোটা আসে, একটাও বাদ বা দুবার নয়; যাচাইয়ের পাতায় কেবল বদলের আর ভুলের সারি, বাকিটা গোনা;
 *   বদলের সারিও [[ImportRunner::SHOWN_ROWS]]-এর বেশি পাতায় নয়; এক সারি ভুল হলে ৩,০০০-এর একটা দামও বদলায় না; ঠিক ফাইলে সব
 *   একসাথে বসে; ১০,০০০ ছাড়ালে কিছুই বসে না; সরবরাহকারীর মতো অন্য ধরনের সীমা ২,০০০-ই।
 */
final class AWholeShopsPriceListGoesOutAndComesBackInOneFileTest extends TestCase
{
    use RefreshDatabase;

    private const COUNT = 3000;

    private ProductCategory $big;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(DemoSeeder::class);
        $company = Company::query()->where('code', 'TDEPOT')->firstOrFail();
        CompanyContext::set($company->id, $company->defaultBranch()?->id);
        $this->actingAs(User::query()->where('email', 'owner@abos.test')->firstOrFail());

        $this->big = ProductCategory::query()->create(['code' => 'BIG-CAT', 'name_en' => 'Big Price List', 'is_active' => true]);
        $first = Product::query()->create(['code' => 'BIG-0001', 'name_en' => 'Big 0001',
            'unit_id' => Unit::query()->where('code', 'PCS')->firstOrFail()->id, 'category_id' => $this->big->id,
            'sale_price' => '100', 'purchase_price' => '80', 'is_active' => true]);

        // ⓘ বাকি ২,৯৯৯টা প্রথমটার কাঁচা সারি থেকে — মডেল ধরে তৈরি করলে টেস্টটাই মিনিট খেত
        $raw = (array) DB::table('inv_products')->where('id', $first->id)->first();
        unset($raw['id']);
        foreach (array_chunk(range(2, self::COUNT), 500) as $chunk) {
            DB::table('inv_products')->insert(array_map(fn (int $n): array => [
                ...$raw,
                'code' => sprintf('BIG-%04d', $n),
                'name_en' => sprintf('Big %04d', $n),
                'public_id' => (string) Str::uuid7(),
            ], $chunk));
        }
    }

    private function runner(): ImportRunner
    {
        return app(ImportRunner::class);
    }

    /** @return list<list<string>> নমুনার পণ্য-সারি (শিরোনাম আর নোট বাদে) */
    private function downloaded(): array
    {
        $csv = $this->get(route('system_admin.import.template', ['kind' => 'price_update', 'category' => (string) $this->big->id]))
            ->assertOk()->streamedContent();
        $this->assertStringStartsWith("\u{FEFF}", $csv);

        $lines = array_values(array_filter(explode("\n", str_replace("\r", '', $csv)), fn (string $l): bool => $l !== ''));

        return array_map(fn (string $l): array => str_getcsv($l, ',', '"', ''), array_slice($lines, 2));
    }

    /** @param  list<list<string>>  $rows */
    private function file(array $rows): UploadedFile
    {
        $out = fopen('php://temp', 'r+');
        fputcsv($out, array_keys(PriceUpdateImporter::columns()), ',', '"', '');
        foreach ($rows as $row) {
            fputcsv($out, $row, ',', '"', '');
        }
        rewind($out);
        $path = tempnam(sys_get_temp_dir(), 'abos-bigprice').'.csv';
        file_put_contents($path, (string) stream_get_contents($out));
        fclose($out);

        return new UploadedFile($path, 'prices.csv', 'text/csv', null, true);
    }

    private function sale(string $code): string
    {
        return (string) Product::query()->where('code', $code)->value('sale_price');
    }

    public function test_three_thousand_prices_go_out_and_come_back_in_one_file(): void
    {
        $this->assertSame(10000, ImportRunner::maxRowsFor(PriceUpdateImporter::class));
        $this->assertSame(ImportRunner::MAX_ROWS, ImportRunner::maxRowsFor(SupplierImporter::class), '⛔ অন্য ধরনের সীমা বদলাল।');

        $rows = $this->downloaded();
        $this->assertCount(self::COUNT, $rows, '⛔ নমুনায় সব পণ্য আসেনি।');
        $codes = array_column($rows, 0);
        $this->assertCount(self::COUNT, array_unique($codes), '⛔ নমুনায় একই পণ্য দুবার।');
        // ⓘ শেষের ঘর রং (মালিক, ২০ ডিসেম্বর ২০২৬; [[PriceUpdateImporter::columns()]]) — খালি মানে বদলায় না
        $this->assertSame(['BIG-0001', '', 'Big 0001', '100', '', '80', ''], $rows[0]);

        // প্রতি দশম পণ্যের দাম ১০০ → ১৫০
        $changed = $rows;
        foreach ($changed as $i => $row) {
            if (($i + 1) % 10 === 0) {
                $changed[$i][3] = '150';
            }
        }

        $checked = $this->runner()->check('price_update', $this->file($changed));
        $this->assertSame(self::COUNT, $checked['ok']);
        $this->assertSame(0, $checked['bad']);
        $this->assertFalse($checked['truncated']);
        $this->assertSame(2700, $checked['unchanged'], '⛔ বদলহীন সারি গোনা হয়নি।');
        $this->assertCount(300, $checked['rows'], '⛔ যাচাইয়ের পাতায় বদলহীন সারিও এল।');
        $this->assertSame(0, $checked['hidden']);
        $this->assertStringContainsString('100 → 150', $checked['rows'][0]['preview']);
        $this->assertSame('BIG-0010', $checked['rows'][0]['data']['code']);

        // ⛔ শেষ সারিতে একটা শূন্য — ৩,০০০-এর একটা দামও বদলায় না
        $broken = $changed;
        $broken[self::COUNT - 1][3] = '0';
        $refused = $this->runner()->run('price_update', $this->file($broken));
        $this->assertSame(0, $refused['imported']);
        $this->assertSame(self::COUNT + 1, $refused['failed'][0]['line']);
        $this->assertSame(0, bccomp($this->sale('BIG-0010'), '100', 4), '⛔ ভুল ফাইলের অর্ধেক বসে গেল।');

        $result = $this->runner()->run('price_update', $this->file($changed));
        $this->assertSame(self::COUNT, $result['imported'], json_encode($result['failed'], JSON_UNESCAPED_UNICODE));
        $this->assertSame(0, bccomp($this->sale('BIG-0010'), '150', 4));
        $this->assertSame(0, bccomp($this->sale('BIG-3000'), '150', 4));
        $this->assertSame(0, bccomp($this->sale('BIG-0001'), '100', 4), '⛔ বদল-না-থাকা দাম বদলাল।');
        $this->assertSame(300, Product::query()->where('category_id', $this->big->id)->where('sale_price', '150')->count());
    }

    public function test_the_check_page_shows_at_most_its_share_of_changed_rows_and_counts_the_rest(): void
    {
        $rows = $this->downloaded();
        foreach ($rows as $i => $row) {
            $rows[$i][3] = '101';
        }

        $checked = $this->runner()->check('price_update', $this->file($rows));
        $this->assertSame(self::COUNT, $checked['ok']);
        $this->assertCount(ImportRunner::SHOWN_ROWS, $checked['rows'], '⛔ সব বদলের সারি পাতায় এল — ১০,০০০ সারিতে পাতা ভারী।');
        $this->assertSame(self::COUNT - ImportRunner::SHOWN_ROWS, $checked['hidden']);

        // ⓘ ভুলের সারি গোনার বাইরে থাকে না — পাতা ভরে গেলেও "ভুল" সংখ্যায় আসে
        $rows[self::COUNT - 1][3] = 'abc';
        $bad = $this->runner()->check('price_update', $this->file($rows));
        $this->assertSame(1, $bad['bad']);
    }

    public function test_over_ten_thousand_rows_nothing_is_read_in(): void
    {
        $rows = array_fill(0, PriceUpdateImporter::MAX_ROWS + 1, ['BIG-0001', '', '', '120', '', '']);

        $checked = $this->runner()->check('price_update', $this->file($rows));
        $this->assertTrue($checked['truncated']);
        $this->assertSame(PriceUpdateImporter::MAX_ROWS, $checked['max']);

        try {
            $this->runner()->run('price_update', $this->file($rows));
            $this->fail('⛔ ১০,০০০ ছাড়ানো ফাইল থামল না।');
        } catch (ValidationException $e) {
            $this->assertSame(__('core.import.too_many_rows', ['max' => number_format(PriceUpdateImporter::MAX_ROWS)]), $e->errors()['file'][0]);
        }
        $this->assertSame(0, bccomp($this->sale('BIG-0001'), '100', 4));
    }
}
