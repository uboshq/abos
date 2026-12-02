<?php

declare(strict_types=1);

namespace Tests\Feature\Modules\Sales;

use App\Core\Support\CompanyContext;
use App\Core\Support\DocumentStatus;
use App\Models\Company;
use App\Models\User;
use App\Modules\Customer\Models\Customer;
use App\Modules\Inventory\Models\Product;
use App\Modules\Inventory\Models\Warehouse;
use App\Modules\Inventory\Services\StockService;
use App\Modules\Sales\Models\DeliveryChallan;
use App\Modules\Sales\Models\SalesInvoice;
use App\Modules\Sales\Services\DeliveryChallanService;
use App\Modules\Sales\Services\SalesInvoiceService;
use Database\Seeders\DemoSeeder;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

/**
 * বিলের যাচাই আর তালার মাঝে কাগজ বদলালে কিছুই খাতায় নয় (১৮ অক্টোবরের নিরীক্ষা ⚠️ বিক্রি; বাগ-সারাংশ, ২ ডিসেম্বর ২০২৬;
 * [[SalesInvoiceService::confirm()]])।
 *
 * ⛔ আগে সীমা, ছাড়ের সই আর মার্জিন তালার আগে দেখা হত, তালার ভিতরে কেবল "খসড়া কি না"। মাঝে অন্য ট্যাবে দর বদলালে যাচাই-না-হওয়া
 * বিলটাই খাতায় বসত। ⓘ পরীক্ষায় "মাঝখান"টা বানানো হয় গ্রাহকের সারির তালার ঠিক পরে — বিলের তালার আগে, লেনদেনের ভিতরে।
 */
final class AnInvoiceChangedBetweenItsChecksAndItsLockTest extends TestCase
{
    use RefreshDatabase;

    private Customer $customer;

    private Warehouse $warehouse;

    private Product $product;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DemoSeeder::class);
        $company = Company::query()->where('code', 'TDEPOT')->firstOrFail();
        CompanyContext::set($company->id, $company->defaultBranch()?->id);
        $this->actingAs(User::query()->where('email', 'owner@abos.test')->firstOrFail());

        $this->customer = Customer::query()->where('name_en', 'Rahim Traders')->firstOrFail();
        $this->customer->forceFill(['credit_limit' => '100000000'])->save();
        $this->warehouse = Warehouse::query()->where('is_default', true)->firstOrFail();
        $this->product = Product::query()->where('track_batch', false)->where('is_active', true)->where('sale_price', '>', 0)->orderBy('id')->firstOrFail();
        app(StockService::class)->move(product: $this->product, warehouse: $this->warehouse, sourceType: StockService::ADJUSTMENT, sourceId: $this->product->id, floor: '100');
    }

    public function test_a_rate_changed_after_the_checks_stops_the_posting(): void
    {
        $bill = $this->bill($this->confirmedChallan('10'), '10');

        $changed = false;
        DB::listen(function (QueryExecuted $q) use (&$changed, $bill): void {
            if ($changed || ! str_contains(strtolower($q->sql), 'for update') || ! str_contains($q->sql, 'customers')) {
                return;
            }
            $changed = true;
            // ⓘ "অন্য ট্যাব" — দর ১০০ থেকে ১০
            DB::table('sal_invoice_lines')->where('sales_invoice_id', $bill->id)->update(['rate' => '10']);
        });

        try {
            app(SalesInvoiceService::class)->confirm($bill->fresh(['lines']));
            $this->fail('⛔ যাচাইয়ের পরে দর বদলাল, তবু বিল খাতায় বসল।');
        } catch (ValidationException $e) {
            $this->assertTrue($changed, 'প্রস্তুতিটাই ভুল — মাঝের বদলটা ঘটেনি (গ্রাহকের তালা পড়েনি)।');
            $this->assertSame(__('core.approval.changed_while_posting'), $e->errors()['status'][0] ?? null, 'অন্য কারণে থামল।');
        }

        $this->assertSame(DocumentStatus::DRAFT, $bill->fresh()->status, '⛔ বিলটা পাকা হয়ে গেছে।');
    }

    public function test_an_unchanged_bill_still_posts(): void
    {
        $bill = $this->bill($this->confirmedChallan('10'), '10');

        app(SalesInvoiceService::class)->confirm($bill->fresh(['lines']));

        $this->assertSame(DocumentStatus::CONFIRMED, $bill->fresh()->status);
    }

    private function confirmedChallan(string $qty): DeliveryChallan
    {
        $challans = app(DeliveryChallanService::class);

        return $challans->confirm($challans->create(['customer_id' => $this->customer->id, 'warehouse_id' => $this->warehouse->id,
            'trx_date' => now()->toDateString(), 'own_transport' => true],
            [['product_id' => $this->product->id, 'delivered_qty' => $qty, 'rate' => '100']])->fresh(['lines']))->fresh(['lines']);
    }

    private function bill(DeliveryChallan $challan, string $qty): SalesInvoice
    {
        return app(SalesInvoiceService::class)->create(['customer_id' => $this->customer->id, 'warehouse_id' => $this->warehouse->id, 'trx_date' => now()->toDateString()],
            [['product_id' => $this->product->id, 'qty' => $qty, 'rate' => '100', 'delivery_challan_line_id' => $challan->lines->first()->id]]);
    }
}
