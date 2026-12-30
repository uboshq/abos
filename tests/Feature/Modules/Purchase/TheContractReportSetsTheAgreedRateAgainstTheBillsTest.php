<?php

declare(strict_types=1);

namespace Tests\Feature\Modules\Purchase;

use App\Core\Engines\Report\ReportEngine;
use App\Core\Services\SettingsService;
use App\Core\Support\CompanyContext;
use App\Models\Company;
use App\Models\User;
use App\Modules\Inventory\Models\Product;
use App\Modules\Inventory\Models\Warehouse;
use App\Modules\Purchase\Models\PurchaseContract;
use App\Modules\Purchase\Reports\ContractUseReport;
use App\Modules\Purchase\Services\PurchaseBillService;
use App\Modules\Purchase\Services\PurchaseContractService;
use App\Modules\Supplier\Models\Supplier;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Purchase contracts against the bills.
 *
 * Claims:
 *  - bills inside the contract's dates count, whatever period is asked; a bill before it and a draft do not;
 *  - "paid above" is line by line: a cheaper bill does not hide a dearer one;
 *  - on a day two contracts cover, the purchase belongs to the later one;
 *  - a draft contract is not on it; the page opens and a figure opens the contract.
 */
final class TheContractReportSetsTheAgreedRateAgainstTheBillsTest extends TestCase
{
    use RefreshDatabase;

    private Product $product;

    private Supplier $supplier;

    private Warehouse $warehouse;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DemoSeeder::class);
        $company = Company::query()->where('code', 'TDEPOT')->firstOrFail();
        CompanyContext::set($company->id, $company->defaultBranch()?->id);
        app(SettingsService::class)->set('purchase.full_process', true);
        app(SettingsService::class)->set('purchase.screen_contracts', true);
        $this->actingAs(User::query()->where('email', 'owner@abos.test')->firstOrFail());
        $this->warehouse = Warehouse::query()->where('is_default', true)->firstOrFail();
        $this->supplier = Supplier::query()->create(['code' => 'CT-1', 'name_en' => 'Contract One', 'name_bn' => 'Contract One', 'is_active' => true]);
        $this->product = Product::query()->whereNull('tax_id')->where('track_batch', false)->where('track_serial', false)
            ->where('qc_required', false)->orderBy('id')->firstOrFail();
    }

    public function test_the_bills_of_the_contracts_days_are_set_against_its_rate_and_limit(): void
    {
        $contract = $this->contract(20, -1, '100', '40');
        $this->bill('5', '200', 25);
        $this->bill('10', '90', 10);
        $this->bill('10', '120', 5);
        $this->bill('7', '300', 5, confirm: false);
        $this->contract(20, -1, '50', null, activate: false);

        // the asked day has no bill of its own: the figures are the whole contract's
        $rows = $this->rows();
        $this->assertCount(1, $rows);
        $row = $rows[0];
        $this->assertSame($contract->document_no, $row['contract_no']);
        $this->assertSame(['20', '2100', '105', '200', '50'], array_map(fn (string $k): string => (string) round((float) $row[$k], 2),
            ['bought_qty', 'bought_value', 'avg_rate', 'above_agreed', 'used_pct']));

        $this->get(route('purchase.report.show', ['slug' => 'contract-use']))->assertOk()
            ->assertSee(__('purchase::contract_use.title'))
            ->assertDontSee('purchase::contract_use.')
            ->assertSee(route('purchase.contract.show', $contract->id), false);
    }

    public function test_where_two_contracts_overlap_the_purchase_belongs_to_the_later_one(): void
    {
        $old = $this->contract(20, 0, '100', null);
        $new = $this->contract(3, -30, '110', null);
        $this->bill('10', '110', 10);
        $this->bill('4', '110', 1);

        $rows = collect($this->rows())->keyBy('contract_no');
        $this->assertSame(10.0, (float) $rows[$old->document_no]['bought_qty']);
        $this->assertSame(100.0, (float) $rows[$old->document_no]['above_agreed']);
        $this->assertSame(4.0, (float) $rows[$new->document_no]['bought_qty']);
        $this->assertSame(0.0, (float) $rows[$new->document_no]['above_agreed']);
        $this->assertNull($rows[$new->document_no]['used_pct'], 'no limit, so no share of it');
    }

    private function contract(int $startedDaysAgo, int $endedDaysAgo, string $rate, ?string $limit, bool $activate = true): PurchaseContract
    {
        $service = app(PurchaseContractService::class);
        $contract = $service->create(
            ['supplier_id' => $this->supplier->id, 'starts_on' => now()->subDays($startedDaysAgo)->toDateString(), 'ends_on' => now()->subDays($endedDaysAgo)->toDateString()],
            [['product_id' => $this->product->id, 'agreed_rate' => $rate, 'qty_limit' => $limit]],
        );

        return $activate ? $service->activate($contract) : $contract;
    }

    private function bill(string $qty, string $rate, int $daysAgo, bool $confirm = true): void
    {
        $service = app(PurchaseBillService::class);
        $bill = $service->create(
            ['supplier_id' => $this->supplier->id, 'warehouse_id' => $this->warehouse->id, 'trx_date' => now()->subDays($daysAgo)->toDateString()],
            [['product_id' => $this->product->id, 'qty' => $qty, 'rate' => $rate]],
        );

        if ($confirm) {
            $service->confirm($bill);
        }
    }

    /** @return list<array<string, mixed>> */
    private function rows(): array
    {
        return array_map(fn ($row): array => (array) $row, app(ReportEngine::class)->run(ContractUseReport::KEY,
            ['from' => now()->toDateString(), 'to' => now()->toDateString(), 'supplier_id' => $this->supplier->id], perPage: 100)->rows);
    }
}
