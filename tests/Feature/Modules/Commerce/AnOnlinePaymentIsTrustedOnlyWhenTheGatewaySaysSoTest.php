<?php

declare(strict_types=1);

namespace Tests\Feature\Modules\Commerce;

use App\Core\Platform\Models\CompanyWebhook;
use App\Core\Services\SettingsService;
use App\Core\Support\CompanyContext;
use App\Jobs\SendCompanyWebhook;
use App\Models\Branch;
use App\Models\Company;
use App\Models\User;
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
use App\Modules\Sales\Models\CardSettlement;
use App\Modules\Sales\Models\PriceListItem;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Tests\Concerns\HasABankLeaf;
use Tests\TestCase;

/**
 * ⭐ ডিজিটাল কমার্স D3 (19 Dec 2026): অনলাইনের টাকা কেবল তখনই বসে যখন গেটওয়ের সার্ভার বলে — আর একবারই।
 *
 * ⛔ SSLCommerz: verify_sign হ্যাশ না মিললে বা validator অঙ্ক অন্য বললে কিছুই নয়; IPN দুবার এলেও একটা রসিদ।
 * ⛔ bKash: ব্রাউজারের status=success নয়, আমাদের চাবিতে execute-এর Completed।
 * ⛔ এক ইঞ্জিন: রসিদ ভাউচার, ডেবিট পদ্ধতির clearing খাত (1106-<id>) — কাউন্টারের কার্ডের পথ; হিসাব বন্ধে কেবল কমার্সের খাতা।
 * ⛔ চাবি কখনো পাতায় ফেরে না।
 */
final class AnOnlinePaymentIsTrustedOnlyWhenTheGatewaySaysSoTest extends TestCase
{
    use HasABankLeaf;
    use RefreshDatabase;

    private const STORE_PASS = 'test-store-pass';

    private Company $company;

    private Storefront $shop;

    private Product $tea;

    private PaymentMethod $method;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DemoSeeder::class);

        $this->company = Company::query()->where('code', 'TDEPOT')->firstOrFail();
        $branch = Branch::query()->where('company_id', $this->company->id)->where('code', 'MMS')->firstOrFail();
        CompanyContext::set($this->company->id, $branch->id);
        app(SettingsService::class)->set('commerce.enabled', true);
        // ⓘ নতুন অনলাইন ক্রেতার শুরুর বাকি-সীমা (CO, 20 Dec 2026) — নিয়ম ক-তে ক্যাশ অন ডেলিভারি সীমায় মাপা হয়, আর নতুন ক্রেতা সীমা ০ নিয়ে
        //   জন্মান; এই পরীক্ষা বাকির নিয়মের নয়, তাই দোকানের নিজের সেটিংয়ে শুরুর সীমা (ch1, 20 Dec 2026)
        app(SettingsService::class)->set('commerce.new_buyer_credit_limit', '1000000');

        $warehouse = Warehouse::query()->where('code', 'WH-MMS')->firstOrFail();
        $this->tea = Product::query()->where('name_en', 'Premium Tea 250gm')->firstOrFail();
        $list = PriceList::query()->create(['code' => 'TWEB4', 'name_en' => 'Web', 'is_active' => true]);
        PriceListItem::query()->create(['price_list_id' => $list->id, 'product_id' => $this->tea->id, 'price' => '170', 'valid_from' => now()->subDay()->toDateString()]);
        $this->shop = Storefront::query()->create(['code' => 'WEBG', 'name_en' => 'Web Gate', 'branch_id' => $branch->id, 'price_list_id' => $list->id,
            'status' => StorefrontStatus::LIVE, 'default_locale' => 'bn', 'currency' => 'BDT']);
        $this->shop->warehouses()->create(['company_id' => $this->company->id, 'warehouse_id' => $warehouse->id]);
        StorefrontProduct::query()->create(['storefront_id' => $this->shop->id, 'product_id' => $this->tea->id, 'published' => true]);

        $bank = $this->aBankLeaf();
        $this->method = PaymentMethod::query()->create(['code' => 'WEBPAY', 'name_en' => 'Web card', 'kind' => 'card', 'account_id' => $bank->id, 'is_active' => true]);

        foreach (['sslcommerz' => ['store_id' => 'teststore', 'store_password' => self::STORE_PASS],
            'bkash' => ['username' => 'u', 'password' => 'p', 'app_key' => 'k', 'app_secret' => 's']] as $gateway => $keys) {
            PaymentGateway::query()->create(['gateway' => $gateway, 'payment_method_id' => $this->method->id, 'credentials' => $keys, 'sandbox' => true, 'is_active' => true]);
        }
    }

    public function test_sslcommerz_money_lands_once_in_the_clearing_account_only_after_the_hash_and_the_validator_agree(): void
    {
        Queue::fake();
        CompanyWebhook::query()->create(['company_id' => $this->company->id, 'url' => 'https://example.com/hook', 'secret' => 'abc', 'events' => ['online_order.paid'], 'is_active' => true]);
        $order = $this->order();
        $total = (string) $order->salesOrder?->total;

        Http::fake([
            'sandbox.sslcommerz.com/gwprocess/*' => Http::response(['status' => 'SUCCESS', 'GatewayPageURL' => 'https://sandbox.sslcommerz.com/EasyCheckOut/x1', 'sessionkey' => 'S1']),
            'sandbox.sslcommerz.com/validator/*' => fn ($request) => Http::response(['status' => 'VALID', 'tran_id' => OnlinePayment::query()->latest('id')->value('tran_id'),
                'amount' => $total, 'currency_amount' => $total, 'currency_type' => 'BDT', 'bank_tran_id' => 'BT1']),
        ]);

        $this->post(route('commerce.pay.start', [$order->pay_token, 'sslcommerz']))->assertRedirect('https://sandbox.sslcommerz.com/EasyCheckOut/x1');
        $payment = OnlinePayment::query()->latest('id')->firstOrFail();
        $this->assertSame(PaymentStatus::STARTED, $payment->status);
        $this->assertSame(0, bccomp($total, (string) $payment->amount, 2), 'অঙ্ক বিক্রয় আদেশের মোট থেকে আসেনি');

        // ⛔ নকল ফেরা — হ্যাশ মেলে না: কিছুই বসে না
        $this->post(route('api.commerce.pay.ipn'), $this->ipn($payment, $total, 'wrong-pass'))->assertOk();
        $this->assertSame(PaymentStatus::FAILED, $payment->fresh()?->status);
        $this->assertNull($payment->fresh()?->receipt_voucher_id);

        // ⓘ আসল IPN — হ্যাশ আর validator দুটোই মেলে; পরে সত্যি টাকা এলে ব্যর্থ চেষ্টাও "পাওয়া" হয়
        $this->post(route('api.commerce.pay.ipn'), $this->ipn($payment, $total))->assertOk();
        $this->post(route('api.commerce.pay.ipn'), $this->ipn($payment, $total))->assertOk();
        $this->post(route('api.commerce.pay.return', $payment->tran_id), $this->ipn($payment, $total))
            ->assertRedirect(route('commerce.pay.show', $order->pay_token));

        $paid = $payment->fresh();
        $this->assertSame(PaymentStatus::PAID, $paid?->status);
        $this->assertSame('paid', $order->fresh()?->payment_state);
        $this->assertNotNull($paid?->receipt_voucher_id, 'হিসাব চালু, অথচ রসিদ বসল না');
        $this->assertArrayNotHasKey('verify_sign', (array) $paid?->raw);

        $vouchers = Voucher::query()->where('against_id', $order->sales_order_id)->where('type', Voucher::RECEIPT)->get();
        $this->assertCount(1, $vouchers, 'IPN আর ফেরা একাধিকবার এসে একাধিক রসিদ বসাল');
        $clearing = Account::query()->where('code', StandardChart::CARD_MFS_CLEARING.'-'.$this->method->id)->firstOrFail();
        $this->assertTrue($vouchers->first()?->lines->contains(fn ($l) => (int) $l->account_id === (int) $clearing->id && bccomp((string) $l->debit, '0', 4) > 0),
            'টাকা পদ্ধতির clearing খাতে বসেনি — settlement মিলানো এটা দেখবে না');

        Queue::assertPushed(SendCompanyWebhook::class, fn (SendCompanyWebhook $job) => $job->event === 'online_order.paid');
        $this->get(route('commerce.pay.show', $order->pay_token))->assertOk()->assertDontSee(__('commerce::payment.gateway.bkash'));
    }

    public function test_the_validator_saying_another_amount_is_not_money(): void
    {
        $order = $this->order();
        $total = (string) $order->salesOrder?->total;
        Http::fake([
            'sandbox.sslcommerz.com/gwprocess/*' => Http::response(['GatewayPageURL' => 'https://sandbox.sslcommerz.com/EasyCheckOut/x2']),
            'sandbox.sslcommerz.com/validator/*' => fn () => Http::response(['status' => 'VALID', 'tran_id' => OnlinePayment::query()->latest('id')->value('tran_id'), 'amount' => '1.00', 'currency_amount' => '1.00']),
        ]);

        $this->post(route('commerce.pay.start', [$order->pay_token, 'sslcommerz']));
        $payment = OnlinePayment::query()->latest('id')->firstOrFail();
        $this->post(route('api.commerce.pay.ipn'), $this->ipn($payment, $total))->assertOk();

        $this->assertSame(PaymentStatus::FAILED, $payment->fresh()?->status);
        $this->assertSame('unpaid', $order->fresh()?->payment_state);
    }

    /** ⛔ CO, 17 Dec 2026: গেটওয়ে মুদ্রা না বললে বা ফাঁকা বললে টাকা নয় — আগে ফাঁকাকে BDT ধরা হত */
    public function test_a_gateway_answer_that_names_no_currency_is_not_money(): void
    {
        $order = $this->order();
        $total = (string) $order->salesOrder?->total;
        Http::fake([
            'sandbox.sslcommerz.com/gwprocess/*' => Http::response(['GatewayPageURL' => 'https://sandbox.sslcommerz.com/EasyCheckOut/x3']),
            'sandbox.sslcommerz.com/validator/*' => fn () => Http::response(['status' => 'VALID', 'tran_id' => OnlinePayment::query()->latest('id')->value('tran_id'),
                'amount' => $total, 'currency_amount' => $total, 'currency_type' => '', 'bank_tran_id' => 'BT1']),
            'tokenized.sandbox.bka.sh/*/token/grant' => Http::response(['id_token' => 'T1']),
            'tokenized.sandbox.bka.sh/*/checkout/create' => Http::response(['paymentID' => 'PID7', 'bkashURL' => 'https://sandbox.payment.bkash.com/?paymentId=PID7']),
            'tokenized.sandbox.bka.sh/*/checkout/execute' => fn () => Http::response(['paymentID' => 'PID7', 'transactionStatus' => 'Completed', 'trxID' => 'TRX7',
                'amount' => $total, 'merchantInvoiceNumber' => OnlinePayment::query()->latest('id')->value('tran_id')]),
        ]);

        $this->post(route('commerce.pay.start', [$order->pay_token, 'sslcommerz']));
        $ssl = OnlinePayment::query()->latest('id')->firstOrFail();
        $this->post(route('api.commerce.pay.ipn'), $this->ipn($ssl, $total))->assertOk();
        $this->assertSame(PaymentStatus::FAILED, $ssl->fresh()?->status, 'ফাঁকা মুদ্রায় SSLCommerz-এর টাকা বসল');

        $this->post(route('commerce.pay.start', [$order->pay_token, 'bkash']));
        $bkash = OnlinePayment::query()->latest('id')->firstOrFail();
        $this->get(route('api.commerce.pay.return', $bkash->tran_id).'?paymentID=PID7&status=success')->assertRedirect();
        $this->assertSame(PaymentStatus::FAILED, $bkash->fresh()?->status, 'মুদ্রা ছাড়া bKash-এর টাকা বসল');

        $this->assertSame('unpaid', $order->fresh()?->payment_state);
        $this->assertSame(0, OnlinePayment::query()->where('status', PaymentStatus::PAID)->count());
    }

    public function test_bkash_is_paid_only_by_its_own_execute_not_by_the_browser_saying_success(): void
    {
        $order = $this->order();
        $total = (string) $order->salesOrder?->total;
        $executed = 0;

        Http::fake([
            'tokenized.sandbox.bka.sh/*/token/grant' => Http::response(['id_token' => 'T1']),
            'tokenized.sandbox.bka.sh/*/checkout/create' => Http::response(['paymentID' => 'PID1', 'bkashURL' => 'https://sandbox.payment.bkash.com/?paymentId=PID1']),
            'tokenized.sandbox.bka.sh/*/checkout/execute' => function () use (&$executed, $total) {
                $executed++;

                return Http::response(['paymentID' => 'PID1', 'transactionStatus' => 'Completed', 'trxID' => 'TRX9', 'amount' => $total, 'currency' => 'BDT',
                    'merchantInvoiceNumber' => OnlinePayment::query()->latest('id')->value('tran_id')]);
            },
        ]);

        $this->post(route('commerce.pay.start', [$order->pay_token, 'bkash']))->assertRedirect('https://sandbox.payment.bkash.com/?paymentId=PID1');
        $payment = OnlinePayment::query()->latest('id')->firstOrFail();

        // ⛔ অন্য paymentID বা status=cancel — bKash-কে জিজ্ঞেসও করা হয় না
        $this->get(route('api.commerce.pay.return', $payment->tran_id).'?paymentID=OTHER&status=success')->assertRedirect();
        $this->assertSame(0, $executed);
        $payment->forceFill(['status' => PaymentStatus::STARTED])->save();

        $this->get(route('api.commerce.pay.return', $payment->tran_id).'?paymentID=PID1&status=success')->assertRedirect(route('commerce.pay.show', $order->pay_token));
        $this->get(route('api.commerce.pay.return', $payment->tran_id).'?paymentID=PID1&status=success')->assertRedirect();

        $this->assertSame(1, $executed, 'একবার পাওয়া টাকায় আবার execute');
        $this->assertSame(PaymentStatus::PAID, $payment->fresh()?->status);
        $this->assertSame('TRX9', $payment->fresh()?->gateway_ref);
    }

    public function test_with_accounts_off_the_shop_keeps_its_own_ledger_and_writes_no_voucher(): void
    {
        $order = $this->order();
        $total = (string) $order->salesOrder?->total;
        app(SettingsService::class)->set('accounts.enabled', false);
        Http::fake([
            'sandbox.sslcommerz.com/gwprocess/*' => Http::response(['GatewayPageURL' => 'https://sandbox.sslcommerz.com/EasyCheckOut/x3']),
            // ⓘ names its currency — an answer without one is not money (test_a_gateway_answer_that_names_no_currency_is_not_money)
            'sandbox.sslcommerz.com/validator/*' => fn () => Http::response(['status' => 'VALID', 'tran_id' => OnlinePayment::query()->latest('id')->value('tran_id'), 'amount' => $total, 'currency_amount' => $total, 'currency_type' => 'BDT']),
        ]);
        $vouchers = Voucher::query()->count();

        $this->post(route('commerce.pay.start', [$order->pay_token, 'sslcommerz']));
        $payment = OnlinePayment::query()->latest('id')->firstOrFail();
        $this->post(route('api.commerce.pay.ipn'), $this->ipn($payment, $total))->assertOk();

        $this->assertSame(PaymentStatus::PAID, $payment->fresh()?->status);
        $this->assertNull($payment->fresh()?->receipt_voucher_id);
        $this->assertSame($vouchers, Voucher::query()->count());
    }

    public function test_the_keys_are_saved_but_never_shown_back(): void
    {
        $this->actingAs(User::query()->where('email', 'owner@abos.test')->firstOrFail());

        $this->get(route('commerce.gateway.index'))->assertOk()->assertDontSee(self::STORE_PASS);
        $this->put(route('commerce.gateway.save', 'sslcommerz'), ['payment_method_id' => $this->method->id, 'credentials' => ['store_id' => 'newstore', 'store_password' => ''],
            'is_active' => '1'])->assertSessionHasNoErrors();

        $row = PaymentGateway::query()->where('gateway', 'sslcommerz')->firstOrFail();
        $this->assertSame('newstore', $row->secret('store_id'));
        $this->assertSame(self::STORE_PASS, $row->secret('store_password'), 'ফাঁকা ঘর পুরনো চাবি মুছে দিল');
        $this->assertStringNotContainsString(self::STORE_PASS, (string) $row->getRawOriginal('credentials'), 'চাবি সাদা লেখায় বসেছে');
        $this->get(route('commerce.gateway.index'))->assertOk()->assertDontSee(self::STORE_PASS)->assertDontSee('newstore');
    }

    /**
     * ⭐ গ্যাপ ৬৮ — গেটওয়ের ফি সারিতে লেখা: SSLCommerz store_amount বললে সেটা থেকে; না বললে পদ্ধতির ফি% থেকে।
     * ⛔ রসিদে টাকা তবুও পুরোটা clearing-এ — ফি খরচে যায় settlement-এর সইয়ে, এখানে নয়।
     */
    public function test_the_gateway_fee_is_written_from_the_gateway_or_the_method_rate(): void
    {
        Queue::fake();
        $validator = fn (array $extra) => fn () => Http::response(['status' => 'VALID', 'tran_id' => OnlinePayment::query()->latest('id')->value('tran_id'), 'currency_type' => 'BDT'] + $extra);

        $order = $this->order();
        $total = (string) $order->salesOrder?->total;
        $kept = bcsub($total, '8.50', 2);
        // ⓘ ONE fake whose validator reads $answer — a second Http::fake() only appends, and the first stub for the same URL keeps
        //   answering (the second payment got this one's store_amount, so its fee came out 'gateway', not 'rate')
        $answer = ['amount' => $total, 'currency_amount' => $total, 'store_amount' => $kept];
        Http::fake([
            'sandbox.sslcommerz.com/gwprocess/*' => Http::response(['GatewayPageURL' => 'https://sandbox.sslcommerz.com/EasyCheckOut/f1']),
            'sandbox.sslcommerz.com/validator/*' => function () use (&$answer, $validator) {
                return $validator($answer)();
            },
        ]);
        $this->post(route('commerce.pay.start', [$order->pay_token, 'sslcommerz']));
        $payment = OnlinePayment::query()->latest('id')->firstOrFail();
        $this->post(route('api.commerce.pay.ipn'), $this->ipn($payment, $total))->assertOk();

        $paid = $payment->fresh();
        $this->assertSame(PaymentStatus::PAID, $paid?->status);
        $this->assertSame(0, bccomp('8.50', (string) $paid?->gateway_fee, 2));
        $this->assertSame('gateway', $paid?->gateway_fee_from);
        $voucher = Voucher::query()->findOrFail($paid?->receipt_voucher_id);
        $this->assertSame(0, bccomp($total, (string) $voucher->lines->sum('debit'), 2), '⛔ রসিদে পুরো টাকা — ফি এখানে কাটা নয়');

        $this->actingAs(User::query()->where('email', 'owner@abos.test')->firstOrFail());
        $this->get(route('commerce.order.show', $order))->assertOk()->assertSee('data-gateway-fee', false);

        // ⓘ গেটওয়ে চুপ — পদ্ধতির ২% থেকে
        $this->method->forceFill(['fee_percent' => '2'])->save();
        $second = $this->order();
        $total2 = (string) $second->salesOrder?->total;
        $answer = ['amount' => $total2, 'currency_amount' => $total2];
        $this->post(route('commerce.pay.start', [$second->pay_token, 'sslcommerz']));
        $p2 = OnlinePayment::query()->latest('id')->firstOrFail();
        $this->post(route('api.commerce.pay.ipn'), $this->ipn($p2, $total2, self::STORE_PASS, 'VAL2'))->assertOk();

        $this->assertSame(PaymentStatus::PAID, $p2->fresh()?->status);
        $this->assertSame('rate', $p2->fresh()?->gateway_fee_from);
        $fee2 = bcdiv(bcmul($total2, '2', 6), '100', 2);
        $this->assertSame(0, bccomp($fee2, (string) $p2->fresh()?->gateway_fee, 2));

        // ⭐ settlement-এ ফি আগে থেকে বসানো: মেলা দুই টাকার লেখা ফির যোগফল; বদলানো যায়, ফারাক দেখায়
        $expected = bcadd('8.50', $fee2, 2);
        $this->post(route('commerce.payment.compare'), ['payment_method_id' => $this->method->id, 'report' => "VAL1,{$total}\nVAL2,{$total2}"])
            ->assertOk()->assertSee('data-expected-fee="'.$expected.'"', false)->assertSee('value="'.rtrim(rtrim($expected, '0'), '.').'"', false); // ⓘ x-ui.field shows a number input without trailing zeros (15.30 → 15.3)
        $entered = bcadd($expected, '0.50', 2);
        // ⓘ ব্যাংক/বিকাশে টাকা গেলে লেনদেন নম্বর লাগে (হিসাবের নিয়ম, অক্টোবর ২০২৬; ফর্মে bank_reference) — আগে পরীক্ষা পাঠাত না (rt22b)
        $this->post(route('commerce.payment.submit'), [
            'payment_method_id' => $this->method->id, 'receipts' => [$paid?->receipt_voucher_id, $p2->fresh()?->receipt_voucher_id],
            'fee' => $entered, 'bank_date' => today()->toDateString(), 'bank_reference' => 'FESET8501',
        ])->assertSessionHasNoErrors()->assertSessionHas('fee_variance', '0.50');
        $doc = CardSettlement::query()->latest('id')->firstOrFail();
        $this->assertSame(0, bccomp($entered, (string) $doc->fee, 2), 'খাতায় দেওয়া ফি-ই যায়');

        // ⛔ কমার্স বন্ধ — settlement-এর পর্দাই নেই, তাই আগে থেকে বসানোও নেই
        app(SettingsService::class)->set('commerce.enabled', false);
        $this->assertNotSame(200, $this->get(route('commerce.payment.settle'))->getStatusCode());
    }

    private function order(): OnlineOrder
    {
        $this->post(route('commerce.storefront.checkout', $this->shop->public_id), [
            'name' => 'Payer', 'phone' => '01999-555777', 'fulfilment' => 'pickup', 'pay_mode' => 'prepaid', 'qty' => [$this->tea->id => '2'],
        ])->assertSessionHasNoErrors();

        return OnlineOrder::query()->with('salesOrder')->latest('id')->firstOrFail();
    }

    /** @return array<string, string> SSLCommerz-এর IPN, তার নিজের হ্যাশের নিয়মে */
    private function ipn(OnlinePayment $payment, string $amount, string $password = self::STORE_PASS, string $valId = 'VAL1'): array
    {
        $fields = ['tran_id' => $payment->tran_id, 'val_id' => $valId, 'amount' => $amount, 'status' => 'VALID', 'currency' => 'BDT', 'bank_tran_id' => 'BT1'];
        $parts = $fields + ['store_passwd' => md5($password)];
        ksort($parts);

        return $fields + [
            'verify_key' => implode(',', array_keys($fields)),
            'verify_sign' => md5(implode('&', array_map(fn ($k, $v) => $k.'='.$v, array_keys($parts), $parts))),
        ];
    }
}
