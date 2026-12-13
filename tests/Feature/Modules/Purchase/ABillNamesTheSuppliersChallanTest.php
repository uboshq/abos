<?php

declare(strict_types=1);

namespace Tests\Feature\Modules\Purchase;

use App\Core\Support\CompanyContext;
use App\Models\Company;
use App\Models\User;
use App\Modules\Accounts\Services\StandardChart;
use App\Modules\Inventory\Models\Product;
use App\Modules\Inventory\Models\Warehouse;
use App\Modules\Purchase\Models\PurchaseBill;
use App\Modules\Purchase\Services\DirectPurchaseService;
use App\Modules\Purchase\Services\PurchaseBillService;
use App\Modules\Supplier\Models\Supplier;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\View;
use Tests\TestCase;

/**
 * ⭐ বিলে সাপ্লায়ারের চালান নম্বর — 12 Dec 2026, মালিকের "ওকে" দেওয়া ক্রয় কাউন্টার (নমুনা পর্দা 2)।
 *
 * দাবি:
 * - সরাসরি ক্রয় (কাউন্টারও) চালান নম্বর বিলে রাখে — ছাঁটা, খালি হলে null।
 * - একই সাপ্লায়ারের একই চালান দ্বিতীয়বার: সারাংশে সতর্কতা (কোন বিলে আগে এসেছিল), কিন্তু বিল থামে না।
 *   অন্য সাপ্লায়ারের একই নম্বরে সতর্কতা নেই।
 * - বিলের পাতা আর ছাপা চালান নম্বর দেখায়।
 */
final class ABillNamesTheSuppliersChallanTest extends TestCase
{
    use RefreshDatabase;

    private Product $cover;

    private Supplier $supplier;

    private Supplier $other;

    private Warehouse $warehouse;

    private int $n = 0;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DemoSeeder::class);
        $company = Company::query()->where('code', 'TDEPOT')->firstOrFail();
        CompanyContext::set($company->id, $company->defaultBranch()?->id);
        $this->actingAs(User::query()->where('email', 'owner@abos.test')->firstOrFail());
        app(StandardChart::class)->install();

        $this->warehouse = Warehouse::query()->where('is_default', true)->firstOrFail();
        [$this->supplier, $this->other] = Supplier::query()->orderBy('id')->take(2)->get()->all();
        $this->cover = Product::query()->whereNull('tax_id')->where('track_batch', false)->where('qc_required', false)->orderBy('id')->firstOrFail();
        $this->cover->forceFill(['track_serial' => false, 'sale_price' => '40'])->save();
    }

    public function test_the_challan_lands_on_the_bill_trimmed_and_an_empty_one_is_null(): void
    {
        $bill = $this->buy($this->supplier, '  SMD/2026/7741 ');
        $this->assertSame('SMD/2026/7741', $bill->fresh()->supplier_challan_no);

        $none = $this->buy($this->supplier, '   ');
        $this->assertNull($none->fresh()->supplier_challan_no);
    }

    public function test_the_same_challan_again_warns_but_never_stops(): void
    {
        $first = $this->buy($this->supplier, 'CH-1');

        $warning = __('purchase::overview_confirm.challan_seen', ['no' => 'CH-1', 'bill' => $first->document_no]);
        $this->post(route('purchase.direct.overview'), $this->form($this->supplier, 'CH-1'))
            ->assertOk()->assertSee($warning);

        // ⓘ অন্য সাপ্লায়ারের একই নম্বর — অন্য চালান, সতর্কতা নয়
        $this->post(route('purchase.direct.overview'), $this->form($this->other, 'CH-1'))
            ->assertOk()->assertDontSee($warning);

        // ⛔ থামা নয় — দ্বিতীয় বিলটাও হয়
        $second = $this->buy($this->supplier, 'CH-1');
        $this->assertNotSame($first->id, $second->id);
        $this->assertSame(2, PurchaseBill::query()->where('supplier_challan_no', 'CH-1')->count());
        $this->assertSame($first->id, app(PurchaseBillService::class)->challanSeenBefore($this->supplier->id, 'CH-1', $second->id)?->id);
    }

    public function test_the_bill_page_and_its_print_show_the_challan(): void
    {
        $bill = $this->buy($this->supplier, 'CH-PRINT-9');

        $this->get(route('purchase.bill.show', $bill))->assertOk()
            ->assertSee(__('purchase::field.supplier_challan_no'))->assertSee('CH-PRINT-9');
        /*
         * ⓘ ক্রয়ের সব কাগজ PDF — মাপ দিলেও (PurchasePrintController::pdf())। তাই PDF-টা নিশ্চিত করে, যে ছাঁচে আঁকা হলো
         *   তার তথ্য ধরে আবার আঁকি আর চালানটা খুঁজি ([[TheNewPurchaseBillPaperTest]]-এর মতো; 13 Dec 2026 — আগে এখানে HTML ধরা হত, আর
         *   নতুন A4 কাগজে চালান আসতই না)।
         */
        $seen = [];
        View::composer('purchase::print.bill-modern', function ($v) use (&$seen) {
            $seen = $v->getData();
        });
        $this->get(route('purchase.print.bill', ['bill' => $bill->id, 'paper' => 'a4']))->assertOk()->assertHeader('Content-Type', 'application/pdf');
        $this->assertNotSame([], $seen, '⛔ বিলটা নতুন A4 কাগজে আঁকা হয়নি।');
        View::flushState();
        $paper = view('purchase::print.bill-modern', $seen)->render();
        $this->assertStringContainsString('CH-PRINT-9', $paper, '⛔ সরবরাহকারীর চালান ছাপা কাগজে নেই।');
        $this->assertStringContainsString((string) __('purchase::bill_paper.challan_no'), $paper);
    }

    private function buy(Supplier $supplier, string $challan): PurchaseBill
    {
        return app(DirectPurchaseService::class)->complete([
            'supplier_id' => $supplier->id,
            'warehouse_id' => $this->warehouse->id,
            'trx_date' => now()->toDateString(),
            'supplier_bill_no' => 'CB-'.(++$this->n),
            'supplier_challan_no' => $challan,
            'unload_mode' => 'supplier',
        ], [['product_id' => $this->cover->id, 'qty' => '2', 'rate' => '30', 'sales_price' => '40']])['bill'];
    }

    /** @return array<string, mixed> */
    private function form(Supplier $supplier, string $challan): array
    {
        return [
            'supplier_id' => $supplier->id,
            'warehouse_id' => $this->warehouse->id,
            'supplier_bill_no' => 'CBF-'.(++$this->n),
            'supplier_challan_no' => $challan,
            'unload_mode' => 'supplier',
            'lines' => [['product_id' => $this->cover->id, 'unit_id' => $this->cover->unit_id, 'qty' => '2', 'rate' => '30', 'sales_price' => '40']],
        ];
    }
}
