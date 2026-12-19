<?php

declare(strict_types=1);

namespace Tests\Feature\Modules\Inventory;

use App\Core\Contracts\RefusesAPartialImport;
use App\Core\Services\ImportRunner;
use App\Core\Support\CompanyContext;
use App\Models\Branch;
use App\Models\Company;
use App\Models\User;
use App\Modules\Inventory\Imports\OpeningStockImporter;
use App\Modules\Inventory\Imports\ProductImporter;
use App\Modules\Inventory\Models\Product;
use App\Modules\Inventory\Models\SerialNumber;
use App\Modules\Inventory\Models\StockMovement;
use App\Modules\Inventory\Models\Warehouse;
use App\Modules\Inventory\Services\OpeningStockService;
use App\Modules\MasterData\Models\Unit;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use OpenSpout\Common\Entity\Row;
use OpenSpout\Writer\XLSX\Writer;
use Tests\TestCase;

/**
 * ⭐ দোকানের পুরনো তালিকা এক ফাইলে (MRG, ২১ ডিসেম্বর ২০২৬) — পণ্য (পাইকারি দর, পিসের নম্বর রাখা, নম্বরের ধরন) আর শুরুর
 *   মজুদ প্রতিটা ফোনের IMEI-সহ; নমুনা দুই ভাষায়, নোট সারি পড়া হয় না; Excel (.xlsx) ফাইলও চলে।
 *
 * ⛔ পাহারা: পিসের সংখ্যা = পরিমাণ; একই IMEI দুবার, আগেই খাতায় থাকা নম্বর বা Excel-এর 3.57E+14 হলে ফাইলের কিছুই বসে না।
 */
final class AShopsOldListComesInFromOneExcelFileTest extends TestCase
{
    use RefreshDatabase;

    private const A1 = '356938035643809';

    private const A2 = '356938035643817';

    private const B1 = '860123456789014';

    private const C1 = '356938035643825';

    private Warehouse $store;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(DemoSeeder::class);
        $company = Company::query()->where('code', 'TDEPOT')->firstOrFail();
        $branch = Branch::query()->withoutGlobalScopes()->where('company_id', $company->id)->where('code', 'MMS')->firstOrFail();
        CompanyContext::set($company->id, $branch->id);
        $this->actingAs(User::query()->where('email', 'owner@abos.test')->firstOrFail());

        $this->store = Warehouse::query()->create(['branch_id' => $branch->id, 'code' => 'XL-1', 'name_en' => 'Excel store', 'is_active' => true]);
    }

    private function phone(string $code, string $kind = 'imei'): Product
    {
        return Product::query()->create(['code' => $code, 'name_en' => 'Phone '.$code, 'name_bn' => 'ফোন '.$code,
            'unit_id' => Unit::query()->where('code', 'PCS')->firstOrFail()->id, 'is_active' => true,
            'track_serial' => true, 'serial_kind' => $kind]);
    }

    private function runner(): ImportRunner
    {
        return app(ImportRunner::class);
    }

    private function file(string $body, string $name = 'import.csv'): UploadedFile
    {
        $path = tempnam(sys_get_temp_dir(), 'abos-xl').'-'.$name;
        file_put_contents($path, $body);

        return new UploadedFile($path, $name, 'text/csv', null, true);
    }

    /** @param  list<list<string>>  $rows */
    private function csv(array $rows): UploadedFile
    {
        $out = fopen('php://temp', 'r+');
        foreach ($rows as $row) {
            fputcsv($out, $row, ',', '"', '');
        }
        rewind($out);

        return $this->file((string) stream_get_contents($out));
    }

    private function openingHeader(): array
    {
        return ['product_code', 'warehouse', 'qty', 'unit_cost', 'trx_date', 'batch_no', 'expiry_date', 'imei', 'serial'];
    }

    private function pieces(Product $product): int
    {
        return SerialNumber::query()->where('product_id', $product->id)->count();
    }

    private function brought(Product $product): float
    {
        return (float) StockMovement::query()->where('product_id', $product->id)
            ->where('source_type', OpeningStockService::SOURCE_TYPE)->sum('floor_change');
    }

    // ── নমুনা ─────────────────────────────────────────────────────────

    public function test_the_template_has_both_languages_the_key_and_a_note_row_that_is_not_read(): void
    {
        $csv = $this->runner()->template('opening_stock');

        $this->assertStringStartsWith("\u{FEFF}", $csv);
        $lines = preg_split('/\r?\n/', trim(substr($csv, 3)));
        $header = str_getcsv($lines[0], ',', '"', '');
        $this->assertSame(ImportRunner::headerOf('product_code', OpeningStockImporter::columns()['product_code']), $header[0]);
        $this->assertStringEndsWith('(product_code)', $header[0]);
        $this->assertStringContainsString(' / ', $header[0], '⛔ শিরোনাম দুই ভাষায় নয়।');
        // ⓘ নোটে কমা আছে, তাই CSV ঘরটা উদ্ধৃতিতে — ঘর হিসেবে পড়ে দেখা (Mac রান imp1)
        $note = str_getcsv($lines[1], ',', '"', '');
        $this->assertStringStartsWith('# ', $note[0]);
        $this->assertStringContainsString('Text', $note[0], '⛔ নোটে IMEI কলাম Text রাখার কথা নেই।');

        // ⓘ নমুনাটাই ভরে ফেরত — শিরোনাম চেনা, নোট সারি বাদ
        $phone = $this->phone('XL-PH-0');
        $body = $lines[0]."\n".$lines[1]."\n".implode(',', [$phone->code, $this->store->code, '1', '15000', '', '', '', self::A1, ''])."\n";
        $checked = $this->runner()->check('opening_stock', $this->file("\u{FEFF}".$body));

        $this->assertSame(1, $checked['ok'], json_encode($checked['rows'], JSON_UNESCAPED_UNICODE));
        $this->assertSame(0, $checked['bad'], '⛔ নোট সারিটা পড়া হল।');
    }

    // ── পণ্য ──────────────────────────────────────────────────────────

    /**
     * ⛔ নমুনাটাই ভরে ফেরত দিলে প্রথম কলাম (কোড) হারায় না (mgo-তে হাঁটা, ২১ ডিসেম্বর ২০২৬) — BOM-এর পরে উদ্ধৃতিতে মোড়া
     *   শিরোনাম "(code)" চেনা যেত না, আর পণ্য সিরিজের কোড পেত।
     */
    public function test_the_filled_template_keeps_the_first_column(): void
    {
        $template = $this->runner()->template('product');
        $columns = ProductImporter::columns();
        $values = ['code' => 'XL-BOM-1', 'name_en' => 'Bom Probe', 'unit' => 'PCS'];
        $row = array_map(fn (string $k): string => $values[$k] ?? '', array_keys($columns));

        $result = $this->runner()->run('product', $this->file($template.implode(',', $row)."\n"));

        $this->assertSame(1, $result['imported'], json_encode($result['failed'], JSON_UNESCAPED_UNICODE));
        $this->assertTrue(Product::query()->where('code', 'XL-BOM-1')->exists(), '⛔ নমুনার প্রথম কলাম (কোড) পড়া হয়নি।');
    }

    public function test_products_come_in_with_wholesale_price_and_a_phone_category_keeps_imeis(): void
    {
        $result = $this->runner()->run('product', $this->csv([
            ['code', 'name_en', 'category', 'unit', 'purchase_price', 'sale_price', 'wholesale_price', 'track_serial', 'serial_kind'],
            ['XL-P-1', 'Galaxy A15', 'Mobile Phone', 'PCS', '14000', '16500', '15800', 'yes', ''],
            ['XL-P-2', 'Laptop 14', 'Computer', 'PCS', '50000', '56000', '', 'হ্যাঁ', ''],
            ['XL-P-3', 'Charger', 'Accessories', 'PCS', '200', '350', '300', '', ''],
        ]));

        $this->assertSame(3, $result['imported'], json_encode($result['failed'], JSON_UNESCAPED_UNICODE));

        $a15 = Product::query()->where('code', 'XL-P-1')->firstOrFail();
        $this->assertTrue((bool) $a15->track_serial);
        $this->assertSame('imei', $a15->serial_kind, '⛔ মোবাইল শ্রেণির ফোনে নম্বরের ধরন IMEI হয়নি।');
        $this->assertSame(0, bccomp((string) $a15->wholesale_price, '15800', 2));

        $this->assertSame('serial', Product::query()->where('code', 'XL-P-2')->value('serial_kind'));
        $this->assertFalse((bool) Product::query()->where('code', 'XL-P-3')->value('track_serial'));
    }

    public function test_one_wrong_product_row_keeps_the_whole_list_out(): void
    {
        $result = $this->runner()->run('product', $this->csv([
            ['code', 'name_en', 'unit', 'wholesale_price', 'track_serial', 'serial_kind'],
            ['XL-Q-1', 'Good one', 'PCS', '10', '', ''],
            ['XL-Q-2', 'Bad yes/no', 'PCS', '10', 'maybe', ''],
            ['XL-Q-3', 'Bad kind', 'PCS', '-5', 'yes', 'barcode'],
        ]));

        $this->assertSame(0, $result['imported']);
        $this->assertNotEmpty($result['refused'] ?? '');
        $this->assertSame(0, Product::query()->where('code', 'XL-Q-1')->count(), '⛔ একটা সারি ভুল, অথচ বাকিগুলো বসল।');
    }

    // ── শুরুর মজুদ, প্রতিটা ফোনের IMEI ──────────────────────────────

    public function test_several_phones_on_one_row_and_one_phone_per_row_both_come_in_with_their_imeis(): void
    {
        $a = $this->phone('XL-PH-A');
        $c = $this->phone('XL-PH-C');

        $result = $this->runner()->run('opening_stock', $this->csv([
            $this->openingHeader(),
            [$a->code, $this->store->code, '2', '15000', '', '', '', self::A1.'/'.self::A2.', '.self::B1, ''],
            [$c->code, $this->store->code, '1', '9000', '', '', '', self::C1, 'box-9'],
            [$c->code, $this->store->code, '1', '9000', '', '', '', '356938035643833', ''],
        ]));

        $this->assertSame(3, $result['imported'], json_encode($result['failed'], JSON_UNESCAPED_UNICODE));
        $this->assertSame(2, $this->pieces($a));
        $this->assertSame(2.0, $this->brought($a));
        $first = SerialNumber::query()->numbered(self::A1)->firstOrFail();
        $this->assertSame($first->id, SerialNumber::query()->numbered(self::A2)->value('id'), '⛔ IMEI-২ অন্য পিসে গেল।');
        $this->assertSame($this->store->id, (int) $first->warehouse_id);
        $this->assertSame(OpeningStockService::SOURCE_TYPE, $first->in_source_type);

        $this->assertSame(2, $this->pieces($c));
        $this->assertSame(2.0, $this->brought($c), '⛔ এক পিস এক সারি — দুই সারির মজুদ বসেনি।');
        $this->assertSame(SerialNumber::query()->numbered(self::C1)->value('id'), SerialNumber::query()->numbered('BOX-9')->value('id'));
    }

    public function test_one_phone_per_row_is_placed_once_at_the_average_cost_and_rows_with_other_dates_are_refused(): void
    {
        $d = $this->phone('XL-PH-D');

        // ⓘ দুই ফোন, দুই দর — এক দাখিলা, দর গড়ে (৯,০০০ + ১০,০০০) ÷ ২
        $result = $this->runner()->run('opening_stock', $this->csv([
            $this->openingHeader(),
            [$d->code, $this->store->code, '1', '9000', '', '', '', self::A1, ''],
            [$d->code, $this->store->code, '1', '10000', '', '', '', self::C1, ''],
        ]));
        $this->assertSame(2, $result['imported'], json_encode($result['failed'], JSON_UNESCAPED_UNICODE));
        $this->assertSame(2.0, $this->brought($d));
        $this->assertSame(1, StockMovement::query()->where('product_id', $d->id)->where('source_type', OpeningStockService::SOURCE_TYPE)->count(), '⛔ এক পণ্য-গুদামে দুই দাখিলা।');
        $this->assertSame(0, bccomp((string) DB::table('inv_cost_layers')->where('product_id', $d->id)->value('unit_cost'), '9500', 4));

        // ⛔ একই পণ্য-গুদামে আলাদা তারিখ — কোনটা নেওয়া হবে বলা যায় না, তাই কিছুই নয়
        $e = $this->phone('XL-PH-E');
        $refused = $this->runner()->run('opening_stock', $this->csv([
            $this->openingHeader(),
            [$e->code, $this->store->code, '1', '9000', now()->subDays(2)->toDateString(), '', '', self::A2, ''],
            [$e->code, $this->store->code, '1', '9000', now()->subDay()->toDateString(), '', '', self::B1, ''],
        ]));
        $this->assertSame(0, $refused['imported']);
        $this->assertSame(0.0, $this->brought($e));
    }

    public function test_a_count_mismatch_a_number_twice_or_an_excel_figure_keeps_the_whole_file_out(): void
    {
        $a = $this->phone('XL-PH-M');
        $ok = $this->phone('XL-PH-OK');

        $bad = [
            'count' => [$a->code, $this->store->code, '3', '15000', '', '', '', self::A1.','.self::B1, ''],
            'twice' => [$a->code, $this->store->code, '2', '15000', '', '', '', self::A1.','.self::A1, ''],
            'figure' => [$a->code, $this->store->code, '1', '15000', '', '', '', '3.56938E+14', ''],
            'none' => [$a->code, $this->store->code, '1', '15000', '', '', '', '', ''],
        ];

        foreach ($bad as $why => $row) {
            $result = $this->runner()->run('opening_stock', $this->csv([
                $this->openingHeader(),
                [$ok->code, $this->store->code, '1', '15000', '', '', '', self::C1, ''],
                $row,
            ]));

            $this->assertSame(0, $result['imported'], "⛔ {$why}: ভুল সারি থাকা সত্ত্বেও বসল।");
            $this->assertSame(3, $result['failed'][0]['line'], "⛔ {$why}: ভুলটা সঠিক সারিতে দেখায়নি।");
        }

        $this->assertSame(0, $this->pieces($ok), '⛔ সব-বা-কিছুই-না ভাঙল — ঠিক সারির ফোন খাতায় উঠল।');
        $this->assertSame(0.0, $this->brought($ok));
    }

    public function test_the_same_imei_on_two_rows_or_already_in_the_books_is_refused(): void
    {
        $a = $this->phone('XL-PH-T');

        $twoRows = $this->runner()->check('opening_stock', $this->csv([
            $this->openingHeader(),
            [$a->code, $this->store->code, '1', '15000', '', '', '', self::A1, ''],
            [$a->code, $this->store->code, '1', '15000', '', '', '', self::A1, ''],
        ]));
        $this->assertSame(1, $twoRows['ok']);
        $this->assertSame(1, $twoRows['bad']);
        $this->assertSame(3, $twoRows['rows'][1]['line']);
        $this->assertNotSame([], $twoRows['rows'][1]['errors']);

        $this->runner()->run('opening_stock', $this->csv([
            $this->openingHeader(),
            [$a->code, $this->store->code, '1', '15000', '', '', '', self::A1, ''],
        ]));
        $again = $this->runner()->run('opening_stock', $this->csv([
            $this->openingHeader(),
            [$a->code, $this->store->code, '1', '15000', '', '', '', self::A1, ''],
        ]));

        $this->assertSame(0, $again['imported'], '⛔ খাতায় থাকা IMEI আবার বসল।');
        $this->assertSame(1, $this->pieces($a));
    }

    public function test_a_serial_product_takes_serials_and_refuses_imeis(): void
    {
        $laptop = $this->phone('XL-LT', 'serial');

        $wrong = $this->runner()->check('opening_stock', $this->csv([
            $this->openingHeader(),
            [$laptop->code, $this->store->code, '1', '50000', '', '', '', self::A1, ''],
        ]));
        $this->assertSame(0, $wrong['ok']);

        $result = $this->runner()->run('opening_stock', $this->csv([
            $this->openingHeader(),
            [$laptop->code, $this->store->code, '2', '50000', '', '', '', '', '5CD1234XYZ; 5CD1234XZA'],
        ]));
        $this->assertSame(1, $result['imported'], json_encode($result['failed'], JSON_UNESCAPED_UNICODE));
        $this->assertSame(2, $this->pieces($laptop));
    }

    // ── Excel ফাইল ─────────────────────────────────────────────────────

    public function test_an_xlsx_file_is_read_and_a_number_cell_keeps_every_digit_of_the_imei(): void
    {
        $phone = $this->phone('XL-PH-X');
        $path = tempnam(sys_get_temp_dir(), 'abos-xl').'.xlsx';

        $writer = new Writer();
        $writer->openToFile($path);
        $writer->addRow(Row::fromValues(array_map(
            fn (string $k): string => ImportRunner::headerOf($k, OpeningStockImporter::columns()[$k]),
            $this->openingHeader(),
        )));
        $writer->addRow(Row::fromValues(['# note', '', '', '', '', '', '', '', '']));
        /*
         * ⓘ IMEI সংখ্যা-ঘরে — Excel যেমন রাখে (পুরো ১৫ অঙ্ক)। ⚠️ OpenSpout লেখার সময় PHP-র `precision` (১৪) মানে — তাতে ফাইলেই
         *   3.5693803564381E+14 বসত, যা আসল Excel কখনো লেখে না (mgo হাঁটা, ২১ ডিসেম্বর ২০২৬); তাই লেখার সময়টুকু ১৭।
         */
        $precision = ini_set('precision', '17');
        $writer->addRow(Row::fromValues([$phone->code, $this->store->code, 1, 15000, '', '', '', (float) self::A1, '']));
        $writer->close();
        ini_set('precision', (string) $precision);

        $result = $this->runner()->run('opening_stock', new UploadedFile($path, 'stock.xlsx', null, null, true));

        $this->assertSame(1, $result['imported'], json_encode($result['failed'], JSON_UNESCAPED_UNICODE));
        $this->assertSame($phone->id, (int) SerialNumber::query()->numbered(self::A1)->value('product_id'));
    }

    public function test_the_import_page_opens_with_the_kind_chosen_and_takes_xlsx(): void
    {
        $this->get(route('system_admin.import.index', ['kind' => 'opening_stock']))
            ->assertOk()
            ->assertSee("kind: 'opening_stock'", false)
            ->assertSee('.xlsx', false);

        $this->get(route('inventory.product.index'))->assertOk()->assertSee('data-product-import', false);
        $this->get(route('inventory.stock.opening'))->assertOk()->assertSee('data-opening-template', false);

        $this->assertInstanceOf(RefusesAPartialImport::class, app(ProductImporter::class));
    }
}
