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
use App\Modules\MasterData\Models\Unit;
use App\Modules\Sales\Models\SalesInvoice;
use App\Modules\Sales\Models\SalesInvoiceLine;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * ⭐ ABC বিশ্লেষণ — বাকি রিপোর্টের তালিকা (মালিক, ২ ডিসেম্বর ২০২৬; [[\App\Modules\Sales\Reports\SalesReports::abc()]])।
 *
 * হাতে মেলানো উদাহরণ (জানুয়ারি ২০২০ — ডেমোর কোনো বিক্রি নেই, তাই মোট কেবল এগুলো):
 *   পণ্য   নিট    অংশ   চলতি যোগ   আগের যোগ   ভাগ
 *   P1     700    70%    70%        0%        A
 *   P2     150    15%    85%       70%        A   (৮০% পার করায় — সেও A)
 *   P3     100    10%    95%       85%        B
 *   P4      50     5%   100%       95%        C
 * ⭐ নিট বিক্রি = পণ্যভিত্তিক বিক্রয়ের নিট, পণ্য ধরে।
 */
final class TheAbcSplitFollowsTheShareOfSalesTest extends TestCase
{
    use RefreshDatabase;

    private const FILTERS = ['from' => '2020-01-01', 'to' => '2020-01-31'];

    public function test_products_are_split_eighty_fifteen_five_by_their_running_share(): void
    {
        $this->seed(DemoSeeder::class);
        $company = Company::query()->where('code', 'TDEPOT')->firstOrFail();
        CompanyContext::set($company->id, $company->defaultBranch()?->id);
        $this->actingAs(User::query()->where('email', 'owner@abos.test')->firstOrFail());

        $customer = Customer::query()->create(['code' => 'ABC-CU', 'name_en' => 'ABC probe', 'is_active' => true]);
        $amounts = ['P1' => '700', 'P2' => '150', 'P3' => '100', 'P4' => '50'];
        $products = [];

        foreach ($amounts as $code => $amount) {
            $products[$code] = $this->product('ABC-'.$code);
        }

        $invoice = SalesInvoice::query()->create(['document_no' => 'ABC-1', 'customer_id' => $customer->id,
            'branch_id' => CompanyContext::branchId(), 'trx_date' => '2020-01-15', 'due_on' => '2020-01-15',
            'subtotal' => '1000', 'discount' => '0', 'tax' => '0', 'total' => '1000', 'status' => DocumentStatus::CONFIRMED]);

        $n = 0;
        foreach ($amounts as $code => $amount) {
            SalesInvoiceLine::query()->create(['sales_invoice_id' => $invoice->id, 'product_id' => $products[$code]->id,
                'line_no' => ++$n, 'qty' => '1', 'rate' => $amount, 'discount' => '0', 'tax' => '0', 'amount' => $amount, 'unit_cost' => '0']);
        }

        $rows = $this->rows([]);
        $byCode = [];

        foreach ($rows as $r) {
            $byCode[(string) Product::query()->whereKey($r['product_id'])->value('code')] = $r;
        }

        $this->assertSame(['ABC-P1', 'ABC-P2', 'ABC-P3', 'ABC-P4'], array_keys($byCode), '⛔ পণ্যগুলো বড় থেকে ছোট নয়, বা বাড়তি পণ্য এসেছে।');
        $this->assertSame(['A', 'A', 'B', 'C'], array_column($rows, 'abc_class'), '⛔ ভাগ 80/15/5 নিয়মে নয়।');
        $this->assertSame(['70', '15', '10', '5'], array_map(fn ($r) => $this->plain($r['share_percent']), $rows), '⛔ বিক্রির অংশ ভুল।');
        $this->assertSame(['70', '85', '95', '100'], array_map(fn ($r) => $this->plain($r['cumulative_percent']), $rows), '⛔ চলতি যোগ ভুল।');

        // ⭐ পণ্যভিত্তিক বিক্রয়ের একই নিট
        $byProduct = collect(app(ReportEngine::class)->run('sales.by_product', self::FILTERS, perPage: 5000)->rows)
            ->mapWithKeys(fn ($r) => [(int) ((array) $r)['product_id'] => (string) ((array) $r)['revenue']]);

        foreach ($rows as $r) {
            $this->assertSame(0, bccomp((string) $r['net_sales'], (string) $byProduct[(int) $r['product_id']], 4), '⛔ ABC-র নিট পণ্যভিত্তিক বিক্রয়ের নিট নয়।');
        }

        // ⓘ এক ভাগ বাছলে কেবল সেই ভাগ, আর হিসাব পুরো তালিকার উপরেই
        $this->assertSame(['B'], array_column($this->rows(['status' => 'B']), 'abc_class'), '⛔ "B" বাছলে কেবল B নয়।');
        $onlyC = $this->rows(['status' => 'C']);
        $this->assertCount(1, $onlyC, '⛔ "C" বাছলে কেবল C নয়।');
        $this->assertSame('100', $this->plain($onlyC[0]['cumulative_percent']), '⛔ এক ভাগ বাছলে চলতি যোগ নতুন করে গোনা হয়েছে।');

        $html = (string) $this->get(route('sales.report.show', ['slug' => 'abc'] + self::FILTERS))->assertOk()->getContent();
        $this->assertStringContainsString(__('sales::menu.abc'), $html, '⛔ পর্দায় রিপোর্টের নাম নেই।');
    }

    /** @return list<array<string, mixed>> */
    private function rows(array $extra): array
    {
        return array_map(fn ($r) => (array) $r, app(ReportEngine::class)->run('sales.abc', self::FILTERS + $extra, perPage: 5000)->rows);
    }

    private function plain(mixed $v): string
    {
        return rtrim(rtrim(bcadd((string) $v, '0', 4), '0'), '.');
    }

    private function product(string $code): Product
    {
        return Product::query()->create([
            'code' => $code, 'name_en' => 'ABC '.$code, 'name_bn' => 'এবিসি '.$code,
            'unit_id' => Unit::query()->orderBy('id')->firstOrFail()->id, 'is_active' => true, 'track_batch' => false,
        ]);
    }
}
