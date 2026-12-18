<?php

declare(strict_types=1);

namespace Tests\Feature\Modules\Commerce;

use App\Core\Services\SettingsService;
use App\Core\Support\CompanyContext;
use App\Models\Branch;
use App\Models\Company;
use App\Modules\Commerce\Models\OnlineOrder;
use App\Modules\Commerce\Models\OnlinePayment;
use App\Modules\Commerce\Models\PaymentGateway;
use App\Modules\Commerce\Models\Storefront;
use App\Modules\Commerce\Models\StorefrontProduct;
use App\Modules\Commerce\Services\OnlineOrders;
use App\Modules\Commerce\Support\OnlineOrderStatus;
use App\Modules\Commerce\Support\PaymentStatus;
use App\Modules\Commerce\Support\StorefrontStatus;
use App\Modules\Inventory\Models\Product;
use App\Modules\Inventory\Models\Warehouse;
use App\Modules\MasterData\Models\PaymentMethod;
use App\Modules\MasterData\Models\PriceList;
use App\Modules\Sales\Models\PriceListItem;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\Concerns\HasABankLeaf;
use Tests\TestCase;

/**
 * ⭐ গ্যাপ ৩০-এর রিভিউ (Service Mgt) — বাতিল অর্ডারে দেরিতে আসা টাকা চুপচাপ বসে না: পুরোটা বাড়তি (ফেরতের দাগ),
 *    অর্ডারের টাকার অবস্থা বদলায় না; আর বাতিল অর্ডারে নতুন চেষ্টা শুরুই হয় না (শুরু অর্ডারের তালায়)।
 */
final class MoneyThatComesAfterACancelIsMarkedForRefundTest extends TestCase
{
    use HasABankLeaf;
    use RefreshDatabase;

    private const STORE_PASS = 'late-store-pass';

    private Company $company;

    private Storefront $shop;

    private Product $tea;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DemoSeeder::class);

        $this->company = Company::query()->where('code', 'TDEPOT')->firstOrFail();
        $branch = Branch::query()->where('company_id', $this->company->id)->where('code', 'MMS')->firstOrFail();
        CompanyContext::set($this->company->id, $branch->id);
        app(SettingsService::class)->set('commerce.enabled', true);

        $warehouse = Warehouse::query()->where('code', 'WH-MMS')->firstOrFail();
        $this->tea = Product::query()->where('name_en', 'Premium Tea 250gm')->firstOrFail();
        $list = PriceList::query()->create(['code' => 'TWEBLM', 'name_en' => 'Web', 'is_active' => true]);
        PriceListItem::query()->create(['price_list_id' => $list->id, 'product_id' => $this->tea->id, 'price' => '170', 'valid_from' => now()->subDay()->toDateString()]);
        $this->shop = Storefront::query()->create(['code' => 'WEBLM', 'name_en' => 'Web Late Money', 'branch_id' => $branch->id, 'price_list_id' => $list->id,
            'status' => StorefrontStatus::LIVE, 'default_locale' => 'bn', 'currency' => 'BDT']);
        $this->shop->warehouses()->create(['company_id' => $this->company->id, 'warehouse_id' => $warehouse->id]);
        StorefrontProduct::query()->create(['storefront_id' => $this->shop->id, 'product_id' => $this->tea->id, 'published' => true]);

        $bank = $this->aBankLeaf();
        $method = PaymentMethod::query()->create(['code' => 'WEBPLM', 'name_en' => 'Web card', 'kind' => 'card', 'account_id' => $bank->id, 'is_active' => true]);

        foreach (['sslcommerz' => ['store_id' => 'teststore', 'store_password' => self::STORE_PASS],
            'bkash' => ['username' => 'u', 'password' => 'p', 'app_key' => 'k', 'app_secret' => 's']] as $gateway => $keys) {
            PaymentGateway::query()->create(['gateway' => $gateway, 'payment_method_id' => $method->id, 'credentials' => $keys, 'sandbox' => true, 'is_active' => true]);
        }
    }

    public function test_late_money_on_a_cancelled_order_is_all_overpaid_and_a_new_attempt_does_not_start(): void
    {
        Http::fake([
            'tokenized.sandbox.bka.sh/*/token/grant' => Http::response(['id_token' => 'T1']),
            'tokenized.sandbox.bka.sh/*/checkout/create' => Http::response(['paymentID' => 'PIDL', 'bkashURL' => 'https://sandbox.payment.bkash.com/?paymentId=PIDL']),
            'tokenized.sandbox.bka.sh/*/checkout/execute' => fn () => Http::response(['paymentID' => 'PIDL', 'transactionStatus' => 'Completed', 'trxID' => 'TRXLATE',
                'amount' => (string) OnlinePayment::query()->latest('id')->value('amount'), 'currency' => 'BDT',
                'merchantInvoiceNumber' => OnlinePayment::query()->latest('id')->value('tran_id')]),
        ]);

        $this->post(route('commerce.storefront.checkout', $this->shop->public_id), [
            'name' => 'Late Payer', 'phone' => '01999-444321', 'fulfilment' => 'pickup', 'pay_mode' => 'prepaid', 'qty' => [$this->tea->id => '2'],
        ])->assertSessionHasNoErrors();
        $order = OnlineOrder::query()->latest('id')->firstOrFail();

        $this->post(route('commerce.pay.start', [$order->pay_token, 'bkash']))->assertRedirect();
        $payment = OnlinePayment::query()->latest('id')->firstOrFail();

        // ⓘ টাকা আসার আগেই অর্ডার বাতিল (নিজে-বাতিল বা কর্মী)
        app(OnlineOrders::class)->cancel($order, 'No payment in time');

        // ⛔ বাতিল অর্ডারে নতুন চেষ্টা নয়
        $attempts = OnlinePayment::query()->count();
        $this->post(route('commerce.pay.start', [$order->pay_token, 'bkash']));
        $this->assertSame($attempts, OnlinePayment::query()->count());

        // ⓘ তারপর ক্রেতার টাকা সত্যি এল — বসে, কিন্তু পুরোটা ফেরতের দাগে
        $this->get(route('api.commerce.pay.return', $payment->tran_id).'?paymentID=PIDL&status=success')->assertRedirect();

        $payment->refresh();
        $this->assertSame(PaymentStatus::PAID, $payment->status);
        $this->assertSame(0, bccomp((string) $payment->overpaid, (string) $payment->amount, 4), 'পুরো টাকাটাই ফেরতযোগ্য');
        $this->assertSame(OnlineOrderStatus::CANCELLED, $order->fresh()->status);
        $this->assertSame('unpaid', $order->fresh()->payment_state);
    }
}
