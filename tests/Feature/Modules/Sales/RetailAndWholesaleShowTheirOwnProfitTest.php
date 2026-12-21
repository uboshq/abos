<?php

declare(strict_types=1);

namespace Tests\Feature\Modules\Sales;

use App\Modules\Sales\Models\InvoiceExtra;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * ⭐ খুচরা বনাম পাইকারি ([[SaleKindReports]]; গভীর অডিট, ২১ ডিসেম্বর ২০২৬) — কাউন্টারের "পাইকারি" দাগের বিল আলাদা সারিতে, ফেরত
 *   মূল বিলের ধরনে; দুই সারির যোগ = মোট।
 */
final class RetailAndWholesaleShowTheirOwnProfitTest extends TestCase
{
    use NetSalesReportFixture;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpNetSales();
    }

    public function test_wholesale_bills_and_their_returns_sit_on_their_own_row(): void
    {
        [$wholesale, $return] = $this->billAndPartReturn('Rahim Traders', '10', '2');
        InvoiceExtra::query()->forceCreate(['company_id' => $wholesale->company_id, 'invoice_id' => $wholesale->id, 'source' => 'walkin', 'sale_kind' => InvoiceExtra::WHOLESALE]);
        $this->bill('5', '10000', 'Niloy Store');

        $result = $this->page('sales.report.show', 'by-sale-kind');
        $rows = collect($this->rowsOf($result))->keyBy('sale_kind');

        $this->assertTrue($rows->has(InvoiceExtra::WHOLESALE), '⛔ পাইকারির সারি নেই।');
        $this->assertTrue($rows->has('retail'), '⛔ খুচরার সারি নেই।');
        $this->assertSame('80000.0000', $this->money($rows[InvoiceExtra::WHOLESALE]['net_sales']), '⛔ পাইকারির নিট = বিল − নিজের ফেরত নয়।');
        $this->assertSame('50000.0000', $this->money($rows['retail']['net_sales']), '⛔ খুচরার নিটে পাইকারির কিছু ঢুকেছে।');
        $this->assertTotalRowAddsUp($result, 'net_sales');
        $this->assertSame((int) $wholesale->id, (int) $return->sales_invoice_id, 'প্রস্তুতিটাই ভুল।');
    }
}
