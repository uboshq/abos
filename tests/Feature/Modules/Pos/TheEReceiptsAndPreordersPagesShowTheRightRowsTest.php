<?php

declare(strict_types=1);

namespace Tests\Feature\Modules\Pos;

use App\Core\Services\SettingsService;
use App\Core\Support\CompanyContext;
use App\Models\Company;
use App\Models\PartyMessage;
use App\Models\User;
use App\Modules\Accounts\Services\CashTillService;
use App\Modules\Accounts\Services\StandardChart;
use App\Modules\Customer\Models\Customer;
use App\Modules\Inventory\Models\Product;
use App\Modules\Inventory\Models\Warehouse;
use App\Modules\Inventory\Services\StockService;
use App\Modules\Sales\Models\SalesInvoice;
use App\Modules\Sales\Models\SalesOrder;
use App\Modules\Sales\Services\PosService;
use App\Modules\Sales\Services\ShiftService;
use App\Modules\Sales\Support\SalesOrderStatus;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Collection;
use Tests\TestCase;

/**
 * ⭐ ই-রসিদের পাতা (কোন বিল পাঠানো, কোনটা নয়) আর প্রি-অর্ডারের পাতা (কেবল প্রি-অর্ডার) — মালিক, ১৭–১৮ ডিসেম্বর ২০২৬।
 *
 * ভাঙার উপায়:
 * - [[RetailBooksController::eReceipts()]]-এ শেষ বার্তা না পড়লে, বা ব্যর্থকে সফলের রঙে দেখালে — ই-রসিদের পরীক্ষা লাল।
 * - [[RetailBooksController::preorders()]] অন্য source দেখালে — প্রি-অর্ডারের পরীক্ষা লাল।
 */
final class TheEReceiptsAndPreordersPagesShowTheRightRowsTest extends TestCase
{
    use RefreshDatabase;

    private Company $company;

    private User $owner;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DemoSeeder::class);
        $this->company = Company::query()->where('code', 'TDEPOT')->firstOrFail();
        CompanyContext::set($this->company->id, $this->company->defaultBranch()?->id);
        $this->owner = User::query()->where('email', 'owner@abos.test')->firstOrFail();
        $this->actingAs($this->owner);
        app(StandardChart::class)->install();
        app(SettingsService::class)->set('sales.screen_pos', true);
        app(SettingsService::class)->set('sales.screen_orders', true);
    }

    /** @return Collection<string, array<int, mixed>> */
    private function rows(string $route): Collection
    {
        return collect($this->get(route($route))->assertOk()->viewData('rows'))->keyBy(fn (array $row) => $row[0]['text']);
    }

    // ══ ই-রসিদ ══════════════════════════════════════════════════════════════

    private function bill(string $key): SalesInvoice
    {
        return app(PosService::class)->checkout(
            ['warehouse_id' => Warehouse::query()->where('is_default', true)->firstOrFail()->id, 'paid' => '100', 'idempotency_key' => $key],
            [['product_id' => Product::query()->firstOrFail()->id, 'qty' => '1', 'rate' => '100']],
        )['invoice'];
    }

    private function message(SalesInvoice $bill, string $status, string $channel = PartyMessage::WAME): void
    {
        PartyMessage::query()->create([
            'company_id' => $this->company->id,
            'branch_id' => $bill->branch_id,
            'channel' => $channel,
            'document_type' => 'sales_invoice',
            'document_id' => $bill->id,
            'document_no' => $bill->document_no,
            'party_type' => 'customer',
            'party_id' => $bill->customer_id,
            'party_name' => 'Test buyer',
            'phone' => '01700000000',
            'locale' => 'bn',
            'body' => 'Your receipt',
            'sent_by' => $this->owner->id,
            'status' => $status,
        ]);
    }

    public function test_the_e_receipts_page_tells_sent_failed_and_not_sent_bills_apart(): void
    {
        $till = app(CashTillService::class)->create(['name_en' => 'Counter E', 'name_bn' => 'কাউন্টার E', 'holder_id' => $this->owner->id]);
        app(ShiftService::class)->open($till, '0');

        $sent = $this->bill('er-1');
        $failed = $this->bill('er-2');
        $quiet = $this->bill('er-3');
        $twice = $this->bill('er-4');

        $this->message($sent, PartyMessage::SENT);
        $this->message($failed, PartyMessage::FAILED);
        // ⓘ দুবার পাঠানো — শেষটাই অবস্থা, আর গোনা (×2)
        $this->message($twice, PartyMessage::FAILED);
        $this->message($twice, PartyMessage::DELIVERED);

        $rows = $this->rows('pos.e_receipts');
        foreach ([$sent, $failed, $quiet, $twice] as $bill) {
            $this->assertTrue($rows->has($bill->document_no), "⛔ পাকা বিল {$bill->document_no} ই-রসিদের পাতায় নেই।");
        }

        $state = fn (SalesInvoice $bill): array => $rows[$bill->document_no][5];

        $this->assertStringStartsWith(__('pos::books.ereceipt.state.sent').' · WAME', $state($sent)['text']);
        $this->assertSame('ok', $state($sent)['tone'], '⛔ পাঠানো বিল সবুজে নয়।');

        $this->assertStringStartsWith(__('pos::books.ereceipt.state.failed'), $state($failed)['text']);
        $this->assertSame('bad', $state($failed)['tone'], '⛔ ব্যর্থ পাঠানো লালে নয়।');

        $this->assertSame(__('pos::books.ereceipt.not_sent'), $state($quiet)['text'], '⛔ না-পাঠানো বিল "পাঠানো হয়নি" বলে না।');
        $this->assertSame('warn', $state($quiet)['tone']);

        $this->assertStringStartsWith(__('pos::books.ereceipt.state.delivered'), $state($twice)['text'], '⛔ দুবারের বিলে শেষ অবস্থা দেখায় না।');
        $this->assertStringEndsWith('(×2)', $state($twice)['text'], '⛔ কতবার পাঠানো হলো, লেখা নেই।');
        $this->assertSame('ok', $state($twice)['tone']);
    }

    // ══ প্রি-অর্ডার ═══════════════════════════════════════════════════════

    public function test_the_preorders_page_shows_preorders_only(): void
    {
        $customer = Customer::query()->where('name_en', 'Rahim Traders')->firstOrFail();
        Customer::query()->whereKey($customer->id)->update(['credit_limit' => '100000000']);
        $warehouse = Warehouse::query()->where('is_default', true)->firstOrFail();
        $product = Product::query()->where('track_batch', false)->where('is_active', true)->where('sale_price', '>', 0)->orderBy('id')->firstOrFail();
        app(StockService::class)->move(product: $product, warehouse: $warehouse, sourceType: StockService::ADJUSTMENT, sourceId: $product->id, floor: '50');

        $order = function (?string $source) use ($customer, $warehouse, $product): SalesOrder {
            $this->post(route('sales.order.store'), array_filter([
                'source' => $source,
                'customer_id' => $customer->id,
                'warehouse_id' => $warehouse->id,
                'trx_date' => now()->toDateString(),
                'lines' => [['product_id' => $product->id, 'ordered_qty' => '1', 'rate' => (string) $product->sale_price]],
            ], fn ($v) => $v !== null))->assertSessionHasNoErrors();

            return SalesOrder::query()->latest('id')->firstOrFail();
        };

        $pre = $order(SalesOrderStatus::SOURCE_PREORDER);
        $this->assertSame(SalesOrderStatus::SOURCE_PREORDER, $pre->source, '⛔ প্রি-অর্ডারের আদেশে source=preorder বসেনি।');
        $layaway = $order(SalesOrderStatus::SOURCE_LAYAWAY);
        $plain = $order(null);

        $rows = $this->rows('pos.preorders');
        $this->assertTrue($rows->has($pre->document_no), '⛔ প্রি-অর্ডার পাতায় নেই।');
        $this->assertFalse($rows->has($layaway->document_no), '⛔ লেঅ্যাওয়ের আদেশ প্রি-অর্ডারের পাতায় এল।');
        $this->assertFalse($rows->has($plain->document_no), '⛔ সাধারণ আদেশ প্রি-অর্ডারের পাতায় এল।');
    }
}
