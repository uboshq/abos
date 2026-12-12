<?php

declare(strict_types=1);

namespace Tests\Feature\Modules\Purchase;

use App\Core\Support\CompanyContext;
use App\Core\Support\DocumentStatus;
use App\Models\AuditTrail;
use App\Models\Company;
use App\Models\User;
use App\Modules\Accounts\Services\StandardChart;
use App\Modules\Inventory\Models\Product;
use App\Modules\Inventory\Models\Warehouse;
use App\Modules\Inventory\Services\StockService;
use App\Modules\Purchase\Models\PurchaseOrder;
use App\Modules\Purchase\Services\PurchaseBillService;
use App\Modules\Purchase\Services\PurchaseOrderService;
use App\Modules\Purchase\Services\ReorderDrafts;
use App\Modules\Supplier\Models\Supplier;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * ⭐ কম স্টক → ক্রয়াদেশের খসড়া ([[ReorderDrafts]]) — রিটেইল পরিকল্পনা অংশ ৬, কাজ ৩ (কোঅর্ডিনেটর, 12 Dec 2026)।
 *
 * ⓘ কতটা = [[StockReports::replenishment()]]-এর নিয়ম, তার উপর "পথে থাকা" আদেশ বাদ; সরবরাহকারী আর দর শেষ পাকা বিল থেকে;
 * ⛔ কেবল খসড়া, কখনো নিজে পাকা নয়।
 */
final class LowStockDraftsAPurchaseOrderTest extends TestCase
{
    use RefreshDatabase;

    private Warehouse $warehouse;

    private Supplier $supplier;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DemoSeeder::class);
        $company = Company::query()->where('code', 'TDEPOT')->firstOrFail();
        CompanyContext::set($company->id, $company->defaultBranch()?->id);
        $this->actingAs(User::query()->where('email', 'owner@abos.test')->firstOrFail());
        app(StandardChart::class)->install();

        $this->warehouse = Warehouse::query()->where('is_default', true)->firstOrFail();
        $this->supplier = Supplier::query()->orderBy('id')->firstOrFail();

        // ⓘ শুরুতে কোনো পণ্যে স্তর নেই — পরীক্ষা নিজে যেটায় বসায় কেবল সেটাই তালিকায়
        Product::query()->update(['reorder_level' => 0, 'max_level' => null, 'reorder_qty' => null]);
    }

    public function test_a_low_product_lands_on_a_draft_for_its_last_supplier_at_its_last_rate(): void
    {
        $p = $this->product(0);
        $this->bought($p, '4', '75');                  // হাতে 4, শেষ দর 75
        $p->forceFill(['reorder_level' => '10', 'max_level' => '30'])->save();

        $result = app(ReorderDrafts::class)->draft($this->warehouse);

        $this->assertCount(1, $result['orders']);
        $order = $result['orders'][0]->fresh(['lines']);
        $this->assertSame(DocumentStatus::DRAFT, $order->status, '⛔ খসড়া নয় — নিজে পাকা হয়ে গেল।');
        $this->assertSame($this->supplier->id, (int) $order->supplier_id, '⛔ শেষ সরবরাহকারী নয়।');
        $this->assertSame($this->warehouse->id, (int) $order->warehouse_id);
        $line = $order->lines->firstWhere('product_id', $p->id);
        $this->assertNotNull($line);
        $available = app(StockService::class)->statesForAll()[$p->id]['available'];
        $this->assertSame(0, bccomp(bcsub('30', $available, 4), (string) $line->ordered_qty, 4), '⛔ সর্বোচ্চ − হাতে নয়।');
        $this->assertSame(0, bccomp('75', (string) $line->rate, 4), '⛔ শেষ বিলের দর নয়।');
        $this->assertTrue(AuditTrail::query()->where('action', 'reorder_drafted')->where('auditable_id', $order->id)->exists(), '⛔ অডিটে নেই।');
    }

    public function test_running_it_twice_does_not_order_the_same_shortfall_again(): void
    {
        $p = $this->product(0);
        $this->bought($p, '2', '50');
        $p->forceFill(['reorder_level' => '10', 'reorder_qty' => '24'])->save();

        $first = app(ReorderDrafts::class)->draft($this->warehouse);
        $this->assertSame(0, bccomp('24', (string) $first['orders'][0]->lines()->firstOrFail()->ordered_qty, 4), '⛔ একবারের অর্ডারের পরিমাণ নয়।');

        $second = app(ReorderDrafts::class)->draft($this->warehouse);
        $this->assertSame([], $second['orders'], '⛔ পথে থাকা আদেশ গোনা হয়নি — একই ঘাটতির দ্বিতীয় আদেশ।');
        $this->assertContains(['product_id' => $p->id, 'reason' => ReorderDrafts::ON_ORDER], $second['skipped']);

        // ⓘ আদেশ বাতিল হলে আবার প্রস্তাব আসে
        app(PurchaseOrderService::class)->cancel($first['orders'][0]->fresh(), 'ভুল');
        $this->assertCount(1, app(ReorderDrafts::class)->draft($this->warehouse)['orders']);
    }

    public function test_without_max_or_order_qty_it_fills_to_the_level_and_skips_what_it_cannot_know(): void
    {
        $p = $this->product(0);
        $this->bought($p, '3', '20');
        $p->forceFill(['reorder_level' => '10'])->save();

        $never = $this->product(1);                       // কখনো কেনা হয়নি — সরবরাহকারী জানা নেই
        $never->forceFill(['reorder_level' => '5'])->save();

        $plenty = $this->product(2);
        $this->bought($plenty, '50', '10');
        $plenty->forceFill(['reorder_level' => '5'])->save();  // কম নয়

        $result = app(ReorderDrafts::class)->draft($this->warehouse);
        $lines = PurchaseOrder::query()->whereKey(collect($result['orders'])->pluck('id'))->with('lines')->get()->flatMap->lines;

        $available = app(StockService::class)->statesForAll()[$p->id]['available'];
        $this->assertSame(0, bccomp(bcsub('10', $available, 4), (string) $lines->firstWhere('product_id', $p->id)?->ordered_qty, 4), '⛔ স্তর পর্যন্ত ভরা নয়।');
        $this->assertNull($lines->firstWhere('product_id', $never->id), '⛔ সরবরাহকারী না জেনেও আদেশে বসল।');
        $this->assertContains(['product_id' => $never->id, 'reason' => ReorderDrafts::NO_SUPPLIER], $result['skipped']);
        $this->assertNull($lines->firstWhere('product_id', $plenty->id), '⛔ কম নয় এমন পণ্যও আদেশে।');
    }

    /** ⛔ অন্য কোম্পানির দেয়াল — ওদের পণ্য বা আদেশ ছোঁয়া হয় না */
    public function test_another_companys_products_and_orders_are_untouched(): void
    {
        $p = $this->product(0);
        $this->bought($p, '1', '10');
        $p->forceFill(['reorder_level' => '10'])->save();

        $other = Company::query()->where('code', 'FMART')->firstOrFail();
        $theirsBefore = CompanyContext::forCompany((int) $other->id, fn () => PurchaseOrder::query()->count());

        $result = app(ReorderDrafts::class)->draft($this->warehouse);

        $this->assertTrue(collect($result['orders'])->every(fn (PurchaseOrder $o) => (int) $o->company_id === (int) CompanyContext::id()));
        $this->assertSame($theirsBefore, CompanyContext::forCompany((int) $other->id, fn () => PurchaseOrder::query()->count()), '⛔ অন্য কোম্পানিতে আদেশ বসল।');
    }

    /** ⓘ ইতিহাসহীন নতুন পণ্য — ডেমোর মজুদ বা বিল মিশে না যায় (কোনো বিল নেই, মজুদ শূন্য) */
    private function product(int $nth): Product
    {
        $base = Product::query()->where('is_active', true)->where('track_batch', false)->where('track_serial', false)
            ->where('qc_required', false)->whereNull('tax_id')->orderBy('id')->firstOrFail();
        $copy = $base->replicate();
        $copy->forceFill(['code' => 'RO-NEW-'.$nth, 'barcode' => null, 'public_id' => (string) Str::uuid(),
            'reorder_level' => 0, 'max_level' => null, 'reorder_qty' => null])->save();

        return $copy->fresh();
    }

    /** একটা পাকা বিল — হাতে মাল আর "শেষ দর/সরবরাহকারী" দুইটাই বসায় (মাল তাকে তোলা, যাতে বেচা-যোগ্য হয়) */
    private function bought(Product $p, string $qty, string $rate): void
    {
        $bills = app(PurchaseBillService::class);
        $bill = $bills->confirm($bills->create(
            ['supplier_id' => $this->supplier->id, 'warehouse_id' => $this->warehouse->id, 'trx_date' => now()->toDateString(), 'supplier_bill_no' => 'RO-'.$p->id.'-'.$qty],
            [['product_id' => $p->id, 'qty' => $qty, 'rate' => $rate]],
        ));
        $stock = app(StockService::class);
        $stock->place($p, $this->warehouse, $qty, sourceType: \App\Modules\Purchase\Models\PurchaseBill::STOCK_SOURCE, sourceId: (int) $bill->id);
    }
}
