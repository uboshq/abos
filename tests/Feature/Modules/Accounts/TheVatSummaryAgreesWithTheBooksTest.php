<?php

declare(strict_types=1);

namespace Tests\Feature\Modules\Accounts;

use App\Core\Engines\Posting\PostingEngine;
use App\Core\Engines\Report\ReportEngine;
use App\Core\Services\SettingsService;
use App\Core\Support\CompanyContext;
use App\Core\Support\ViewedBranch;
use App\Models\Company;
use App\Models\User;
use App\Modules\Accounts\Reports\VatBooks;
use App\Modules\Accounts\Reports\VatSummaryReport;
use App\Modules\Accounts\Services\StandardChart;
use App\Modules\Customer\Models\Customer;
use App\Modules\Inventory\Models\Product;
use App\Modules\Inventory\Models\Warehouse;
use App\Modules\MasterData\Models\Tax;
use App\Modules\Purchase\Models\PurchaseBill;
use App\Modules\Purchase\Services\PurchaseBillService;
use App\Modules\Sales\Models\SalesInvoice;
use App\Modules\Sales\Services\SalesInvoiceService;
use App\Modules\Supplier\Models\Supplier;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * The VAT summary reads the ledger's two VAT accounts in three parts: on sales, input credit, deposited.
 *
 * It was found while writing it (30 Dec 2026) that a purchase bill's input VAT sits as a debit on 2120, and the month close looked
 * for input credit on 1139 only, so "to pay" was too high by the whole input VAT of the month's purchases.
 *
 * Claims:
 *  - a real sale's VAT is on the sales side, a real purchase bill's VAT and a claimable expense's VAT are input credit, and a deposit
 *    voucher is neither;
 *  - payable is sales less input, and the month-end balance is exactly the ledger's balance of the two accounts;
 *  - a period starting later carries what was owed before it;
 *  - the month close reads the same input credit;
 *  - the page opens, and a figure opens the VAT ledger of its month.
 */
final class TheVatSummaryAgreesWithTheBooksTest extends TestCase
{
    use RefreshDatabase;

    private Company $company;

    private Warehouse $warehouse;

    private Product $product;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DemoSeeder::class);

        $this->company = Company::query()->where('code', 'TDEPOT')->firstOrFail();
        $this->actingAs(User::query()->where('email', 'owner@abos.test')->firstOrFail());
        $this->warehouse = Warehouse::query()->withoutGlobalScopes()->where('company_id', $this->company->id)->where('is_default', true)->firstOrFail();
        CompanyContext::set($this->company->id, (int) $this->warehouse->branch_id);
        app(StandardChart::class)->install();
        app(SettingsService::class)->set('sales.vat_enabled', true);
        app(SettingsService::class)->set('purchase.vat_enabled', true);

        $vat = Tax::query()->create(['code' => 'SUM-VAT10', 'name_en' => 'SUM-VAT10', 'name_bn' => 'SUM-VAT10', 'rate' => '10', 'kind' => 'vat',
            'is_inclusive' => false, 'is_active' => true]);
        $this->product = Product::query()->where('name_en', 'Miniket Rice 50kg')->firstOrFail();
        $this->product->forceFill(['tax_id' => $vat->id])->save();
    }

    public function test_the_three_parts_and_the_balance_are_the_books_own(): void
    {
        $before = $this->parts();

        $sold = $this->sell();
        $this->assertGreaterThan(0, bccomp((string) $sold->tax, '0', 4), 'the setup is wrong: the sale carries no VAT');
        $this->assertMoved($before, ['output' => (string) $sold->tax, 'input' => '0', 'settled' => '0']);

        $bought = $this->buy();
        $this->assertGreaterThan(0, bccomp((string) $bought->tax, '0', 4), 'the setup is wrong: the purchase carries no VAT');
        $this->assertMoved($before, ['output' => (string) $sold->tax, 'input' => (string) $bought->tax, 'settled' => '0']);

        // a claimable expense's VAT on 1139, then a deposit to the treasury
        $this->voucher('expense_voucher', 990001, [[StandardChart::INPUT_VAT_RECOVERABLE, '15', '0'], [StandardChart::OWNER_CAPITAL, '0', '15']]);
        $this->voucher('payment_voucher', 990002, [[StandardChart::VAT_PAYABLE, '40', '0'], [StandardChart::OWNER_CAPITAL, '0', '40']]);
        $this->assertMoved($before, ['output' => (string) $sold->tax, 'input' => bcadd((string) $bought->tax, '15', 4), 'settled' => '40']);

        // the two accounts set off against each other change neither side of the return
        $this->voucher('journal_voucher', 990003, [[StandardChart::VAT_PAYABLE, '15', '0'], [StandardChart::INPUT_VAT_RECOVERABLE, '0', '15']]);
        $this->assertMoved($before, ['output' => (string) $sold->tax, 'input' => bcadd((string) $bought->tax, '15', 4), 'settled' => '40']);

        $row = $this->lastRow(now()->startOfMonth()->toDateString());
        $this->assertSame(0, bccomp((string) $row['due'], bcsub((string) $row['output'], (string) $row['input'], 4), 4));
        $this->assertSame(0, bccomp((string) $row['balance'], $this->ledgerBalance(), 4), 'the balance is not the ledger\'s');
    }

    public function test_what_was_owed_before_the_period_is_carried(): void
    {
        $sold = $this->sell(now()->subDays(3)->toDateString());
        $this->voucher('payment_voucher', 990004, [[StandardChart::VAT_PAYABLE, '1', '0'], [StandardChart::OWNER_CAPITAL, '0', '1']]);

        $row = $this->lastRow(now()->toDateString());
        $this->assertSame(0, bccomp((string) $row['output'], '0', 4), 'the earlier sale is counted inside the period');
        $this->assertSame(0, bccomp((string) $row['balance'], $this->ledgerBalance(), 4));
        $this->assertGreaterThanOrEqual(0, bccomp((string) $row['balance'], bcsub((string) $sold->tax, '1', 4), 4));
    }

    public function test_the_month_close_counts_the_purchases_input_credit(): void
    {
        $month = now()->format('Y-m');
        $read = fn (): array => $this->get(route('executive.month_close', ['month' => $month]))->assertOk()->viewData('m')['vat'];
        $before = $read();
        $bought = $this->buy();
        $after = $read();

        $this->assertSame(0, bccomp(bcsub($after['input'], $before['input'], 4), (string) $bought->tax, 4), 'the purchase\'s input credit is missing');
        $this->assertSame(0, bccomp(bcsub($before['due'], $after['due'], 4), (string) $bought->tax, 4), '"to pay" did not fall by the credit');
    }

    public function test_the_page_opens_and_a_figure_opens_its_ledger(): void
    {
        $this->sell();
        $account = StandardChart::accountFor(StandardChart::VAT_PAYABLE)->id;

        $this->get(route('accounts.report.show', ['slug' => 'vat-summary']))->assertOk()
            ->assertSee(__('accounts::vat_summary.title'))
            ->assertDontSee('accounts::vat_summary.')
            ->assertSee('account_id='.$account, false);
    }

    /** @return array{output: string, input: string, settled: string} */
    private function parts(): array
    {
        return VatBooks::between($this->company->id, fn ($q) => ViewedBranch::narrow($q, 'le.branch_id'), now()->subYears(5)->toDateString(), now()->toDateString());
    }

    /**
     * @param  array<string, string>  $before
     * @param  array<string, string>  $want
     */
    private function assertMoved(array $before, array $want): void
    {
        $now = $this->parts();

        foreach ($want as $part => $amount) {
            $this->assertSame(bcadd($amount, '0', 4), bcsub($now[$part], $before[$part], 4), $part);
        }
    }

    private function ledgerBalance(): string
    {
        $ids = [StandardChart::accountFor(StandardChart::VAT_PAYABLE)->id, StandardChart::accountFor(StandardChart::INPUT_VAT_RECOVERABLE)->id];

        return bcadd((string) DB::table('ledger_entries')->where('company_id', $this->company->id)->whereIn('account_id', $ids)
            ->where('branch_id', $this->warehouse->branch_id)->sum(DB::raw('credit - debit')), '0', 4);
    }

    /** @return array<string, mixed> */
    private function lastRow(string $from): array
    {
        $rows = app(ReportEngine::class)->run(VatSummaryReport::KEY,
            ['from' => $from, 'to' => now()->toDateString(), 'branch_id' => $this->warehouse->branch_id], perPage: 100)->rows;
        $this->assertNotSame([], $rows);

        return (array) end($rows);
    }

    /** @param  list<array{0: string, 1: string, 2: string}>  $lines */
    private function voucher(string $type, int $id, array $lines): void
    {
        app(PostingEngine::class)->post(sourceType: $type, sourceId: $id, trxDate: now()->toDateString(), lines: array_map(
            fn (array $l): array => ['account_id' => StandardChart::accountFor($l[0])->id, 'debit' => $l[1], 'credit' => $l[2]], $lines,
        ), branchId: (int) $this->warehouse->branch_id);
    }

    private function sell(?string $on = null): SalesInvoice
    {
        $customer = Customer::acrossDealers()->where('name_en', 'Rahim Traders')->firstOrFail();
        $customer->forceFill(['credit_limit' => '100000000', 'credit_days' => 60])->save();
        $bills = app(SalesInvoiceService::class);

        return $bills->confirm($bills->create(
            ['customer_id' => $customer->id, 'warehouse_id' => $this->warehouse->id, 'trx_date' => $on ?? now()->toDateString()],
            [['product_id' => $this->product->id, 'qty' => '2', 'rate' => '5000']],
        ))->fresh();
    }

    private function buy(): PurchaseBill
    {
        $bills = app(PurchaseBillService::class);

        return $bills->confirm($bills->create(
            ['supplier_id' => Supplier::query()->orderBy('id')->value('id'), 'warehouse_id' => $this->warehouse->id, 'trx_date' => now()->toDateString()],
            [['product_id' => $this->product->id, 'qty' => '3', 'rate' => '1000', 'tax_id' => $this->product->tax_id]],
        ))->fresh();
    }
}
