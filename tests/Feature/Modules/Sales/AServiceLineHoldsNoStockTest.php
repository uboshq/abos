<?php

declare(strict_types=1);

namespace Tests\Feature\Modules\Sales;

use App\Core\Support\CompanyContext;
use App\Models\Company;
use App\Models\User;
use App\Modules\Customer\Models\Customer;
use App\Modules\Inventory\Models\Product;
use App\Modules\Inventory\Models\StockMovement;
use App\Modules\Inventory\Models\Warehouse;
use App\Modules\Inventory\Services\ProductService;
use App\Modules\Inventory\Services\StockService;
use App\Modules\MasterData\Models\ReasonCode;
use App\Modules\Sales\Models\SalesInvoice;
use App\Modules\Sales\Services\PosService;
use App\Modules\Sales\Services\SalesInvoiceService;
use App\Modules\Sales\Services\SalesReturnService;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

/**
 * ⭐ সেবা পণ্য (`is_service`) — মজুদ, খরচের স্তর, সংরক্ষণ কিছুই নেই; মালের লাইন আগের মতোই (CO সিদ্ধান্ত ক, ১৬ ডিসেম্বর ২০২৬)।
 *
 * ⓘ প্রতিটা ছোঁয়া জায়গার একটা করে পরীক্ষা: [[StockService::move()]] · [[ProductService::update()]] ·
 * [[SalesInvoiceService::confirm()]] + `takeCostFromLayers()` · [[ParkedStockReservation]] · [[SalesReturnService::confirm()]]।
 */
final class AServiceLineHoldsNoStockTest extends TestCase
{
    use RefreshDatabase;

    private Product $goods;

    private Product $labour;

    private Warehouse $warehouse;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DemoSeeder::class);

        $company = Company::query()->where('code', 'TDEPOT')->firstOrFail();
        CompanyContext::set($company->id, $company->defaultBranch()?->id);
        $this->actingAs(User::query()->where('email', 'owner@abos.test')->firstOrFail());

        $this->goods = Product::query()->firstOrFail();
        $this->warehouse = Warehouse::query()->where('is_default', true)->firstOrFail();

        app(StockService::class)->move(
            product: $this->goods,
            warehouse: $this->warehouse,
            sourceType: 'test_opening',
            sourceId: $this->goods->id,
            floor: '50',
        );

        $labour = $this->goods->replicate();
        $labour->forceFill([
            'public_id' => null,
            'code' => 'SVC-LABOUR-T',
            'barcode' => null,
            'name_en' => 'Repair labour',
            'is_service' => true,
            'track_batch' => false,
            'track_serial' => false,
            'qc_required' => false,
        ])->save();
        $this->labour = $labour->fresh();
    }

    public function test_the_stock_door_refuses_a_service_product(): void
    {
        $this->expectException(ValidationException::class);

        app(StockService::class)->move(
            product: $this->labour,
            warehouse: $this->warehouse,
            sourceType: 'test_opening',
            sourceId: $this->labour->id,
            floor: '1',
        );
    }

    public function test_a_product_with_stock_cannot_turn_into_a_service(): void
    {
        try {
            app(ProductService::class)->update($this->goods, ['is_service' => true]);
            $this->fail('⛔ মজুদ নড়া পণ্য সেবা হয়ে গেল — পুরনো চলাচল আর খরচের স্তর অর্থহীন।');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('is_service', $e->errors());
        }

        $this->assertFalse($this->goods->fresh()->isService());
    }

    public function test_an_untouched_product_may_still_change_its_kind(): void
    {
        app(ProductService::class)->update($this->labour, ['is_service' => false]);

        $this->assertFalse($this->labour->fresh()->isService(), 'চলাচল বা বিক্রি নেই এমন পণ্যে বদল চলার কথা।');
    }

    public function test_a_bill_with_labour_moves_only_the_goods_and_costs_only_the_goods(): void
    {
        $floor = app(StockService::class)->floorQty($this->goods, $this->warehouse);

        $invoice = app(PosService::class)->resume($this->park());
        $invoice = app(SalesInvoiceService::class)->confirm($invoice->fresh(['lines.product']), '800');

        $this->assertSame(0, StockMovement::query()->where('product_id', $this->labour->id)->count(),
            '⛔ সেবা লাইনে মজুদ নড়েছে।');
        $this->assertSame(0, bccomp(bcsub($floor, app(StockService::class)->floorQty($this->goods, $this->warehouse), 4), '2', 4),
            'মালের লাইন আগের মতো ২টা কমানোর কথা।');

        $labourLine = $invoice->lines->firstWhere('product_id', $this->labour->id);
        $this->assertSame(0, bccomp((string) $labourLine->fresh()->unit_cost, '0', 4), '⛔ সেবা লাইনে খরচ বসেছে।');
        $this->assertSame(0, bccomp((string) $invoice->fresh()->total, '800', 4), 'আয় দুই লাইন মিলিয়ে।');
    }

    public function test_a_parked_bill_reserves_only_the_goods(): void
    {
        $reserved = app(StockService::class)->reservedQty($this->goods, $this->warehouse);

        $this->park();

        $this->assertSame(0, StockMovement::query()->where('product_id', $this->labour->id)->count(),
            '⛔ ধরে রাখা বিলে সেবা লাইনের মাল আটকানো হয়েছে।');
        $this->assertSame(0, bccomp(bcsub(app(StockService::class)->reservedQty($this->goods, $this->warehouse), $reserved, 4), '2', 4),
            'মালের লাইন আগের মতো ২টা আটকানোর কথা।');
    }

    public function test_returning_labour_brings_no_goods_back(): void
    {
        $sale = app(SalesInvoiceService::class)->confirm(
            app(PosService::class)->resume($this->park())->fresh(['lines.product']), '800',
        );

        $return = app(SalesReturnService::class)->create([
            'customer_id' => $sale->customer_id,
            'warehouse_id' => $this->warehouse->id,
            'sales_invoice_id' => $sale->id,
            'reason_code_id' => ReasonCode::query()->inContext(ReasonCode::SALES_RETURN)->value('id'),
            'trx_date' => now()->toDateString(),
        ], [[
            'product_id' => $this->labour->id,
            'sales_invoice_line_id' => $sale->lines()->where('product_id', $this->labour->id)->value('id'),
            'qty' => '1',
        ]]);

        app(SalesReturnService::class)->confirm($return->fresh(['lines.product']), approvedUpstream: true);

        $this->assertSame(0, StockMovement::query()->where('product_id', $this->labour->id)->count(),
            '⛔ মজুরি ফেরতে গুদামে ভূতুড়ে মাল ঢুকেছে।');
    }

    private function park(): SalesInvoice
    {
        return app(PosService::class)->park(
            ['warehouse_id' => $this->warehouse->id, 'customer_id' => Customer::query()->value('id')],
            [
                ['product_id' => $this->goods->id, 'qty' => '2', 'rate' => '100'],
                ['product_id' => $this->labour->id, 'qty' => '1', 'rate' => '600'],
            ],
        );
    }
}
