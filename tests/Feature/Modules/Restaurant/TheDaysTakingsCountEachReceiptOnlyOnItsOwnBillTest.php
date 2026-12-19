<?php

declare(strict_types=1);

namespace Tests\Feature\Modules\Restaurant;

use App\Core\Services\SettingsService;
use App\Core\Support\CompanyContext;
use App\Models\Company;
use App\Models\User;
use App\Modules\Accounts\Models\Account;
use App\Modules\Accounts\Models\Voucher;
use App\Modules\Accounts\Services\StandardChart;
use App\Modules\Customer\Models\Customer;
use App\Modules\Customer\Services\CustomerService;
use App\Modules\Inventory\Models\Product;
use App\Modules\Inventory\Models\Warehouse;
use App\Modules\Restaurant\Models\RestOrder;
use App\Modules\Restaurant\Services\RestaurantOrders;
use App\Modules\Restaurant\Services\RestaurantTakings;
use App\Modules\Sales\Models\SalesInvoice;
use App\Modules\Sales\Services\SalesInvoiceService;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\ReadsTheRefusal;
use Tests\TestCase;

/**
 * Restaurant > Payments, CO 19 Dec 2026 ([[RestaurantTakings]]): the page added up each receipt's WHOLE amount, so one receipt
 * that paid two bills was counted on both, and a receipt bigger than the bill pushed "paid" past "billed". Now each receipt
 * counts only its share on the bill, "by way" adds up to "paid", and paid never passes the bill.
 */
final class TheDaysTakingsCountEachReceiptOnlyOnItsOwnBillTest extends TestCase
{
    use ReadsTheRefusal;
    use RefreshDatabase;

    private Customer $customer;

    private User $owner;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DemoSeeder::class);
        $company = Company::query()->where('code', 'TDEPOT')->firstOrFail();
        CompanyContext::set($company->id, $company->defaultBranch()?->id);
        $this->owner = User::query()->where('email', 'owner@abos.test')->firstOrFail();
        $this->actingAs($this->owner);
        app(SettingsService::class)->set('restaurant.enabled', true);
        app(StandardChart::class)->install();

        $this->customer = app(CustomerService::class)->create(['name_en' => 'Table Guest', 'credit_limit' => 0, 'credit_days' => 0]);
        $this->customer->forceFill(['credit_limit' => '1000000000'])->save();
    }

    public function test_one_receipt_for_two_bills_and_a_receipt_bigger_than_its_bill_count_only_their_share(): void
    {
        $first = $this->paidOrder('300');
        $second = $this->paidOrder('200');
        $third = $this->paidOrder('100');

        // one receipt pays two bills: 300 on the first, 150 on the second
        $this->receive('450', [[$first->invoice, '300'], [$second->invoice, '150']], 'cash');
        // a receipt of 250 for a bill of 100 - the other 150 is the guest's advance
        $this->receive('250', [[$third->invoice, '100']], 'cash');

        $orders = RestOrder::query()->with(['invoice', 'waiter'])->whereKey([$first->id, $second->id, $third->id])->orderBy('id')->get();
        ['rows' => $rows, 'sum' => $sum] = app(RestaurantTakings::class)->of($orders);

        $paid = array_map(fn (array $r) => bcadd($r['paid'], '0', 2), $rows);
        $this->assertSame(['300.00', '150.00', '100.00'], $paid, 'each bill carries only its own share of the receipts');
        $billed = bcadd(bcadd((string) $first->invoice->total, (string) $second->invoice->total, 4), (string) $third->invoice->total, 4);
        $this->assertSame(0, bccomp($sum['billed'], $billed, 4), 'billed: '.$sum['billed']);
        $this->assertSame(0, bccomp($sum['paid'], '550', 4), 'paid counts the two-bill receipt once and the big receipt only up to its bill: '.$sum['paid']);
        $this->assertSame(0, bccomp($rows[1]['due'], bcsub((string) $second->invoice->total, '150', 4), 4), 'the second bill still owes the rest');

        $byWay = '0';
        foreach ($sum['by_way'] as $amount) {
            $byWay = bcadd($byWay, $amount, 4);
        }
        $this->assertSame(0, bccomp($byWay, $sum['paid'], 4), '"by way" must add up to "paid": '.json_encode($sum['by_way']));
        $this->assertSame(0, bccomp($sum['by_way']['cash'] ?? '0', '550', 4), 'cash = 450 once + 100 of the 250 (the rest is an advance): '.json_encode($sum['by_way']));

        $shown = $rows[0]['receipts']->first();
        $this->assertSame(0, bccomp((string) $shown->amount, '300', 4), 'the receipt line on the page shows the share on this bill');
        $this->assertSame(0, bccomp((string) Voucher::query()->findOrFail($shown->id)->amount, '450', 4), 'the share is a copy - the receipt itself is untouched');

        $this->get(route('restaurant.payment.index'))->assertOk();
    }

    private function paidOrder(string $rate): RestOrder
    {
        $order = app(RestaurantOrders::class)->open(['kind' => RestOrder::TAKEAWAY, 'customer_id' => $this->customer->id], $this->owner);
        $invoice = app(SalesInvoiceService::class)->confirm(app(SalesInvoiceService::class)->create(
            ['customer_id' => $this->customer->id, 'warehouse_id' => Warehouse::query()->where('is_default', true)->firstOrFail()->id, 'trx_date' => now()->toDateString()],
            [['product_id' => Product::query()->firstOrFail()->id, 'qty' => '1', 'rate' => $rate]],
        ));
        $order->forceFill(['status' => RestOrder::PAID, 'sales_invoice_id' => $invoice->id, 'billed_at' => now(), 'paid_at' => now()])->save();

        return $order->fresh(['invoice']);
    }

    /** @param  list<array{0: SalesInvoice, 1: string}>  $rows */
    private function receive(string $amount, array $rows, string $instrument): void
    {
        $this->from(route('accounts.voucher.create', ['type' => Voucher::RECEIPT]))
            ->post(route('accounts.voucher.store', ['type' => Voucher::RECEIPT]), [
                'type' => Voucher::RECEIPT,
                'trx_date' => now()->toDateString(),
                'narration' => 'restaurant takings',
                'amount' => $amount,
                'party_type' => 'customer',
                'party_id' => $this->customer->id,
                'to_account_id' => Account::query()->where('money_kind', Account::CASH)->where('is_group', false)->orderBy('code')->firstOrFail()->id,
                'instrument' => $instrument,
                'bills' => array_map(fn (array $r) => ['id' => (string) $r[0]->public_id, 'amount' => $r[1]], $rows),
            ]);
        $this->assertSame([], $this->refusalMessages(), 'the receipt was refused');
        $this->assertSame(\App\Core\Support\DocumentStatus::CONFIRMED, Voucher::query()->where('type', Voucher::RECEIPT)->latest('id')->firstOrFail()->status);
    }
}
