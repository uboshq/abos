<?php

declare(strict_types=1);

namespace Tests\Feature\Core;

use App\Core\Engines\Dashboard\DashboardDefinition;
use App\Core\Engines\Dashboard\Stat;
use App\Core\Module\ModuleRegistry;
use App\Core\Support\CompanyContext;
use App\Core\Support\DocumentStatus;
use App\Core\Support\OpenLink;
use App\Models\Approval;
use App\Models\Company;
use App\Models\User;
use App\Modules\Customer\Dashboard\CustomerDashboard;
use App\Modules\Customer\Models\Customer;
use App\Modules\Inventory\Dashboard\InventoryDashboard;
use App\Modules\Inventory\Models\Product;
use App\Modules\Purchase\Dashboard\PurchaseDashboard;
use App\Modules\Purchase\Models\PurchaseBill;
use App\Modules\Purchase\Models\PurchaseOrder;
use App\Modules\Supplier\Dashboard\SupplierDashboard;
use App\Modules\Supplier\Models\Supplier;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/**
 * A dashboard figure opens the rows it counted, not the whole list (C-01, 30 Dec 2026): "inactive suppliers 3" used to open every
 * active supplier, "orders not yet in" every order, "out of stock" every product that still had stock.
 *
 * Claims:
 *  - for each counted tile, the list behind its own link holds exactly as many rows as the tile says, and the figure is not zero
 *    (nor the whole list), so an unfiltered link cannot pass;
 *  - an unknown value in the new filters narrows nothing and breaks nothing;
 *  - every link on every module dashboard opens for the owner.
 */
final class ATileOpensTheRowsItCountedTest extends TestCase
{
    use RefreshDatabase;

    private Company $company;

    private User $owner;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DemoSeeder::class);

        $this->company = Company::query()->where('code', 'TDEPOT')->firstOrFail();
        $this->owner = User::query()->where('email', 'owner@abos.test')->firstOrFail();
        CompanyContext::set($this->company->id, $this->company->defaultBranch()?->id);
        $this->actingAs($this->owner);
        config(['abos.dashboards_v2' => true]);
    }

    public function test_customer_and_supplier_tiles_open_their_own_rows(): void
    {
        foreach ([Customer::class, Supplier::class] as $model) {
            $model::query()->toBase()->update(['created_at' => now()->subYear()]);
        }
        foreach ([Customer::query(), Supplier::query()->onlySuppliers()] as $rows) {
            [$off, $new] = $rows->where('is_active', true)->orderBy('id')->limit(2)->get()->all();
            $off->newQuery()->whereKey($off->id)->toBase()->update(['is_active' => false]);
            $new->newQuery()->whereKey($new->id)->toBase()->update(['created_at' => now()]);
        }

        foreach (['total', 'active', 'inactive', 'new_this_month'] as $key) {
            $this->assertRows(CustomerDashboard::dashboard(), __('customer::dashboard.'.$key), 'customers');
            $this->assertRows(SupplierDashboard::dashboard(), __('supplier::dashboard.'.$key), 'suppliers');
        }
    }

    public function test_purchase_tiles_open_their_own_rows(): void
    {
        $this->order('C01-DRAFT', DocumentStatus::DRAFT);
        $this->order('C01-OPEN', DocumentStatus::CONFIRMED);

        $waiting = $this->bill('C01-WAIT', DocumentStatus::DRAFT);
        $owed = $this->bill('C01-OWED', DocumentStatus::CONFIRMED);
        Approval::query()->create([
            'company_id' => $this->company->id, 'approvable_type' => PurchaseBill::class, 'approvable_id' => $waiting->id,
            'module' => 'purchase', 'action' => 'bill', 'amount' => '500', 'status' => Approval::PENDING, 'current_level' => 1,
            'requested_by' => $this->owner->id, 'requested_at' => now(),
        ]);

        $board = PurchaseDashboard::dashboard();
        $this->assertRows($board, __('purchase::dashboard.open_orders'), 'orders');
        $this->assertRows($board, __('purchase::dashboard.awaiting_approval'), 'bills');

        // the money tile: only posted bills with something left to pay
        $bills = collect($this->follow($this->stat($board, __('purchase::dashboard.payable')))->viewData('bills')->items())->pluck('document_no');
        $this->assertContains($owed->document_no, $bills);
        $this->assertNotContains($waiting->document_no, $bills, 'a draft bill is not money owed');
    }

    public function test_stock_tiles_open_their_own_rows(): void
    {
        $empty = Product::query()->active()->orderBy('id')->firstOrFail()->replicate(['public_id']);
        $empty->forceFill(['code' => 'C01-EMPTY', 'name_en' => 'C01 Empty', 'name_bn' => 'C01 Empty', 'barcode' => null, 'reorder_level' => '5'])->save();

        $board = InventoryDashboard::dashboard();
        $this->assertRows($board, __('inventory::overview.below_reorder'), 'products');
        $out = $this->assertRows($board, __('inventory::overview.out_of_stock'), 'products');
        $this->assertContains('C01-EMPTY', collect($out->viewData('products')->items())->pluck('code'));

        $negative = $this->follow($this->stat($board, __('inventory::dashboard.negative_stock')));
        $this->assertNotContains('C01-EMPTY', collect($negative->viewData('products')->items())->pluck('code'), 'zero is not below zero');
    }

    public function test_an_unknown_value_narrows_nothing(): void
    {
        $plain = fn (string $route, string $key, array $q = []): int => $this->get(route($route, $q))->assertOk()->viewData($key)->total();

        $this->order('C01-ANY', DocumentStatus::DRAFT);
        $this->assertSame($plain('purchase.order.index', 'orders'), $plain('purchase.order.index', 'orders', ['stage' => 'zzz']));
        $this->assertSame($plain('inventory.stock.index', 'products'), $plain('inventory.stock.index', 'products', ['level' => 'zzz']));
        $this->assertSame($plain('supplier.index', 'suppliers'), $plain('supplier.index', 'suppliers', ['status' => 'zzz', 'created_from' => 'zzz']));
        foreach (['purchase.order.index' => 'stage', 'inventory.stock.index' => 'level', 'supplier.index' => 'status'] as $route => $key) {
            $this->get(route($route, [$key => ['a', 'b']]))->assertOk();
        }
    }

    public function test_every_link_on_every_module_dashboard_opens(): void
    {
        $links = [];
        foreach (app(ModuleRegistry::class)->all() as $module) {
            if ($module->dashboard === null) {
                continue;
            }
            $board = $module->dashboard::dashboard();
            foreach ([...$board->stats, ...$board->listings] as $one) {
                if (filled($one->href)) {
                    $links[$one->href] = $module->code.' · '.$one->label;
                }
            }
        }

        $this->assertGreaterThan(60, count($links), 'the dashboards were not read');

        $closed = [];
        foreach ($links as $href => $from) {
            $status = $this->get($href)->getStatusCode();
            // ⓘ a screen the company switched off answers 404; OpenLink takes that link away on the page
            if ($status !== 200 && OpenLink::opens($href)) {
                $closed[] = "{$from} → {$href} ({$status})";
            }
        }
        $this->assertSame([], $closed);
    }

    /** The list behind the tile holds exactly the tile's number of rows. */
    private function assertRows(DashboardDefinition $board, string $label, string $key): TestResponse
    {
        $stat = $this->stat($board, $label);
        $this->assertGreaterThan(0, (int) $stat->value, "the setup is wrong: «{$label}» counts nothing");

        $page = $this->follow($stat);
        $this->assertSame((int) $stat->value, $page->viewData($key)->total(), "«{$label}» says {$stat->value}, but its list has other rows: {$stat->href}");

        return $page;
    }

    private function stat(DashboardDefinition $board, string $label): Stat
    {
        $stat = collect($board->stats)->firstWhere('label', $label);
        $this->assertInstanceOf(Stat::class, $stat, "no tile «{$label}»");

        return $stat;
    }

    private function follow(Stat $stat): TestResponse
    {
        return $this->get((string) $stat->href)->assertOk();
    }

    private function order(string $no, string $status): PurchaseOrder
    {
        return PurchaseOrder::query()->create($this->paper($no, $status));
    }

    private function bill(string $no, string $status): PurchaseBill
    {
        return PurchaseBill::query()->create($this->paper($no, $status));
    }

    /** @return array<string, mixed> */
    private function paper(string $no, string $status): array
    {
        return ['company_id' => $this->company->id, 'branch_id' => $this->company->defaultBranch()?->id, 'document_no' => $no,
            'supplier_id' => Supplier::query()->orderBy('id')->value('id'), 'trx_date' => now()->toDateString(),
            'subtotal' => '500', 'total' => '500', 'status' => $status, 'created_by' => $this->owner->id];
    }
}
