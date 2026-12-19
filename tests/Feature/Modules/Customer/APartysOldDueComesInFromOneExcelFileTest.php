<?php

declare(strict_types=1);

namespace Tests\Feature\Modules\Customer;

use App\Core\Contracts\RefusesAPartialImport;
use App\Core\Services\ImportRunner;
use App\Core\Support\CompanyContext;
use App\Models\Company;
use App\Models\FinancialYear;
use App\Models\LedgerEntry;
use App\Models\User;
use App\Modules\Customer\Imports\CustomerImporter;
use App\Modules\Customer\Models\Customer;
use App\Modules\Supplier\Models\Supplier;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use OpenSpout\Common\Entity\Row;
use OpenSpout\Writer\XLSX\Writer;
use Tests\TestCase;

/**
 * ⭐ পুরনো সফটওয়্যার থেকে আসা দোকান — গ্রাহক আর সরবরাহকারীর তালিকা, প্রত্যেকের পুরনো বাকিসহ, এক ফাইলে (MRG, ২১ ডিসেম্বর ২০২৬)।
 *
 * ⛔ পাহারা: বাকি খাতার আসল পথে (শুরুর জের, OB দাখিলা) — তারিখ না দিলে চলতি অর্থবছরের প্রথম দিন, কোম্পানির খাতায়;
 *   একটা সারি ভুল, একই ফোন বা কোড দুবার, বা ভবিষ্যতের তারিখ হলে ফাইলের কেউই বসে না, কোনো বাকিও না।
 */
final class APartysOldDueComesInFromOneExcelFileTest extends TestCase
{
    use RefreshDatabase;

    private Company $company;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(DemoSeeder::class);
        $this->company = Company::query()->where('code', 'TDEPOT')->firstOrFail();
        CompanyContext::set($this->company->id, $this->company->defaultBranch()?->id);
        $this->actingAs(User::query()->where('email', 'owner@abos.test')->firstOrFail());
    }

    private function runner(): ImportRunner
    {
        return app(ImportRunner::class);
    }

    /** @param  list<array<string, string>>  $rows */
    private function csv(string $kind, array $rows): UploadedFile
    {
        $columns = app(ImportRunner::class)->importerFor($kind)::columns();
        $out = fopen('php://temp', 'r+');
        // ⓘ নমুনার মতো দুই ভাষার শিরোনাম
        fputcsv($out, array_map(fn (string $k): string => ImportRunner::headerOf($k, $columns[$k]), array_keys($columns)), ',', '"', '');
        foreach ($rows as $row) {
            fputcsv($out, array_map(fn (string $k): string => $row[$k] ?? '', array_keys($columns)), ',', '"', '');
        }
        rewind($out);
        $path = tempnam(sys_get_temp_dir(), 'abos-due').'.csv';
        file_put_contents($path, "\u{FEFF}".stream_get_contents($out));

        return new UploadedFile($path, 'parties.csv', 'text/csv', null, true);
    }

    private function yearStart(): string
    {
        return Carbon::parse(FinancialYear::query()->where('is_current', true)->value('starts_on'))->toDateString();
    }

    public function test_customers_come_in_with_their_old_due_on_the_books_dated_the_first_day(): void
    {
        $result = $this->runner()->run('customer', $this->csv('customer', [
            ['name_en' => 'Old Due One', 'phone' => '01000000701', 'party_type' => 'RETAIL', 'credit_limit' => '0', 'opening_balance' => '5000'],
            ['name_en' => 'Old Due Two', 'phone' => '01000000702', 'party_type' => 'RETAIL', 'credit_limit' => '0', 'opening_balance' => '1250.50'],
        ]));

        $this->assertSame(2, $result['imported'], json_encode($result['failed'], JSON_UNESCAPED_UNICODE));

        $one = Customer::query()->where('phone', '01000000701')->firstOrFail();
        $this->assertSame(0, bccomp($one->outstanding(), '5000', 2), '⛔ পুরনো বাকি খাতায় ওঠেনি।');

        $entry = LedgerEntry::query()->forParty('customer', $one->id)->firstOrFail();
        $this->assertSame($this->yearStart(), $entry->trx_date->toDateString(), '⛔ তারিখ না দিলে শুরুর জের বছরের প্রথম দিনে বসার কথা।');
        $this->assertSame($this->company->id, (int) $entry->company_id);
    }

    public function test_suppliers_come_in_with_what_we_owe_them(): void
    {
        $result = $this->runner()->run('supplier', $this->csv('supplier', [
            ['name_en' => 'Old Payable Co', 'phone' => '01000000711', 'credit_limit' => '0', 'opening_balance' => '18000'],
        ]));

        $this->assertSame(1, $result['imported'], json_encode($result['failed'], JSON_UNESCAPED_UNICODE));
        $this->assertSame(0, bccomp(Supplier::query()->where('name_en', 'Old Payable Co')->firstOrFail()->payable(), '18000', 2));
    }

    public function test_one_bad_row_a_phone_twice_or_a_future_date_keeps_everyone_out(): void
    {
        $good = ['name_en' => 'Would Be Fine', 'phone' => '01000000721', 'party_type' => 'RETAIL', 'credit_limit' => '0', 'opening_balance' => '900'];
        $bad = [
            'phone twice' => ['name_en' => 'Same Phone', 'phone' => '01000000721', 'party_type' => 'RETAIL', 'credit_limit' => '0', 'opening_balance' => '100'],
            'future' => ['name_en' => 'Next Year', 'phone' => '01000000722', 'party_type' => 'RETAIL', 'credit_limit' => '0', 'opening_balance' => '100',
                'opening_date' => now()->addMonth()->format('d/m/Y')],
            'not a number' => ['name_en' => 'Bad Amount', 'phone' => '01000000723', 'party_type' => 'RETAIL', 'credit_limit' => '0', 'opening_balance' => '1,000'],
        ];

        foreach ($bad as $why => $row) {
            $result = $this->runner()->run('customer', $this->csv('customer', [$good, $row]));

            $this->assertSame(0, $result['imported'], "⛔ {$why}: ভুল সারি থাকা সত্ত্বেও বসল।");
            $this->assertSame([3], array_column($result['failed'], 'line'), "⛔ {$why}: ভুলটা ঠিক সারিতে দেখায়নি।");
        }

        $this->assertFalse(Customer::query()->where('phone', '01000000721')->exists(), '⛔ সব-বা-কিছুই-না ভাঙল।');
        $this->assertInstanceOf(RefusesAPartialImport::class, app(CustomerImporter::class));
    }

    public function test_the_same_code_twice_in_a_supplier_file_is_refused(): void
    {
        $result = $this->runner()->check('supplier', $this->csv('supplier', [
            ['code' => 'SUP-XL-1', 'name_en' => 'First', 'credit_limit' => '0'],
            ['code' => 'sup-xl-1', 'name_en' => 'Second', 'credit_limit' => '0'],
        ]));

        $this->assertSame(1, $result['ok']);
        $this->assertSame(1, $result['bad']);
    }

    public function test_an_xlsx_customer_list_is_read(): void
    {
        $columns = CustomerImporter::columns();
        $path = tempnam(sys_get_temp_dir(), 'abos-due').'.xlsx';
        $writer = new Writer();
        $writer->openToFile($path);
        $writer->addRow(Row::fromValues(array_map(fn (string $k): string => ImportRunner::headerOf($k, $columns[$k]), array_keys($columns))));
        $values = ['name_en' => 'Excel Due', 'phone' => '01000000731', 'party_type' => 'RETAIL', 'credit_limit' => 0, 'opening_balance' => 3200];
        $writer->addRow(Row::fromValues(array_map(fn (string $k) => $values[$k] ?? '', array_keys($columns))));
        $writer->close();

        $result = $this->runner()->run('customer', new UploadedFile($path, 'parties.xlsx', null, null, true));

        $this->assertSame(1, $result['imported'], json_encode($result['failed'], JSON_UNESCAPED_UNICODE));
        $this->assertSame(0, bccomp(Customer::query()->where('phone', '01000000731')->firstOrFail()->outstanding(), '3200', 2));
    }

    public function test_both_lists_carry_the_excel_and_sample_buttons(): void
    {
        $this->get(route('customer.index'))->assertOk()->assertSee('data-customer-import', false)->assertSee('data-customer-template', false);
        $this->get(route('supplier.index'))->assertOk()->assertSee('data-supplier-import', false)->assertSee('data-supplier-template', false);
        $this->get(route('system_admin.import.index', ['kind' => 'customer']))->assertOk()->assertSee("kind: 'customer'", false);
    }
}
