<?php

declare(strict_types=1);

namespace Tests\Feature\Modules\Purchase;

use App\Core\Support\CompanyContext;
use App\Models\Company;
use App\Models\User;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Testing\TestResponse;
use OpenSpout\Common\Entity\Row;
use OpenSpout\Writer\XLSX\Writer;
use Tests\TestCase;
use ZipArchive;

/**
 * ⭐ সাপ্লায়ারের IMEI-তালিকা সরাসরি Excel থেকে — মালিকের "ওকে", 12 Dec 2026 ([[SupplierPieceFile]])।
 *
 * দাবি:
 * - মাথার সারি ওপরের কয়েক লাইনের নিচে হলেও চেনা: IMEI, IMEI 2, রং; Excel-এর সংখ্যা-রাখা 15 অঙ্কের IMEI হুবহু।
 * - কেবল প্রথম শিট; বাংলা শিরোনাম ("সিরিয়াল", "রং") চলে; ভুল নম্বরের সারি বাদ, গোনা হয়।
 * - ফেরে: IMEI শিরোনাম নেই, সূত্র (formula), 5000-র বেশি পিস, ম্যাক্রো (ভেতরে VBA), .xlsx নয় এমন ফাইল।
 * - কাউন্টারের চাবি ছাড়া দরজা বন্ধ; পাতা নতুন দরজার ঠিকানা আর .xlsx নেওয়ার ঘর পায়।
 */
final class ASupplierExcelListReadsStraightInTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    /** @var list<string> */
    private array $files = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DemoSeeder::class);
        $company = Company::query()->where('code', 'TDEPOT')->firstOrFail();
        CompanyContext::set($company->id, $company->defaultBranch()?->id);
        $this->owner = User::query()->where('email', 'owner@abos.test')->firstOrFail();
        $this->actingAs($this->owner);
    }

    protected function tearDown(): void
    {
        foreach ($this->files as $f) {
            @unlink($f);
        }
        CompanyContext::clear();
        parent::tearDown();
    }

    public function test_the_list_is_read_under_its_heading_with_whole_imeis(): void
    {
        $file = $this->xlsx([[
            ['Supplier: Apollo Distribution'],
            ['Invoice 12-12-2026'],
            ['SL', 'IMEI 1', 'IMEI 2', 'Colour'],
            [1, 356789012345678, 356789012345686, 'Blue'],
            [2, '356789012345694', '', 'Black'],
            [3, 'not-a-number', '', 'Red'],
        ]]);

        $json = $this->send($file)->assertOk()->json();

        $this->assertSame([
            ['no' => '356789012345678', 'no2' => '356789012345686', 'colour' => 'Blue'],
            ['no' => '356789012345694', 'no2' => '', 'colour' => 'Black'],
        ], $json['pieces'], 'সংখ্যা-রাখা IMEI বদলে গেছে (1.0E+14?) বা কলাম ভুল চেনা।');
        $this->assertSame(1, $json['skipped']);
        $this->assertSame(__('purchase::counter.file_read', ['n' => 2, 'skipped' => 1]), $json['note']);
    }

    public function test_only_the_first_sheet_is_read_and_bengali_headings_work(): void
    {
        $file = $this->xlsx([
            [['সিরিয়াল', 'রং'], ['SN-0012345678', 'নীল']],
            [['IMEI'], ['999999999999994']],
        ]);

        $json = $this->send($file)->assertOk()->json();

        $this->assertSame([['no' => 'SN-0012345678', 'no2' => '', 'colour' => 'নীল']], $json['pieces']);
    }

    public function test_a_sheet_without_an_imei_heading_is_turned_back(): void
    {
        $file = $this->xlsx([[['Model', 'Qty'], ['A15', 20]]]);

        $this->send($file)->assertStatus(422)->assertJsonPath('errors.file.0', __('purchase::counter.file_no_imei_column'));
    }

    public function test_a_formula_in_the_imei_column_is_turned_back(): void
    {
        $file = $this->xlsx([[['IMEI', 'Colour'], ['356789012345678', 'Blue'], ['=A2+8', 'Blue']]]);

        $this->send($file)->assertStatus(422)->assertJsonPath('errors.file.0', __('purchase::counter.file_formula'));
    }

    public function test_more_than_five_thousand_pieces_is_turned_back_whole(): void
    {
        $rows = [['IMEI']];
        for ($i = 0; $i <= 5000; $i++) {
            $rows[] = [(string) (356789000000000 + $i)];
        }

        $this->send($this->xlsx([$rows]))->assertStatus(422)
            ->assertJsonPath('errors.file.0', __('purchase::counter.file_too_many', ['max' => 5000]));

        array_pop($rows);
        $this->assertCount(5000, $this->send($this->xlsx([$rows]))->assertOk()->json('pieces'), 'ঠিক 5000 পিসের ফাইল ফিরেছে।');
    }

    public function test_a_file_carrying_macros_is_turned_back(): void
    {
        $file = $this->xlsx([[['IMEI'], ['356789012345678']]]);
        $zip = new ZipArchive();
        $this->assertTrue($zip->open($file) === true);
        $zip->addFromString('xl/vbaProject.bin', 'macro');
        $zip->close();

        $this->send($file)->assertStatus(422)->assertJsonPath('errors.file.0', __('purchase::counter.file_macro'));
    }

    public function test_only_xlsx_comes_through_this_door(): void
    {
        $xlsm = $this->xlsx([[['IMEI'], ['356789012345678']]]);

        $this->send($xlsm, 'list.xlsm')->assertStatus(422)->assertJsonPath('errors.file.0', __('purchase::counter.file_xlsx_only'));
        $this->postJson(route('pos.purchase.pieces_file'), [
            'file' => UploadedFile::fake()->createWithContent('list.csv', "IMEI\n356789012345678\n"),
        ])->assertStatus(422)->assertJsonPath('errors.file.0', __('purchase::counter.file_xlsx_only'));
    }

    public function test_the_door_needs_the_counter_key_and_the_page_knows_it(): void
    {
        $this->get(route('pos.purchase'))->assertOk()
            ->assertSee(route('pos.purchase.pieces_file'), false)
            ->assertSee('accept=".xlsx', false);

        $this->actingAs(User::query()->where('email', 'sales@abos.test')->firstOrFail());
        $this->send($this->xlsx([[['IMEI'], ['356789012345678']]]))->assertForbidden();
    }

    // ── সাহায্যকারী ─────────────────────────────────────────────────────

    /** @param  list<list<list<string|int|float>>>  $sheets  শিট → সারি → ঘর */
    private function xlsx(array $sheets): string
    {
        $path = tempnam(sys_get_temp_dir(), 'imei').'.xlsx';
        $this->files[] = $path;

        $writer = new Writer();
        $writer->openToFile($path);
        foreach ($sheets as $n => $rows) {
            if ($n > 0) {
                $writer->addNewSheetAndMakeItCurrent();
            }
            foreach ($rows as $row) {
                $writer->addRow(Row::fromValues($row));
            }
        }
        $writer->close();

        return $path;
    }

    private function send(string $path, string $name = 'list.xlsx'): TestResponse
    {
        return $this->postJson(route('pos.purchase.pieces_file'), [
            'file' => new UploadedFile($path, $name, 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', null, true),
        ]);
    }
}
