<?php

declare(strict_types=1);

namespace Tests\Feature\Modules\Purchase\Direct;

use App\Core\Support\CompanyContext;
use App\Models\Company;
use App\Models\User;
use App\Modules\Accounts\Models\Account;
use App\Modules\Accounts\Services\CashTillService;
use App\Modules\Accounts\Services\StandardChart;
use App\Modules\Inventory\Models\Product;
use App\Modules\Inventory\Models\Warehouse;
use App\Modules\MasterData\Models\PaymentMethod;
use App\Modules\Purchase\Models\PurchaseBill;
use App\Modules\Purchase\Services\DirectPurchaseService;
use App\Modules\Supplier\Models\Supplier;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Tests\Concerns\PutsMoneyInTheTill;
use Tests\TestCase;

/**
 * সরাসরি ক্রয়ে এখনই দেওয়া টাকা বিলের বেশি নয় (১৮ অক্টোবরের নিরীক্ষা ⚠️ ক্রয়; বাগ-সারাংশ, ২ ডিসেম্বর ২০২৬;
 * [[DirectPurchaseService::complete()]])।
 *
 * হাতে গোনা: ১০ × ১০০ = ১,০০০ টাকার বিল। ⛔ আগে ১০,০০০ লিখলে (একটা শূন্য বেশি) পুরোটা সরবরাহকারীর কাছে যেত।
 */
final class ADirectPurchasePaysNoMoreThanItsBillTest extends TestCase
{
    use PutsMoneyInTheTill;
    use RefreshDatabase;

    private Supplier $supplier;

    private Warehouse $warehouse;

    private Product $product;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DemoSeeder::class);

        $company = Company::query()->where('code', 'TDEPOT')->firstOrFail();
        CompanyContext::set($company->id, $company->defaultBranch()?->id);
        $this->actingAs(User::query()->where('email', 'owner@abos.test')->firstOrFail());

        app(StandardChart::class)->install();
        app(CashTillService::class)->ensurePrimaryTill();

        $this->supplier = Supplier::query()->orderBy('id')->firstOrFail();
        $this->warehouse = Warehouse::query()->where('is_default', true)->firstOrFail();
        $this->product = Product::query()->where('track_batch', false)->where('track_serial', false)->orderBy('id')->firstOrFail();
    }

    public function test_paying_more_than_the_bill_is_refused_and_nothing_lands(): void
    {
        $till = (int) app(CashTillService::class)->ensurePrimaryTill()->account_id;
        $this->putMoneyIn(Account::query()->findOrFail($till), '20000');
        $bills = PurchaseBill::query()->count();

        try {
            $this->buy('10000', $till);
            $this->fail('⛔ ১,০০০ টাকার বিলে ১০,০০০ দেওয়া গেল।');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('paid_now', $e->errors(), 'অন্য কারণে থামল: '.json_encode($e->errors(), JSON_UNESCAPED_UNICODE));
        }

        $this->assertSame($bills, PurchaseBill::query()->count(), '⛔ থামার পরেও বিল বসে গেছে — পুরো লেনদেন ফেরেনি।');
    }

    public function test_paying_exactly_the_bill_or_less_still_works(): void
    {
        $till = (int) app(CashTillService::class)->ensurePrimaryTill()->account_id;
        $this->putMoneyIn(Account::query()->findOrFail($till), '5000');

        $full = $this->buy('1000', $till);
        $this->assertSame(0, bccomp((string) $full['bill']->total, '1000', 4), 'প্রস্তুতিটাই ভুল — বিল ১,০০০ নয়।');
        $this->assertCount(1, $full['payments']);

        $part = $this->buy('400', $till);
        $this->assertCount(1, $part['payments'], 'আংশিক দেওয়া চলার কথা।');
    }

    /** @return array{bill: PurchaseBill, payments: list<mixed>} */
    private function buy(string $paying, int $till): array
    {
        return app(DirectPurchaseService::class)->complete([
            'supplier_id' => $this->supplier->id,
            'warehouse_id' => $this->warehouse->id,
            'trx_date' => now()->toDateString(),
            'supplier_bill_no' => 'MILL-'.fake()->unique()->numberBetween(10000, 99999),
            'deposits' => [[
                'payment_method_id' => (int) PaymentMethod::query()->where('code', 'CASH')->value('id'),
                'account_id' => $till,
                'amount' => $paying,
                'reference' => null,
                'ref_date' => now()->toDateString(),
            ]],
        ], [['product_id' => $this->product->id, 'qty' => '10', 'rate' => '100', 'sales_price' => '100', 'tax' => '0']]);
    }
}
