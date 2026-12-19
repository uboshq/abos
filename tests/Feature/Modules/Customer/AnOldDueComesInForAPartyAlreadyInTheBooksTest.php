<?php

declare(strict_types=1);

namespace Tests\Feature\Modules\Customer;

use App\Core\Services\ImportRunner;
use App\Core\Support\CompanyContext;
use App\Models\Company;
use App\Models\FinancialYear;
use App\Models\LedgerEntry;
use App\Models\User;
use App\Modules\Accounts\Services\OpeningBalanceService;
use App\Modules\Customer\Models\Customer;
use App\Modules\Customer\Services\CustomerService;
use App\Modules\MasterData\Models\PartyType;
use App\Modules\Supplier\Models\Supplier;
use App\Modules\Supplier\Services\SupplierService;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use OpenSpout\Common\Entity\Row;
use OpenSpout\Writer\XLSX\Writer;
use Tests\TestCase;

/**
 * ⭐ খাতায় আগে থেকে থাকা গ্রাহক/সরবরাহকারীর পুরনো বাকি, এক ফাইলে (MRG, ২১ ডিসেম্বর ২০২৬; [[PartyOpeningDueImporter]])।
 *
 * ⛔ পাহারা: পক্ষ কোড ধরে, নইলে ফোন ধরে; না মিললে, ফোন দুজনের হলে, বা শুরুর জের আগেই বসানো থাকলে সারি থামে আর কারণ বলে;
 *   পথ OpeningBalanceService (তারিখ না দিলে বছরের প্রথম দিন); একটা সারি ভুল হলে কারো বাকিই বসে না।
 */
final class AnOldDueComesInForAPartyAlreadyInTheBooksTest extends TestCase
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

    private function customer(string $code, string $phone, string $opening = '0'): Customer
    {
        return app(CustomerService::class)->create(['code' => $code, 'name_en' => 'Counter '.$code, 'phone' => $phone,
            'party_type_id' => PartyType::query()->for(PartyType::CUSTOMER)->where('code', 'RETAIL')->value('id'),
            'credit_limit' => '0', 'credit_days' => 0, 'opening_balance' => $opening]);
    }

    /** @param  list<array<string, string>>  $rows */
    private function file(string $kind, array $rows): UploadedFile
    {
        $columns = app(ImportRunner::class)->importerFor($kind)::columns();
        $out = fopen('php://temp', 'r+');
        fputcsv($out, array_map(fn (string $k): string => ImportRunner::headerOf($k, $columns[$k]), array_keys($columns)), ',', '"', '');
        foreach ($rows as $row) {
            fputcsv($out, array_map(fn (string $k): string => $row[$k] ?? '', array_keys($columns)), ',', '"', '');
        }
        rewind($out);
        $path = tempnam(sys_get_temp_dir(), 'abos-od').'.csv';
        file_put_contents($path, "\u{FEFF}".stream_get_contents($out));

        return new UploadedFile($path, 'dues.csv', 'text/csv', null, true);
    }

    private function runner(): ImportRunner
    {
        return app(ImportRunner::class);
    }

    public function test_dues_land_by_code_or_by_phone_on_the_first_day_of_the_year(): void
    {
        $byCode = $this->customer('CUS-OD-1', '01000000801');
        $byPhone = $this->customer('CUS-OD-2', '01000000802');

        $this->assertArrayHasKey('customer_opening_due', $this->runner()->available());
        $template = $this->runner()->template('customer_opening_due');
        $this->assertStringContainsString('(opening_balance)', $template);

        $result = $this->runner()->run('customer_opening_due', $this->file('customer_opening_due', [
            ['code' => 'CUS-OD-1', 'opening_balance' => '4500'],
            ['phone' => '+880 1000-000802', 'opening_balance' => '700.25', 'opening_date' => '01/'.Carbon::parse(FinancialYear::query()->where('is_current', true)->value('starts_on'))->format('m/Y')],
        ]));

        $this->assertSame(2, $result['imported'], json_encode($result['failed'], JSON_UNESCAPED_UNICODE));
        $this->assertSame(0, bccomp($byCode->fresh()->outstanding(), '4500', 2));
        $this->assertSame(0, bccomp($byPhone->fresh()->outstanding(), '700.25', 2), '⛔ +880 লেখা ফোনে পক্ষ মেলেনি।');

        $entry = LedgerEntry::query()->forParty('customer', $byCode->id)->firstOrFail();
        $this->assertSame(Carbon::parse(FinancialYear::query()->where('is_current', true)->value('starts_on'))->toDateString(), $entry->trx_date->toDateString());
        $this->assertSame($this->company->id, (int) $entry->company_id);
        $this->assertTrue(app(OpeningBalanceService::class)->exists('customer', $byCode->id));
        $this->assertSame(0, bccomp((string) $byCode->fresh()->opening_balance, '4500', 2), '⛔ পক্ষের পাতার শুরুর জের খাতার সাথে মেলে না।');
    }

    public function test_a_due_already_on_the_books_is_never_placed_twice(): void
    {
        $this->customer('CUS-OD-3', '01000000803', '1000');

        $result = $this->runner()->run('customer_opening_due', $this->file('customer_opening_due', [
            ['code' => 'CUS-OD-3', 'opening_balance' => '1000'],
        ]));

        $this->assertSame(0, $result['imported']);
        $this->assertStringContainsString('CUS-OD-3', $result['failed'][0]['error']);
        $this->assertSame(1, LedgerEntry::query()->forParty('customer', Customer::query()->where('code', 'CUS-OD-3')->value('id'))->count());

        // ⓘ একই ফাইলে একই পক্ষ দুবারও নয়
        $this->customer('CUS-OD-4', '01000000804');
        $twice = $this->runner()->check('customer_opening_due', $this->file('customer_opening_due', [
            ['code' => 'CUS-OD-4', 'opening_balance' => '10'],
            ['phone' => '01000000804', 'opening_balance' => '20'],
        ]));
        $this->assertSame(1, $twice['ok']);
        $this->assertSame(1, $twice['bad']);
    }

    public function test_an_unknown_party_a_shared_phone_or_a_bad_amount_keeps_the_whole_file_out(): void
    {
        $known = $this->customer('CUS-OD-5', '01000000805');
        $bad = [
            'no code' => ['code' => 'NO-SUCH', 'opening_balance' => '10'],
            'no phone' => ['phone' => '01000000899', 'opening_balance' => '10'],
            'neither' => ['opening_balance' => '10'],
            'zero' => ['code' => 'CUS-OD-5', 'opening_balance' => '0'],
            'future' => ['phone' => '01000000805', 'opening_balance' => '10', 'opening_date' => now()->addMonth()->format('d/m/Y')],
        ];

        foreach ($bad as $why => $row) {
            $result = $this->runner()->run('customer_opening_due', $this->file('customer_opening_due', [
                ['code' => 'CUS-OD-5', 'opening_balance' => '300'],
                $row,
            ]));

            $this->assertSame(0, $result['imported'], "⛔ {$why}: ভুল সারি থাকা সত্ত্বেও বসল।");
            $this->assertNotSame([], $result['failed'], "⛔ {$why}");
        }

        $this->assertFalse(app(OpeningBalanceService::class)->exists('customer', $known->id), '⛔ সব-বা-কিছুই-না ভাঙল।');
    }

    public function test_a_suppliers_old_due_lands_as_payable_and_an_xlsx_file_is_read(): void
    {
        $supplier = app(SupplierService::class)->create(['code' => 'SUP-OD-1', 'name_en' => 'Old Vendor', 'phone' => '01000000811',
            'credit_limit' => 0, 'credit_days' => 0]);

        $columns = app(ImportRunner::class)->importerFor('supplier_opening_due')::columns();
        $path = tempnam(sys_get_temp_dir(), 'abos-od').'.xlsx';
        $writer = new Writer();
        $writer->openToFile($path);
        $writer->addRow(Row::fromValues(array_map(fn (string $k): string => ImportRunner::headerOf($k, $columns[$k]), array_keys($columns))));
        $writer->addRow(Row::fromValues(['SUP-OD-1', '', 22000, '']));
        $writer->close();

        $result = $this->runner()->run('supplier_opening_due', new UploadedFile($path, 'dues.xlsx', null, null, true));

        $this->assertSame(1, $result['imported'], json_encode($result['failed'], JSON_UNESCAPED_UNICODE));
        $this->assertSame(0, bccomp(Supplier::query()->findOrFail($supplier->id)->payable(), '22000', 2));
    }
}
