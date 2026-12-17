<?php

declare(strict_types=1);

namespace Tests\Feature\Modules\Commerce;

use App\Core\Services\SettingsService;
use App\Core\Support\CompanyContext;
use App\Models\Branch;
use App\Models\Company;
use App\Modules\Accounts\Models\Account;
use App\Modules\Accounts\Models\Voucher;
use App\Modules\Accounts\Services\StandardChart;
use App\Modules\Commerce\Models\OnlineOrder;
use App\Modules\Commerce\Models\OnlinePayment;
use App\Modules\Commerce\Models\PaymentGateway;
use App\Modules\Commerce\Models\Storefront;
use App\Modules\Commerce\Models\StorefrontProduct;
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
use Tests\TestCase;

/**
 * ⭐ অনলাইনের টাকায় আক্রমণ, বাইরের দিক থেকে (D3-1) — [[AnOnlinePaymentIsTrustedOnlyWhenTheGatewaySaysSoTest]]-এর পাশে, তার কাজ দ্বিগুণ না করে।
 *
 * ⓘ যা ধরে: সই করার পরে অঙ্ক বদলালে হ্যাশ মেলে না; validator বা bKash অন্য মুদ্রা বা অঙ্ক বললে টাকা নয়;
 *   এক চেষ্টার সফল উত্তর অন্য চেষ্টায় (অন্য অর্ডারে) চালালে দ্বিতীয়বার বসে না; একটার ফেরার ঠিকানায় অন্যটার লেনদেন
 *   পাঠালে কোনোটাই "পাওয়া" হয় না; অচেনা বা আকারে-ভুল লেনদেন নম্বরে ৪০৪, কিছু বদলায় না;
 *   গেটওয়ে বন্ধ থাকলে টাকা নেওয়ার শুরু ৪০৪, কোনো চেষ্টা লেখা হয় না; কমার্স বন্ধ থাকলে IPN-ও ৪০৪।
 */
final class AForgedOrReplayedPaymentIsNotMoneyTest extends TestCase
{
    use RefreshDatabase;

    private const STORE_PASS = 'forge-store-pass';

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
        $list = PriceList::query()->create(['code' => 'TWEB7', 'name_en' => 'Web', 'is_active' => true]);
        PriceListItem::query()->create(['price_list_id' => $list->id, 'product_id' => $this->tea->id, 'price' => '170', 'valid_from' => now()->subDay()->toDateString()]);
        $this->shop = Storefront::query()->create(['code' => 'WEBF', 'name_en' => 'Web Forge', 'branch_id' => $branch->id, 'price_list_id' => $list->id,
            'status' => StorefrontStatus::LIVE, 'default_locale' => 'bn', 'currency' => 'BDT']);
        $this->shop->warehouses()->create(['company_id' => $this->company->id, 'warehouse_id' => $warehouse->id]);
        StorefrontProduct::query()->create(['storefront_id' => $this->shop->id, 'product_id' => $this->tea->id, 'published' => true]);

        $bankParent = Account::query()->where('code', StandardChart::BANK)->value('id');
        $bank = Account::query()->where('parent_id', $bankParent)->where('is_group', false)->orderBy('id')->firstOrFail();
        $method = PaymentMethod::query()->create(['code' => 'WEBPF', 'name_en' => 'Web card', 'kind' => 'card', 'account_id' => $bank->id, 'is_active' => true]);

        foreach (['sslcommerz' => ['store_id' => 'teststore', 'store_password' => self::STORE_PASS],
            'bkash' => ['username' => 'u', 'password' => 'p', 'app_key' => 'k', 'app_secret' => 's']] as $gateway => $keys) {
            PaymentGateway::query()->create(['gateway' => $gateway, 'payment_method_id' => $method->id, 'credentials' => $keys, 'sandbox' => true, 'is_active' => true]);
        }
    }

    public function test_an_amount_changed_after_signing_breaks_the_hash(): void
    {
        $this->sslAnswers(fn () => ['amount' => $this->lastAmount(), 'currency_amount' => $this->lastAmount(), 'currency_type' => 'BDT']);
        [$order, $payment] = $this->startSsl();

        $signed = $this->ipn($payment, (string) $payment->amount);
        $signed['amount'] = '1.00';
        $this->post(route('api.commerce.pay.ipn'), $signed)->assertOk();

        $this->assertNotPaid($order, $payment);
    }

    public function test_the_validator_naming_another_currency_is_not_money(): void
    {
        $this->sslAnswers(fn () => ['amount' => $this->lastAmount(), 'currency_amount' => $this->lastAmount(), 'currency_type' => 'USD']);
        [$order, $payment] = $this->startSsl();

        $this->post(route('api.commerce.pay.ipn'), $this->ipn($payment, (string) $payment->amount))->assertOk();

        $this->assertNotPaid($order, $payment);
    }

    /** @return array<string, array{string, string}> bKash-এর execute যা বলে: অঙ্ক (ফাঁকা = ঠিক অঙ্ক), মুদ্রা */
    public static function bkashLies(): array
    {
        return ['another amount' => ['1.00', 'BDT'], 'another currency' => ['', 'USD']];
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('bkashLies')]
    public function test_bkash_naming_another_amount_or_currency_is_not_money(string $amount, string $currency): void
    {
        Http::fake([
            'tokenized.sandbox.bka.sh/*/token/grant' => Http::response(['id_token' => 'T1']),
            'tokenized.sandbox.bka.sh/*/checkout/create' => Http::response(['paymentID' => 'PIDX', 'bkashURL' => 'https://sandbox.payment.bkash.com/?paymentId=PIDX']),
            'tokenized.sandbox.bka.sh/*/checkout/execute' => fn () => Http::response(['paymentID' => 'PIDX', 'transactionStatus' => 'Completed', 'trxID' => 'TRXL',
                'amount' => $amount === '' ? $this->lastAmount() : $amount, 'currency' => $currency, 'merchantInvoiceNumber' => OnlinePayment::query()->latest('id')->value('tran_id')]),
        ]);
        $order = $this->order();
        $this->post(route('commerce.pay.start', [$order->pay_token, 'bkash']))->assertRedirect();
        $payment = OnlinePayment::query()->latest('id')->firstOrFail();

        $this->get(route('api.commerce.pay.return', $payment->tran_id).'?paymentID=PIDX&status=success')->assertRedirect();

        $this->assertNotPaid($order, $payment);
    }

    public function test_one_successful_answer_replayed_for_another_order_lands_only_once(): void
    {
        // ⓘ চোর প্রথম অর্ডারের সফল val_id দ্বিতীয় অর্ডারে চালায়; validator দুবারই VALID বলে (দুই অর্ডারের মোট একই)
        $this->sslAnswers(fn () => ['tran_id' => $this->lastTran(), 'amount' => $this->lastAmount(), 'currency_amount' => $this->lastAmount(), 'currency_type' => 'BDT']);
        [, $firstPay] = $this->startSsl();
        $this->post(route('api.commerce.pay.ipn'), $this->ipn($firstPay, (string) $firstPay->amount))->assertOk();
        $this->assertSame(PaymentStatus::PAID, $firstPay->fresh()?->status, 'দৃশ্যটাই বানানো যায়নি — প্রথম টাকা বসেনি।');

        [$second, $secondPay] = $this->startSsl();
        $this->post(route('api.commerce.pay.ipn'), $this->ipn($secondPay, (string) $secondPay->amount))->assertOk();

        $this->assertNotPaid($second, $secondPay);
        $this->assertSame(1, OnlinePayment::query()->where('status', PaymentStatus::PAID)->count());
    }

    public function test_another_payments_answer_sent_to_this_ones_return_pays_neither(): void
    {
        $this->sslAnswers(fn () => ['tran_id' => $this->lastTran(), 'amount' => $this->lastAmount(), 'currency_amount' => $this->lastAmount(), 'currency_type' => 'BDT']);
        [$first, $firstPay] = $this->startSsl();
        [$second, $secondPay] = $this->startSsl();

        // ⓘ দ্বিতীয়টার সই-করা উত্তর প্রথমটার ফেরার ঠিকানায়
        $this->post(route('api.commerce.pay.return', $firstPay->tran_id), $this->ipn($secondPay, (string) $secondPay->amount))->assertRedirect();

        $this->assertNotPaid($first, $firstPay);
        $this->assertNotSame(PaymentStatus::PAID, $secondPay->fresh()?->status);
    }

    public function test_an_unknown_or_malformed_transaction_number_is_404_and_changes_nothing(): void
    {
        $this->sslAnswers(fn () => ['tran_id' => $this->lastTran(), 'amount' => $this->lastAmount(), 'currency_amount' => $this->lastAmount(), 'currency_type' => 'BDT']);
        [$order, $payment] = $this->startSsl();
        $forged = 'C'.str_repeat('9', 6).str_repeat('Z', 14);
        $this->assertNotSame($forged, $payment->tran_id);

        $this->post(route('api.commerce.pay.ipn'), ['tran_id' => $forged, 'val_id' => 'VAL1', 'status' => 'VALID'])->assertNotFound();
        $this->post(route('api.commerce.pay.ipn'), ['tran_id' => "' OR 1=1 --", 'status' => 'VALID'])->assertNotFound();
        $this->get(route('api.commerce.pay.return', $forged).'?state=success')->assertNotFound();
        $this->post(route('api.commerce.pay.ipn'), [])->assertNotFound();

        $this->assertSame(PaymentStatus::STARTED, $payment->fresh()?->status);
        $this->assertNotSame('paid', $order->fresh()?->payment_state);
    }

    public function test_a_switched_off_gateway_does_not_start_and_a_switched_off_shop_hears_no_ipn(): void
    {
        $this->sslAnswers(fn () => ['tran_id' => $this->lastTran(), 'amount' => $this->lastAmount(), 'currency_amount' => $this->lastAmount(), 'currency_type' => 'BDT']);
        [$order, $payment] = $this->startSsl();

        PaymentGateway::query()->where('gateway', 'sslcommerz')->update(['is_active' => false]);
        $this->post(route('commerce.pay.start', [$order->pay_token, 'sslcommerz']))->assertNotFound();
        $this->assertSame(1, OnlinePayment::query()->count(), '⛔ বন্ধ গেটওয়েতে নতুন চেষ্টা লেখা হলো।');

        app(SettingsService::class)->set('commerce.enabled', false);
        $this->post(route('api.commerce.pay.ipn'), $this->ipn($payment, (string) $payment->amount))->assertNotFound();
        $this->assertNotPaid($order, $payment);
    }

    /** @param  callable(array<string, mixed>): array<string, mixed>  $validator */
    private function sslAnswers(callable $validator): void
    {
        Http::fake([
            'sandbox.sslcommerz.com/gwprocess/*' => Http::response(['status' => 'SUCCESS', 'GatewayPageURL' => 'https://sandbox.sslcommerz.com/EasyCheckOut/f1', 'sessionkey' => 'S1']),
            'sandbox.sslcommerz.com/validator/*' => fn ($request) => Http::response(['status' => 'VALID', 'tran_id' => $this->lastTran(), 'bank_tran_id' => 'BT1',
                ...$validator($request->data())]),
            'tokenized.sandbox.bka.sh/*' => Http::response(['id_token' => 'T1', 'paymentID' => 'PIDO', 'bkashURL' => 'https://sandbox.payment.bkash.com/?paymentId=PIDO']),
        ]);
    }

    /** @return array{OnlineOrder, OnlinePayment} */
    private function startSsl(): array
    {
        $order = $this->order();
        $this->post(route('commerce.pay.start', [$order->pay_token, 'sslcommerz']))->assertRedirect();

        return [$order, OnlinePayment::query()->latest('id')->firstOrFail()];
    }

    private function order(): OnlineOrder
    {
        $this->post(route('commerce.storefront.checkout', $this->shop->public_id), [
            'name' => 'Payer', 'phone' => '01999-444'.random_int(100, 999), 'fulfilment' => 'pickup', 'pay_mode' => 'prepaid', 'qty' => [$this->tea->id => '2'],
        ])->assertSessionHasNoErrors();

        return OnlineOrder::query()->with('salesOrder')->latest('id')->firstOrFail();
    }

    private function lastTran(): string
    {
        return (string) OnlinePayment::query()->latest('id')->value('tran_id');
    }

    private function lastAmount(): string
    {
        return (string) OnlinePayment::query()->latest('id')->value('amount');
    }

    private function assertNotPaid(OnlineOrder $order, OnlinePayment $payment): void
    {
        $this->assertNotSame(PaymentStatus::PAID, $payment->fresh()?->status, '⛔ নকল বা ভুল উত্তরে টাকা "পাওয়া" হলো।');
        $this->assertNull($payment->fresh()?->receipt_voucher_id);
        $this->assertNotSame('paid', $order->fresh()?->payment_state);
        $this->assertSame(0, Voucher::query()->where('against_id', $order->sales_order_id)->where('type', Voucher::RECEIPT)->count());
    }

    /** @return array<string, string> SSLCommerz-এর IPN, তার নিজের হ্যাশের নিয়মে */
    private function ipn(OnlinePayment $payment, string $amount, string $password = self::STORE_PASS): array
    {
        $fields = ['tran_id' => $payment->tran_id, 'val_id' => 'VAL1', 'amount' => $amount, 'status' => 'VALID', 'currency' => 'BDT', 'bank_tran_id' => 'BT1'];
        $parts = $fields + ['store_passwd' => md5($password)];
        ksort($parts);

        return $fields + [
            'verify_key' => implode(',', array_keys($fields)),
            'verify_sign' => md5(implode('&', array_map(fn ($k, $v) => $k.'='.$v, array_keys($parts), $parts))),
        ];
    }
}
