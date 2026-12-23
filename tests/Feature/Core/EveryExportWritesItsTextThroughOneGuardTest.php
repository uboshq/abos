<?php

declare(strict_types=1);

namespace Tests\Feature\Core;

use App\Core\Services\ImportRunner;
use App\Core\Support\CompanyContext;
use App\Core\Support\SpreadsheetCell;
use App\Models\Company;
use App\Models\User;
use App\Modules\Inventory\Imports\PriceUpdateImporter;
use App\Modules\Inventory\Models\Product;
use App\Modules\MasterData\Models\ProductCategory;
use App\Modules\MasterData\Models\Unit;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Tests\TestCase;

/**
 * ⛔ CSV/Excel সূত্র-ইনজেকশন (OWASP CSV Injection) — Excel-এ খোলে এমন প্রতিটা ফাইলে মানুষের লেখা ঘর সূত্র হয়ে চলে না।
 *
 * ⓘ আগে: তালিকা/রিপোর্ট ([[ListExport]]) পাহারায় ছিল, কিন্তু হাতে লেখা fputcsv-এর অর্ধেক নয় — Excel নমুনার আগে-ভরা সারি
 *   (পণ্যের নাম, রং), কোম্পানির পূর্ণ রপ্তানি, প্ল্যাটফর্মের কোম্পানি-তালিকা, মেইল-ঠিকানার তালিকা, SalesIntel কোডের শিট; আর বেতনের দুই
 *   ফাইল সূত্রের অক্ষর কেটে ফেলত ("-Rahim" হয়ে যেত "Rahim")। এখন সব এক নিয়মে, এক জায়গায় ([[SpreadsheetCell]])।
 * ⛔ পাহারা: নিয়মটা (লেখায় ', অঙ্কে কখনো নয়), প্রতিটা fputcsv/হাতে-লেখা CSV ফাইল সেই নিয়ম ধরে, আর আসল একটা নমুনায়
 *   "=HYPERLINK(...)" নামের পণ্য লেখা হয়ে বেরোয় — আর ফাইলটা ফেরত এলে ' উঠে যায়, কোনো বদল দেখায় না।
 */
final class EveryExportWritesItsTextThroughOneGuardTest extends TestCase
{
    use RefreshDatabase;

    /** ⓘ CSV লেখে কিন্তু রপ্তানি নয় — কারণসহ */
    private const NOT_AN_EXPORT = [
        'app/Modules/SalesIntel/Services/Connect/XlsxToCsv.php' => 'তোলা xlsx-কে CSV বানায় পড়ার জন্য — ফাইলটা কাউকে দেওয়া হয় না',
    ];

    /** ⓘ fputcsv ছাড়াই, হাতে CSV জোড়া লাগায় */
    private const HAND_WRITTEN = [
        'app/Modules/Accounts/Services/VoucherBankFile.php',
        'app/Modules/Hr/Services/PayrollService.php',
        'app/Modules/Hr/Services/HeldWages.php',
        'app/Modules/Hr/Http/Controllers/PayrollController.php',
    ];

    public function test_text_that_starts_like_a_formula_becomes_text_and_numbers_stay_numbers(): void
    {
        foreach (['=HYPERLINK("http://evil.test","Pay")', '+7', '-2+3', '@SUM(1+1)', "\t=1", "\r=1", ' =1+1', '-Rahim'] as $formula) {
            $this->assertSame("'".$formula, SpreadsheetCell::text($formula), '⛔ সূত্র ঘরে চলবে: '.json_encode($formula));
            $this->assertSame($formula, SpreadsheetCell::unguard(SpreadsheetCell::text($formula)), '⛔ ফেরার পথে আসল লেখা ফিরল না');
        }

        foreach (['Rahim Traders', '-500.00', '-1,23,456.00', '-12.5%', '1234567890', '', 'রহিম'] as $plain) {
            $this->assertSame($plain, SpreadsheetCell::text($plain), '⛔ সাধারণ ঘর বা অঙ্ক বদলাল: '.json_encode($plain));
        }
        $this->assertSame('', SpreadsheetCell::text(null));
        $this->assertSame("'nothing", SpreadsheetCell::unguard("'nothing"), "⛔ মানুষের নিজের ' মুছে গেল");

        // ⓘ ফোনের ঘর — কেবল অঙ্ক আর ফাঁকা হলে ' ছাড়া (সূত্র চালাতে পারে না); অন্য কিছু থাকলে একই পাহারা
        $this->assertSame('+880 1711 450921', SpreadsheetCell::phone('+880 1711 450921'));
        $this->assertSame("'+880=1", SpreadsheetCell::phone('+880=1'));
        $this->assertSame("'=HYPERLINK(\"x\")", SpreadsheetCell::phone('=HYPERLINK("x")'));

        // ⛔ অঙ্কের ঘর ছোঁয়া হয় না — int/float/null যেমন আছে
        $this->assertSame([-5, 1.5, null, "'=1", 'ok'], SpreadsheetCell::row([-5, 1.5, null, '=1', 'ok']));
    }

    public function test_every_file_that_writes_a_csv_goes_through_the_guard(): void
    {
        $files = [];
        $it = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator(base_path('app'), \FilesystemIterator::SKIP_DOTS));
        foreach ($it as $file) {
            if ($file->getExtension() !== 'php') {
                continue;
            }
            $source = (string) file_get_contents($file->getPathname());
            if (str_contains($source, 'fputcsv(')) {
                $files[] = str_replace('\\', '/', substr($file->getPathname(), strlen(base_path()) + 1));
            }
        }

        $this->assertGreaterThan(10, count($files), 'খোঁজাটাই কিছু পেল না');

        $loose = [];
        foreach ([...$files, ...self::HAND_WRITTEN] as $path) {
            if (isset(self::NOT_AN_EXPORT[$path])) {
                continue;
            }
            if (! str_contains((string) file_get_contents(base_path($path)), 'SpreadsheetCell')) {
                $loose[] = $path;
            }
        }

        $this->assertSame([], $loose, '⛔ এই ফাইলগুলো CSV লেখে কিন্তু সূত্র-পাহারা ([[SpreadsheetCell]]) ছাড়া');
    }

    public function test_a_product_named_like_a_formula_leaves_the_template_as_text_and_comes_back_unchanged(): void
    {
        $this->seed(DemoSeeder::class);
        $company = Company::query()->where('code', 'TDEPOT')->firstOrFail();
        CompanyContext::set($company->id, $company->defaultBranch()?->id);
        $this->actingAs(User::query()->where('email', 'owner@abos.test')->firstOrFail());

        $category = ProductCategory::query()->create(['code' => 'CSV-INJ', 'name_en' => 'Formula names', 'is_active' => true]);
        Product::query()->create(['code' => 'CSV-0001', 'name_en' => '=HYPERLINK("http://evil.test","Pay")', 'variant_label' => '+Red',
            'unit_id' => Unit::query()->where('code', 'PCS')->firstOrFail()->id, 'category_id' => $category->id,
            'sale_price' => '100', 'purchase_price' => '80', 'is_active' => true]);

        $csv = $this->get(route('system_admin.import.template', ['kind' => 'price_update', 'category' => (string) $category->id]))
            ->assertOk()->streamedContent();
        $lines = array_values(array_filter(explode("\n", str_replace("\r", '', $csv)), fn (string $l): bool => $l !== ''));
        $this->assertCount(3, $lines, 'দৃশ্যটাই বানানো যায়নি — নমুনায় পণ্যের সারি নেই');
        $row = str_getcsv($lines[2], ',', '"', '');

        $this->assertSame('CSV-0001', $row[0]);
        $this->assertSame('\'=HYPERLINK("http://evil.test","Pay")', $row[2], '⛔ নামের ঘরে সূত্র — এক্সেলে খুললে চলত');
        $this->assertSame('100', $row[3], '⛔ দামের ঘর লেখা হয়ে গেল');
        $this->assertSame("'+Red", $row[6], '⛔ রঙের ঘরে সূত্র');

        // ⓘ একই ফাইল ফেরত — ' উঠে যায়, তাই রং "বদলেছে" বলে না
        $out = fopen('php://temp', 'r+');
        fputcsv($out, array_keys(PriceUpdateImporter::columns()), ',', '"', '');
        fputcsv($out, $row, ',', '"', '');
        rewind($out);
        $path = tempnam(sys_get_temp_dir(), 'abos-csvinj').'.csv';
        file_put_contents($path, (string) stream_get_contents($out));
        fclose($out);

        $checked = app(ImportRunner::class)->check('price_update', new UploadedFile($path, 'prices.csv', 'text/csv', null, true));
        $this->assertSame(0, $checked['bad'], json_encode($checked['rows'], JSON_UNESCAPED_UNICODE));
        $this->assertSame(1, $checked['unchanged'], "⛔ পাহারার ' ফেরার পথে থেকে গেল — রং বদল দেখাল");
    }
}
