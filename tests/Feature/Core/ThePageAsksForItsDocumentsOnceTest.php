<?php

declare(strict_types=1);

namespace Tests\Feature\Core;

use App\Core\Engines\Drill\DrillResolver;
use App\Core\Engines\Report\ReportColumn;
use App\Core\Services\DataScope;
use App\Core\Support\CompanyContext;
use App\Models\Branch;
use App\Models\Company;
use App\Models\User;
use App\Models\UserDataScope;
use App\Modules\Accounts\Models\Account;
use App\Modules\Accounts\Models\Voucher;
use App\Modules\Accounts\Services\StandardChart;
use App\Modules\Accounts\Services\VoucherService;
use App\Modules\Customer\Models\Customer;
use App\Modules\Inventory\Models\Product;
use App\Modules\Inventory\Models\Warehouse;
use App\Modules\Sales\Services\DirectSaleService;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * ⭐ একটা পাতার সব কাগজের লিংক কয়েকটা প্রশ্নে — সারি প্রতি একটা নয় ([[DrillResolver::expectRows()]]; অডিট ২৭ সেপ্টেম্বর ক §৫, ৩০ ডিসেম্বর ২০২৬)।
 *
 * ⛔ আগে ১০০টা আলাদা বিলের তালিকায় ১০০টা বিল আর ১০০টা গ্রাহক আলাদা করে তোলা হত।
 * ⓘ একই কাগজ বারবার চাওয়ার দাবি আলাদা: [[TheLedgerAskedForEveryDocumentOneAtATimeTest]]।
 */
final class ThePageAsksForItsDocumentsOnceTest extends TestCase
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

    public function test_four_bills_cost_no_more_questions_than_two_and_say_the_same(): void
    {
        $rows = $this->fourBills();
        $drill = app(DrillResolver::class);

        $alone = $this->read($drill, $rows);
        $this->assertCount(4, array_unique(array_column($alone, 'document_no')), 'প্রস্তুতিটাই ভুল — চারটা আলাদা বিল নেই।');

        $two = $this->questions(function () use ($drill, $rows): void {
            $drill->expectRows(array_slice($rows, 0, 2));
            $this->read($drill, array_slice($rows, 0, 2));
        });
        $together = [];
        $four = $this->questions(function () use ($drill, $rows, &$together): void {
            $drill->expectRows($rows);
            $together = $this->read($drill, $rows);
        });

        $this->assertGreaterThan(0, $two, 'প্রস্তুতিটাই ভুল — ডাটাবেসে যাওয়াই হয়নি।');
        $this->assertSame($two, $four, "⛔ দুই বিলে {$two}টা প্রশ্ন, চার বিলে {$four}টা — সারি বাড়লে প্রশ্ন বাড়ছে।");
        $this->assertSame($alone, $together, '⛔ একসাথে তুললে লিংকের লেখা বা ঠিকানা বদলে যায়।');
    }

    /** ⓘ না-চাওয়া কাগজের জন্য কিছুই হয় না: জানানো মানে তোলা নয় */
    public function test_telling_costs_nothing_until_a_link_is_drawn(): void
    {
        $rows = $this->fourBills();

        $this->assertSame(0, $this->questions(fn () => app(DrillResolver::class)->expectRows($rows)));
    }

    /** ⓘ রিপোর্ট নিজের ঘরের নাম বলে; বিপরীত এন্ট্রি মূল কাগজের; নেই-এমন কাগজ দ্বিতীয়বার খোঁজা হয় না */
    public function test_a_report_names_its_own_cells_and_a_missing_paper_is_asked_for_once(): void
    {
        $drill = app(DrillResolver::class);
        $rows = array_map(fn (array $r, int $i): array => ['kind' => $r['source_type'].($i % 2 ? ':reversal' : ''), 'paper' => $r['source_id']], $this->fourBills(), range(0, 3));
        $rows[] = ['kind' => 'sales_invoice', 'paper' => 999999999];
        $columns = [ReportColumn::fromArray(['key' => 'no', 'label' => 'core.print.total', 'type' => ReportColumn::DOCUMENT, 'source_type' => 'kind', 'source_id' => 'paper'], 0)];

        $drill->forget();
        $drill->expectRows($rows, $columns);
        $this->assertTrue($drill->describe($rows[0]['kind'], $rows[0]['paper'])['resolved']);

        DB::enableQueryLog();
        DB::flushQueryLog();
        foreach (array_slice($rows, 1, 3) as $row) {
            $this->assertNotNull($drill->resolve($row['kind'], $row['paper']));
        }
        $this->assertNull($drill->resolve('sales_invoice', 999999999));
        $this->assertSame([], DB::getQueryLog(), '⛔ জানানো কাগজের জন্য আবার ডাটাবেসে যাওয়া হলো।');
        DB::disableQueryLog();
    }

    /** ⛔ শাখার দেয়াল একসাথে তোলাতেও একই: নাগালের বাইরের কাগজ লিংক পায় না */
    public function test_a_paper_out_of_reach_stays_out_when_fetched_together(): void
    {
        $here = Branch::query()->withoutGlobalScopes()->where('company_id', $this->company->id)->where('code', 'NTK')->firstOrFail();
        $there = Branch::query()->withoutGlobalScopes()->where('company_id', $this->company->id)->where('code', 'MMS')->firstOrFail();
        app(StandardChart::class)->install();
        $papers = array_map(fn (Branch $b): Voucher => $this->voucherOf($b), [$here, $there, $here]);

        $clerk = User::factory()->create(['is_active' => true, 'current_company_id' => $this->company->id, 'current_branch_id' => $here->id]);
        $clerk->companies()->attach($this->company->id, ['is_active' => true]);
        UserDataScope::query()->create(['company_id' => $this->company->id, 'user_id' => $clerk->id,
            'scope_type' => UserDataScope::BRANCH, 'scope_id' => $here->id]);
        CompanyContext::set($this->company->id, $here->id);
        app(DataScope::class)->forget();
        $this->actingAs($clerk->fresh());

        $drill = app(DrillResolver::class);
        $rows = array_map(fn (Voucher $v): array => ['source_type' => 'voucher', 'source_id' => (int) $v->id], $papers);
        $ask = fn (): array => array_map(fn (array $r): bool => $drill->resolve($r['source_type'], $r['source_id']) !== null, $rows);

        $drill->forget();
        $this->assertSame([true, false, true], $ask(), 'প্রস্তুতিটাই ভুল — একা খুঁজলেও নিয়মটা এমন নয়।');
        $drill->forget();
        $drill->expectRows($rows);
        $this->assertSame([true, false, true], $ask(), '⛔ একসাথে তুললে নাগালের বাইরের কাগজ খুলে গেল।');
    }

    private function voucherOf(Branch $branch): Voucher
    {
        $cash = Account::query()->where('money_kind', Account::CASH)->postable()->firstOrFail();
        $expense = Account::query()->where('type', Account::EXPENSE)->postable()->firstOrFail();
        $voucher = app(VoucherService::class)->create(
            ['type' => Voucher::JOURNAL, 'trx_date' => now()->toDateString(), 'narration' => 'reach test', 'instrument_no' => 'TST-PG-'.random_int(1, 999999)],
            [['account_id' => $expense->id, 'debit' => '100', 'credit' => '0'], ['account_id' => $cash->id, 'debit' => '0', 'credit' => '100']],
        );
        $voucher->forceFill(['branch_id' => $branch->id])->saveQuietly();

        return $voucher;
    }

    /** @return list<array{source_type: string, source_id: int}> */
    private function fourBills(): array
    {
        $product = Product::query()->where('name_en', 'Cosmos Biscuit 40gm')->value('id');
        $warehouse = Warehouse::query()->where('is_default', true)->value('id');
        $customers = Customer::query()->orderBy('id')->limit(2)->pluck('id')->all();
        $this->assertCount(2, $customers);

        return array_map(function (int $i) use ($product, $warehouse, $customers): array {
            $bill = app(DirectSaleService::class)->complete(
                ['customer_id' => $customers[$i % 2], 'warehouse_id' => $warehouse, 'own_transport' => '1'],
                // ⓘ পরিমাণ আলাদা: হুবহু একই বিল পরপর দুবার পাকা হয় না ([[DirectSaleService::refuseARepeatBill()]])
                [['product_id' => $product, 'qty' => (string) ($i + 1), 'rate' => '10', 'free_qty' => '0']],
            )['invoice'];

            return ['source_type' => 'sales_invoice', 'source_id' => (int) $bill->id];
        }, range(0, 3));
    }

    /**
     * @param  list<array{source_type: string, source_id: int}>  $rows
     * @return list<array<string, mixed>>
     */
    private function read(DrillResolver $drill, array $rows): array
    {
        return array_map(fn (array $r): array => $drill->describe($r['source_type'], $r['source_id']), $rows);
    }

    private function questions(callable $work): int
    {
        app(DrillResolver::class)->forget();
        DB::enableQueryLog();
        DB::flushQueryLog();
        $work();
        $count = count(DB::getQueryLog());
        DB::disableQueryLog();

        return $count;
    }
}
