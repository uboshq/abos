<?php

declare(strict_types=1);

namespace Tests\Feature\Modules\Commerce;

use App\Core\Services\SettingsService;
use App\Core\Support\CompanyContext;
use App\Core\Support\DocumentStatus;
use App\Models\Branch;
use App\Models\Company;
use App\Models\User;
use App\Modules\Commerce\Models\OnlineOrder;
use App\Modules\Commerce\Models\OnlinePayment;
use App\Modules\Commerce\Models\OnlineRefund;
use App\Modules\Commerce\Models\OnlineReturn;
use App\Modules\Commerce\Models\PaymentGateway;
use App\Modules\Commerce\Models\Storefront;
use App\Modules\Commerce\Models\StorefrontProduct;
use App\Modules\Commerce\Services\OnlineOrders;
use App\Modules\Commerce\Services\OnlinePayments;
use App\Modules\Commerce\Support\PaymentStatus;
use App\Modules\Commerce\Support\StorefrontStatus;
use App\Modules\Customer\Models\Customer;
use App\Modules\Inventory\Models\Product;
use App\Modules\Inventory\Models\Warehouse;
use App\Modules\MasterData\Models\PaymentMethod;
use App\Modules\MasterData\Models\PriceList;
use App\Modules\MasterData\Models\ReasonCode;
use App\Modules\Sales\Models\DeliveryChallan;
use App\Modules\Sales\Models\PriceListItem;
use App\Modules\Sales\Models\SalesInvoice;
use App\Modules\Sales\Models\SalesReturn;
use App\Modules\Sales\Services\DeliveryChallanService;
use App\Modules\Sales\Services\SalesInvoiceService;
use App\Modules\Sales\Services\SalesReturnService;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Tests\Concerns\HasABankLeaf;
use Tests\TestCase;

/**
 * ⭐ D5ক পুরো পথ (CO, 17 Dec 2026): অনুরোধ → মানা → মাল এল → বিলে বাঁধা বিক্রয় ফেরতের খসড়া (পরিমাণ, বিলের সারি, লট, দাম ঠিক)
 *    → বিক্রয় ফেরত নিশ্চিত না হলে টাকা নয় → টাকা ফেরত একবারই (অঙ্ক = বিক্রয় ফেরতের মোট, গেটওয়েকে একবার)।
 */
final class AReturnedParcelGoesBackThroughTheBillAndPaysBackOnceTest extends TestCase
{
    use HasABankLeaf;
    use RefreshDatabase;

    private Storefront $shop;

    private Product $tea;

    private Warehouse $warehouse;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DemoSeeder::class);
        Queue::fake();

        $company = Company::query()->where('code', 'TDEPOT')->firstOrFail();
        $branch = Branch::query()->where('company_id', $company->id)->where('code', 'MMS')->firstOrFail();
        CompanyContext::set($company->id, $branch->id);
        app(SettingsService::class)->set('commerce.enabled', true);
        Customer::query()->update(['credit_limit' => '1000000000']);

        $this->warehouse = Warehouse::query()->where('code', 'WH-MMS')->firstOrFail();
        $this->tea = Product::query()->where('name_en', 'Premium Tea 250gm')->firstOrFail();
        $list = PriceList::query()->create(['code' => 'TWEBP', 'name_en' => 'Web', 'is_active' => true]);
        PriceListItem::query()->create(['price_list_id' => $list->id, 'product_id' => $this->tea->id, 'price' => '170', 'valid_from' => now()->subDay()->toDateString()]);
        $this->shop = Storefront::query()->create(['code' => 'WEBP', 'name_en' => 'Web Path', 'branch_id' => $branch->id, 'price_list_id' => $list->id,
            'status' => StorefrontStatus::LIVE, 'default_locale' => 'bn', 'currency' => 'BDT']);
        $this->shop->warehouses()->create(['company_id' => $company->id, 'warehouse_id' => $this->warehouse->id]);
        StorefrontProduct::query()->create(['storefront_id' => $this->shop->id, 'product_id' => $this->tea->id, 'published' => true]);

        $bank = $this->aBankLeaf();
        $method = PaymentMethod::query()->create(['code' => 'WEBPB', 'name_en' => 'Web bKash', 'kind' => 'mfs', 'account_id' => $bank->id, 'is_active' => true]);
        PaymentGateway::query()->create(['gateway' => 'bkash', 'payment_method_id' => $method->id, 'sandbox' => true, 'is_active' => true,
            'credentials' => ['username' => 'u', 'password' => 'p', 'app_key' => 'k', 'app_secret' => 's']]);

        $this->actingAs(User::query()->where('email', 'owner@abos.test')->firstOrFail());
    }

    public function test_request_approve_receive_against_the_bill_then_money_back_once(): void
    {
        [$order, $payment] = $this->paidAndHandedOver();
        $bill = $this->billOf($this->challanOf($order));
        $billLine = $bill->lines()->firstOrFail();
        $refundCalls = 0;

        Http::fake([
            'tokenized.sandbox.bka.sh/*/token/grant' => Http::response(['id_token' => 'T1']),
            'tokenized.sandbox.bka.sh/*/payment/refund' => function () use (&$refundCalls) {
                $refundCalls++;

                return Http::response(['transactionStatus' => 'Completed', 'refundTrxID' => 'RMA-RF'.$refundCalls]);
            },
        ]);

        // ১) ক্রেতা চান (৩-এর মধ্যে ১)
        $this->from(route('commerce.pay.show', $order->pay_token))
            ->post(route('commerce.return.request', $order->pay_token), ['qty' => [$this->tea->id => '1'], 'reason' => 'leaking pack'])
            ->assertSessionHasNoErrors();
        $row = OnlineReturn::query()->firstOrFail();

        // ২) মাল না আসা পর্যন্ত টাকা নয়
        $this->post(route('commerce.return.refund', $row))->assertSessionHasErrors('refund');

        // ৩) মানা → মাল এল → বিলে বাঁধা খসড়া
        $this->post(route('commerce.return.decide', $row), ['decision' => 'approve'])->assertSessionHasNoErrors();
        $this->post(route('commerce.return.receive', $row), ['sales_invoice_id' => $bill->id, 'reason_code_id' => $this->reason()->id])->assertSessionHasNoErrors();

        $row->refresh();
        $draft = SalesReturn::query()->with('lines')->findOrFail($row->sales_return_id);
        $line = $draft->lines->firstOrFail();
        $this->assertSame(OnlineReturn::RECEIVED, $row->status);
        $this->assertSame(DocumentStatus::DRAFT, $draft->status);
        $this->assertSame((int) $bill->id, (int) $draft->sales_invoice_id, 'ফেরত বিলে বাঁধা নয়');
        $this->assertSame((int) $order->customer_id, (int) $draft->customer_id);
        $this->assertSame(1, $draft->lines->count());
        $this->assertSame(0, bccomp('1', (string) $line->qty, 4), 'ফেরতের পরিমাণ বদলে গেল');
        $this->assertSame((int) $billLine->id, (int) $line->sales_invoice_line_id, 'ফেরতের সারি বিলের সারিতে বাঁধা নয়');
        $this->assertSame(0, bccomp((string) $billLine->rate, (string) $line->rate, 4), 'ফেরতের দাম বিলের দাম নয়');
        $challanLot = $billLine->challanLine?->batch_id;
        $this->assertSame($challanLot === null ? null : (int) $challanLot, $line->batch_id === null ? null : (int) $line->batch_id, 'ফেরতের লট চালানের লট নয়');

        // ৪) খসড়া অবস্থায় টাকা নয় — বিক্রয় ফেরত নিশ্চিত হলে তবেই
        $this->post(route('commerce.return.refund', $row))->assertSessionHasErrors('refund');
        $this->assertSame(0, $refundCalls);
        $confirmed = app(SalesReturnService::class)->confirm($draft->fresh());

        // ৫) টাকা ফেরত একবারই — অঙ্ক = বিক্রয় ফেরতের মোট
        $this->post(route('commerce.return.refund', $row))->assertSessionHasNoErrors();
        $this->post(route('commerce.return.refund', $row))->assertSessionHasErrors('refund');

        $this->assertSame(1, $refundCalls, 'গেটওয়েকে দুবার ফেরত বলা হলো');
        $this->assertSame(1, OnlineRefund::query()->count());
        $refund = OnlineRefund::query()->firstOrFail();
        $this->get(route('commerce.return.index'))->assertOk()->assertSee(__('commerce::return.money_back_done'));
        $this->assertSame((int) $refund->id, (int) $row->fresh()?->online_refund_id);
        $this->assertSame((int) $payment->id, (int) $refund->online_payment_id);
        $this->assertSame(0, bccomp((string) $confirmed->total, (string) $refund->amount, 2), 'ফেরতের টাকা বিক্রয় ফেরতের মোট নয়');

        // ৬) অনুমোদনে "না" হলে টাকা যায়নি — পাতা "ফেরতের পথে" বলে না, আবার চাওয়া যায়
        $payment->fresh()?->update(['refunded_amount' => '0', 'status' => PaymentStatus::PAID]);
        $refund->update(['status' => OnlineRefund::REJECTED]);
        $this->get(route('commerce.return.index'))->assertOk()->assertSee(route('commerce.return.refund', $row), false);
        $this->post(route('commerce.return.refund', $row))->assertSessionHasNoErrors();
        $this->assertSame(2, $refundCalls);
    }

    /** @return array{0: OnlineOrder, 1: OnlinePayment} */
    private function paidAndHandedOver(): array
    {
        $orders = app(OnlineOrders::class);
        $order = $orders->place($this->shop, [
            'customer_id' => (int) Customer::query()->orderBy('id')->value('id'), 'fulfilment' => 'pickup', 'pay_mode' => 'prepaid',
            'pickup_branch_id' => (int) $this->shop->branch_id,
        ], [['product_id' => $this->tea->id, 'qty' => '3']]);

        $payment = OnlinePayment::query()->create([
            'company_id' => $order->company_id, 'online_order_id' => $order->id, 'gateway' => 'bkash',
            'gateway_id' => PaymentGateway::query()->where('gateway', 'bkash')->value('id'), 'amount' => app(OnlinePayments::class)->due($order),
            'currency' => 'BDT', 'status' => PaymentStatus::PAID, 'tran_id' => 'C'.now()->format('ymd').'RMAPATH0000001',
            'session_ref' => 'S1', 'gateway_ref' => 'G-RMA', 'paid_at' => now(),
        ]);
        $order->update(['payment_state' => 'paid']);
        $this->assertNotNull(app(OnlinePayments::class)->book($payment), 'দৃশ্যটাই ভুল — পাওয়া টাকা খাতায় উঠল না');

        $orders->handOver($orders->markReady($order->fresh()));

        return [$order->fresh(), $payment->fresh()];
    }

    private function challanOf(OnlineOrder $order): DeliveryChallan
    {
        $so = $order->salesOrder()->firstOrFail();
        $line = $so->lines()->firstOrFail();
        $challans = app(DeliveryChallanService::class);

        return $challans->confirm($challans->create([
            'sales_order_id' => $so->id, 'customer_id' => $so->customer_id, 'warehouse_id' => $so->warehouse_id,
            'trx_date' => now()->toDateString(), 'own_transport' => true,
        ], [['product_id' => $line->product_id, 'sales_order_line_id' => $line->id, 'delivered_qty' => '3', 'rate' => '170']])->fresh());
    }

    private function billOf(DeliveryChallan $challan): SalesInvoice
    {
        $line = $challan->lines()->firstOrFail();
        $invoices = app(SalesInvoiceService::class);

        return $invoices->confirm($invoices->create(
            ['delivery_challan_id' => $challan->id, 'customer_id' => $challan->customer_id, 'warehouse_id' => $challan->warehouse_id, 'trx_date' => now()->toDateString()],
            [['product_id' => $line->product_id, 'delivery_challan_line_id' => $line->id, 'qty' => '3', 'rate' => '170', 'discount' => '0']],
        ));
    }

    private function reason(): ReasonCode
    {
        return ReasonCode::query()->inContext(ReasonCode::SALES_RETURN)->active()->first()
            ?? ReasonCode::query()->create(['code' => 'WEB-LEAK', 'name_en' => 'Damaged in transit', 'name_bn' => 'পথে নষ্ট',
                'context' => ReasonCode::SALES_RETURN, 'returns_to_stock' => true, 'is_active' => true]);
    }
}
