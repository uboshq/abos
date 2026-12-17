<?php

declare(strict_types=1);

namespace Tests\Feature\Modules\Sales;

use App\Core\Services\SettingsService;
use App\Core\Support\CompanyContext;
use App\Core\Support\DocumentStatus;
use App\Models\Branch;
use App\Models\Company;
use App\Models\User;
use App\Modules\Accounts\Models\Account;
use App\Modules\Accounts\Models\Voucher;
use App\Modules\Accounts\Services\StandardChart;
use App\Modules\Accounts\Services\VoucherService;
use App\Modules\Customer\Models\Customer;
use App\Modules\Inventory\Models\Product;
use App\Modules\Inventory\Models\Warehouse;
use App\Modules\Inventory\Services\StockService;
use App\Modules\Sales\Models\SalesOrder;
use App\Modules\Sales\Services\SalesOrderService;
use App\Modules\Sales\Support\SalesOrderStatus;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

/**
 * ⭐ লেঅ্যাওয়ে আর প্রি-অর্ডার বাতিলের কিনারা (CO, ১৯ ডিসেম্বর ২০২৬) — [[SalesOrderService::cancel()]]।
 *
 * ⓘ যা ধরে: বাতিলে ক্রেতার জমা (অগ্রিম) তাঁর খাতাতেই থাকে — হারায় না, দ্বিগুণও হয় না, বাতিল কোনো টাকার ভাউচার কাটে না
 *   (ফেরত দেওয়া আলাদা কাজ); ধরা মাল ছাড়া পায়, Reserved আগের জায়গায়; দ্বিতীয় বাতিল থামে, মাল বা টাকা আবার নড়ে না;
 *   এক শাখায় বাঁধা কর্মী অন্য শাখার লেঅ্যাওয়ে খুলতে বা বাতিল করতে পারেন না (৪০৪)।
 */
final class ALayawayCancelledGivesBackOnceTest extends TestCase
{
    use RefreshDatabase;

    private Company $company;

    private Customer $customer;

    private Warehouse $warehouse;

    private Product $product;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DemoSeeder::class);
        $this->company = Company::query()->where('code', 'TDEPOT')->firstOrFail();
        CompanyContext::set($this->company->id, $this->company->defaultBranch()?->id);
        $this->actingAs(User::query()->where('email', 'owner@abos.test')->firstOrFail());
        app(StandardChart::class)->install();
        app(SettingsService::class)->set('sales.screen_orders', true);
        app(SettingsService::class)->set('sales.reserve_on_order', true);

        $this->customer = Customer::query()->where('name_en', 'Rahim Traders')->firstOrFail();
        Customer::query()->whereKey($this->customer->id)->update(['credit_limit' => '100000000']);
        $this->warehouse = Warehouse::query()->where('is_default', true)->firstOrFail();
        $this->product = Product::query()->where('track_batch', false)->where('is_active', true)->where('sale_price', '>', 0)->orderBy('id')->firstOrFail();
        app(StockService::class)->move(product: $this->product, warehouse: $this->warehouse,
            sourceType: StockService::ADJUSTMENT, sourceId: $this->product->id, floor: '50');
    }

    /** @return array<string, array{string}> */
    public static function sources(): array
    {
        return ['layaway' => [SalesOrderStatus::SOURCE_LAYAWAY], 'preorder' => [SalesOrderStatus::SOURCE_PREORDER]];
    }

    #[DataProvider('sources')]
    public function test_cancelling_keeps_the_deposit_on_the_buyers_books_and_frees_the_goods_once(string $source): void
    {
        $reservedBefore = $this->reserved();
        $order = $this->confirmed($source, '3');
        $this->deposit('500');
        $owedAfterDeposit = $this->owed();
        $vouchers = Voucher::query()->count();

        app(SalesOrderService::class)->cancel($order->fresh(['lines']), 'Buyer changed mind');

        $this->assertSame(DocumentStatus::CANCELLED, $order->fresh()->status);
        $this->assertSame(0, bccomp($owedAfterDeposit, $this->owed(), 4), '⛔ বাতিলে ক্রেতার জমা হারাল বা বদলাল।');
        $this->assertSame($vouchers, Voucher::query()->count(), '⛔ বাতিল নিজে টাকার ভাউচার কাটল।');
        $this->assertSame(0, bccomp($reservedBefore, $this->reserved(), 4), '⛔ বাতিলের পরেও মাল ধরা রইল।');

        try {
            app(SalesOrderService::class)->cancel($order->fresh(['lines']), 'Again');
            $this->fail('⛔ দ্বিতীয়বার বাতিল হলো।');
        } catch (\Illuminate\Validation\ValidationException $e) {
            $this->assertArrayHasKey('status', $e->errors());
        }

        $this->assertSame(0, bccomp($owedAfterDeposit, $this->owed(), 4), '⛔ দ্বিতীয় বাতিলে টাকা আবার নড়ল।');
        $this->assertSame(0, bccomp($reservedBefore, $this->reserved(), 4), '⛔ দ্বিতীয় বাতিলে মাল আবার ছাড়া হলো — Reserved নিচে নামল।');
    }

    public function test_cancelling_twice_over_the_web_gives_back_once(): void
    {
        $reservedBefore = $this->reserved();
        $order = $this->confirmed(SalesOrderStatus::SOURCE_LAYAWAY, '2');

        $this->post(route('sales.order.cancel', $order->id), ['reason' => 'First'])->assertSessionHasNoErrors();
        $this->post(route('sales.order.cancel', $order->id), ['reason' => 'Second'])->assertSessionHasErrors('status');

        $this->assertSame('First', $order->fresh()->cancel_reason);
        $this->assertSame(0, bccomp($reservedBefore, $this->reserved(), 4));
    }

    public function test_a_branch_clerk_cannot_open_or_cancel_another_branchs_layaway(): void
    {
        $order = $this->confirmed(SalesOrderStatus::SOURCE_LAYAWAY, '1');
        $away = (int) Branch::query()->create(['company_id' => $this->company->id, 'code' => 'LW-AWAY', 'name_en' => 'Away branch', 'is_active' => true])->id;
        DB::table('sal_orders')->where('id', $order->id)->update(['branch_id' => $away]);
        $here = (int) $this->company->defaultBranch()?->id;

        $clerk = User::factory()->create(['is_active' => true, 'current_company_id' => $this->company->id, 'current_branch_id' => $here, 'view_all_branches' => false]);
        $clerk->companies()->attach($this->company->id, ['is_active' => true]);
        // ⓘ নাগালও এই শাখায় বাঁধা — [[OpensInReach]] লিংক নাগাল ধরে খোলে, মাথার বাছা শাখা ধরে নয়
        \App\Models\UserDataScope::query()->create(['company_id' => $this->company->id, 'user_id' => $clerk->id,
            'scope_type' => \App\Models\UserDataScope::BRANCH, 'scope_id' => $here]);
        foreach (['sales.order.view', 'sales.order.cancel', 'sales.order.create', 'pos.view'] as $key) {
            Permission::findOrCreate($key, 'web');
        }
        $clerk->givePermissionTo(['sales.order.view', 'sales.order.cancel', 'sales.order.create', 'pos.view']);
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        $this->actingAs($clerk->fresh());
        CompanyContext::set($this->company->id, $here);

        $this->get(route('sales.order.show', $order->id))->assertNotFound();
        $this->post(route('sales.order.cancel', $order->id), ['reason' => 'Not mine'])->assertNotFound();
        $this->assertNotSame(DocumentStatus::CANCELLED, DB::table('sal_orders')->where('id', $order->id)->value('status'));

        $rows = collect($this->get(route('pos.layaway'))->assertOk()->viewData('rows'))->map(fn (array $r) => $r[0]['text'])->all();
        $this->assertNotContains($order->document_no, $rows, '⛔ অন্য শাখার লেঅ্যাওয়ে তালিকায় এল।');
    }

    private function confirmed(string $source, string $qty): SalesOrder
    {
        $this->post(route('sales.order.store'), [
            'source' => $source, 'customer_id' => $this->customer->id, 'warehouse_id' => $this->warehouse->id, 'trx_date' => now()->toDateString(),
            'lines' => [['product_id' => $this->product->id, 'ordered_qty' => $qty, 'rate' => (string) $this->product->sale_price]],
        ])->assertSessionHasNoErrors();
        $order = SalesOrder::query()->latest('id')->firstOrFail();

        return app(SalesOrderService::class)->confirm($order->fresh(['lines']))->fresh(['lines']);
    }

    private function deposit(string $amount): void
    {
        $vouchers = app(VoucherService::class);
        $cash = Account::query()->postable()->active()->where('money_kind', Account::CASH)->orderBy('code')->firstOrFail();
        $vouchers->post($vouchers->create([
            'type' => Voucher::RECEIPT, 'trx_date' => now()->toDateString(), 'branch_id' => CompanyContext::branchId(), 'instrument' => 'cash',
            'party_type' => 'customer', 'party_id' => $this->customer->id, 'narration' => 'Layaway deposit',
        ], $vouchers->twoLineEntry(type: Voucher::RECEIPT, fromAccountId: (int) StandardChart::accountFor(StandardChart::RECEIVABLE)->id,
            toAccountId: (int) $cash->id, amount: $amount)));
    }

    private function owed(): string
    {
        return Customer::query()->findOrFail($this->customer->id)->outstanding();
    }

    private function reserved(): string
    {
        return (string) app(StockService::class)->statesFor($this->product, $this->warehouse)['reserved'];
    }
}
