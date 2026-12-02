<?php

declare(strict_types=1);

namespace Tests\Feature\Modules\Sales;

use App\Core\Engines\Report\ReportEngine;
use App\Core\Support\CompanyContext;
use App\Core\Support\DocumentStatus;
use App\Models\Company;
use App\Models\User;
use App\Modules\Customer\Models\Customer;
use App\Modules\Inventory\Models\Product;
use App\Modules\Inventory\Models\Warehouse;
use App\Modules\MasterData\Models\Unit;
use App\Modules\Sales\Models\SalesInvoice;
use App\Modules\Sales\Models\SalesInvoiceLine;
use App\Modules\Sales\Models\SalesReturn;
use App\Modules\Sales\Models\SalesReturnLine;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * ⭐ ফেরতের হার — বাকি রিপোর্টের তালিকা (মালিক, ২ ডিসেম্বর ২০২৬; [[\App\Modules\Sales\Reports\SalesReports::returnRate()]])।
 *
 * হাতে মেলানো উদাহরণ (ফেব্রুয়ারি ২০২০ — ডেমোর কোনো বিক্রি নেই):
 *   গ্রাহক ক কেনেন P1 1000 আর P2 500; ফেরত দেন P1 100
 *   গ্রাহক খ এই মাসে কেনেননি; আগের মাসের P2 থেকে ফেরত দেন 50
 *   পণ্য ধরে    P1 1000 / 100 = 10%      P2 500 / 50 = 10%   (সমান হার → বেশি ফেরত আগে)
 *   গ্রাহক ধরে  খ 0 / 50 = হার নেই (আগে)  ক 1500 / 100 = 6.67%
 */
final class TheReturnRateIsReturnsOverSalesTest extends TestCase
{
    use RefreshDatabase;

    private const FILTERS = ['from' => '2020-02-01', 'to' => '2020-02-29'];

    public function test_returns_over_sales_by_product_and_by_customer(): void
    {
        $this->seed(DemoSeeder::class);
        $company = Company::query()->where('code', 'TDEPOT')->firstOrFail();
        CompanyContext::set($company->id, $company->defaultBranch()?->id);
        $this->actingAs(User::query()->where('email', 'owner@abos.test')->firstOrFail());

        $ka = Customer::query()->create(['code' => 'RR-KA', 'name_en' => 'Return probe KA', 'is_active' => true]);
        $kha = Customer::query()->create(['code' => 'RR-KHA', 'name_en' => 'Return probe KHA', 'is_active' => true]);
        $p1 = $this->product('RR-P1');
        $p2 = $this->product('RR-P2');

        $bill = SalesInvoice::query()->create(['document_no' => 'RR-B1', 'customer_id' => $ka->id,
            'branch_id' => CompanyContext::branchId(), 'trx_date' => '2020-02-10', 'due_on' => '2020-02-10',
            'subtotal' => '1500', 'discount' => '0', 'tax' => '0', 'total' => '1500', 'status' => DocumentStatus::CONFIRMED]);
        $this->line($bill, $p1, 1, '1000');
        $this->line($bill, $p2, 2, '500');

        $this->giveBack($ka, 'RR-R1', $p1, '100');
        $this->giveBack($kha, 'RR-R2', $p2, '50');

        $byProduct = $this->rows([]);
        $this->assertSame(['RR-P1', 'RR-P2'], array_map(fn ($r) => explode(' - ', (string) $r['subject_name'])[0], $byProduct),
            '⛔ পণ্য ধরে: ভুল পণ্য বা ভুল ক্রম (সমান হারে বেশি ফেরত আগে)।');
        $this->assertSame([['1000', '100', '10'], ['500', '50', '10']], array_map(fn ($r) => $this->trio($r), $byProduct), '⛔ পণ্য ধরে অঙ্ক ভুল।');

        $byCustomer = $this->rows(['group_by' => 'customer']);
        $this->assertSame([(int) $kha->id, (int) $ka->id], array_map(fn ($r) => (int) $r['subject_id'], $byCustomer),
            '⛔ গ্রাহক ধরে: বিক্রি ছাড়া ফেরত সবার আগে নয়।');
        $this->assertNull($byCustomer[0]['return_percent'], '⛔ বিক্রি শূন্য, অথচ হার আছে।');
        $this->assertSame(['1500', '100', '6.67'], $this->trio($byCustomer[1]), '⛔ গ্রাহক ধরে অঙ্ক ভুল।');

        $html = (string) $this->get(route('sales.report.show', ['slug' => 'return-rate'] + self::FILTERS))->assertOk()->getContent();
        $this->assertStringContainsString(__('sales::menu.return_rate'), $html, '⛔ পর্দায় রিপোর্টের নাম নেই।');
    }

    /** @return list<array<string, mixed>> */
    private function rows(array $extra): array
    {
        return array_map(fn ($r) => (array) $r, app(ReportEngine::class)->run('sales.return_rate', self::FILTERS + $extra, perPage: 5000)->rows);
    }

    /** @return list<string> বিক্রি, ফেরত, হার — শেষের শূন্য ছাড়া */
    private function trio(array $r): array
    {
        return array_map(fn ($k) => rtrim(rtrim(bcadd((string) $r[$k], '0', 4), '0'), '.'), ['sold', 'returned', 'return_percent']);
    }

    private function product(string $code): Product
    {
        return Product::query()->create([
            'code' => $code, 'name_en' => 'Return '.$code, 'name_bn' => 'ফেরত '.$code,
            'unit_id' => Unit::query()->orderBy('id')->firstOrFail()->id, 'is_active' => true, 'track_batch' => false,
        ]);
    }

    private function line(SalesInvoice $bill, Product $product, int $no, string $amount): void
    {
        SalesInvoiceLine::query()->create(['sales_invoice_id' => $bill->id, 'product_id' => $product->id, 'line_no' => $no,
            'qty' => '1', 'rate' => $amount, 'discount' => '0', 'tax' => '0', 'amount' => $amount, 'unit_cost' => '0']);
    }

    private function giveBack(Customer $customer, string $no, Product $product, string $amount): void
    {
        $return = SalesReturn::query()->create(['document_no' => $no, 'customer_id' => $customer->id,
            'branch_id' => CompanyContext::branchId(), 'warehouse_id' => Warehouse::query()->where('is_default', true)->value('id'),
            'trx_date' => '2020-02-20', 'subtotal' => $amount, 'tax' => '0', 'total' => $amount, 'cost_of_goods' => '0',
            'status' => DocumentStatus::CONFIRMED]);
        SalesReturnLine::query()->create(['sales_return_id' => $return->id, 'product_id' => $product->id, 'line_no' => 1,
            'qty' => '1', 'rate' => $amount, 'tax' => '0', 'amount' => $amount]);
    }
}
