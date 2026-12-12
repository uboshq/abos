<?php

declare(strict_types=1);

namespace Tests\Feature\Modules\Sales;

use App\Core\Services\SettingsService;
use App\Core\Support\CompanyContext;
use App\Core\Support\DocumentStatus;
use App\Models\Company;
use App\Models\User;
use App\Modules\Accounts\Models\Account;
use App\Modules\Accounts\Models\Voucher;
use App\Modules\Accounts\Services\CashTillService;
use App\Modules\Accounts\Services\StandardChart;
use App\Modules\Inventory\Models\Product;
use App\Modules\Inventory\Models\Warehouse;
use App\Modules\MasterData\Models\PaymentMethod;
use App\Modules\MasterData\Models\TransferMode;
use App\Modules\Sales\Models\MfsGateway;
use App\Modules\Sales\Models\MfsPayment;
use App\Modules\Sales\Models\SalesInvoice;
use App\Modules\Sales\Support\MfsGatewayDrivers;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * ⭐ বিকাশ/নগদের চেকআউটকে অঙ্কটা সার্ভার বলে, প্রদানকারী সই-করা ফল ফেরত দেয় (১২ ডিসেম্বর ২০২৬; কার্ড মেশিনের যমজ)।
 *
 * ⓘ হাতের উদাহরণ — নমুনার বিল POS-1-3307, ৳44,839 ভাগ করে: ৳30,000 বিকাশের চেকআউটে (TrxID BK7A3XQ9LM, দাতা 01712345678)
 *   + ৳14,839 নগদ। বিল পাকা হলে বিকাশের খাতে 30,000, ড্রয়ারে 14,839, বিকাশের রসিদের নম্বর BK7A3XQ9LM, পথ "পে-বিল",
 *   দাতার নম্বরের কেবল ********678, বিলের বাকি ০।
 *
 * ভাঙার উপায় (প্রতিটা একটা পরীক্ষা লাল করে):
 * - ফলের অঙ্ক-মেলানো তুলে দিলে — অন্য অঙ্কের ফল বসে যায়।
 * - সই-যাচাই তুলে দিলে — ভুল চাবির ফল বসে যায়।
 * - `spend()` না ডাকলে — একই TrxID দুই বিলে চলে।
 * - পথের পাহারা (চালু, MFS) তুলে দিলে — বন্ধ পথের বা নগদ/ব্যাংক পদ্ধতির চেকআউট চলে।
 */
final class AnMfsCheckoutIsToldTheAmountTest extends TestCase
{
    use RefreshDatabase;

    private const SECRET = 'bkash-gateway-secret-for-tests';

    private const TRX = 'BK7A3XQ9LM';

    private Company $company;

    private Warehouse $warehouse;

    private Product $product;

    private Account $bkash;

    private PaymentMethod $bkashMethod;

    private PaymentMethod $nagadMethod;

    private TransferMode $payBill;

    private MfsGateway $gateway;

    private MfsGateway $handGateway;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DemoSeeder::class);

        $this->company = Company::query()->where('code', 'TDEPOT')->firstOrFail();
        CompanyContext::set($this->company->id, $this->company->defaultBranch()?->id);
        $this->actingAs(User::query()->where('email', 'owner@abos.test')->firstOrFail());

        app(StandardChart::class)->install();
        app(CashTillService::class)->ensurePrimaryTill();
        app(SettingsService::class)->set('sales.screen_pos', true);

        $this->warehouse = Warehouse::query()->where('is_default', true)->firstOrFail();
        $this->product = Product::query()->firstOrFail();

        $this->bkash = $this->mfsAccount('1105-BKGW', 'bKash merchant');
        $this->bkashMethod = $this->method('BKGW', 'bKash', $this->bkash, 'mfs');
        $this->nagadMethod = $this->method('NGGW', 'Nagad', $this->mfsAccount('1105-NGGW', 'Nagad merchant'), 'mfs');

        $this->payBill = TransferMode::query()->firstOrCreate(
            ['company_id' => $this->company->id, 'code' => 'PAY_BILL'],
            ['name_en' => 'Pay bill / Merchant pay', 'name_bn' => 'পে-বিল / সরাসরি', 'applies_to' => 'mfs', 'is_active' => true],
        );

        $this->gateway = MfsGateway::query()->create([
            'name' => 'bKash checkout', 'payment_method_id' => $this->bkashMethod->id,
            'driver' => MfsGatewayDrivers::SIGNED_CALLBACK, 'secret' => self::SECRET, 'is_active' => true,
        ]);
        $this->handGateway = MfsGateway::query()->create([
            'name' => 'Nagad by hand', 'payment_method_id' => $this->nagadMethod->id,
            'driver' => MfsGatewayDrivers::MANUAL, 'is_active' => true,
        ]);
    }

    /** ⭐ হাতের উদাহরণ — ৳44,839 = ৳30,000 বিকাশের চেকআউটে + ৳14,839 নগদ */
    public function test_a_split_bill_takes_bkash_through_the_gateway_and_the_rest_in_cash(): void
    {
        $started = $this->postJson(route('sales.pos.mfs_payment.start'), [
            'mfs_gateway_id' => $this->gateway->id, 'amount' => '30000', 'bill_no' => 'POS-1-3307',
        ])->assertCreated();
        $payment = MfsPayment::query()->findOrFail($started->json('data.id'));

        // ⓘ চেকআউটের লেখায় সার্ভারের অঙ্ক — ক্যাশিয়ার টাইপ করেন না
        $this->assertSame('ABOS-MFS|'.$payment->public_id.'|30000.00|POS-1-3307', $started->json('data.checkout.qr'));
        $this->assertSame(MfsPayment::PENDING, $payment->status);

        $this->signedResult($this->gateway, $this->paid($payment, '30000.00'))->assertOk();

        $payment->refresh();
        $this->assertSame(MfsPayment::PAID, $payment->status);
        $this->assertSame(self::TRX, $payment->provider_trx_id);
        $this->assertSame('********678', $payment->payer_msisdn, '⛔ দাতার পুরো নম্বর খাতায় বসেছে');
        $this->assertFalse($payment->by_hand);

        $tillBefore = app(CashTillService::class)->ensurePrimaryTill()->account->balanceOn();

        $this->checkout('44839', ['paid' => '44839', 'payments' => [
            ['payment_method_id' => (string) $this->bkashMethod->id, 'amount' => '30000', 'reference' => '', 'mfs_payment_id' => (string) $payment->id],
            ['payment_method_id' => '', 'amount' => '14839', 'reference' => ''],
        ]])->assertSessionHasNoErrors()->assertRedirect();

        $receipt = Voucher::query()->where('type', Voucher::RECEIPT)->where('origin', Voucher::ORIGIN_COUNTER)
            ->where('instrument_no', self::TRX)->sole();
        $this->assertSame($this->payBill->id, (int) $receipt->transfer_mode_id, '⛔ চেকআউটের টাকার পথ পে-বিল নয়');
        $this->assertSame(0, bccomp($this->bkash->fresh()->balanceOn(), '30000', 4), '⛔ বিকাশে ৩০,০০০ নয়');

        $till = app(CashTillService::class)->ensurePrimaryTill()->account->fresh()->balanceOn();
        $this->assertSame(0, bccomp(bcsub($till, $tillBefore, 4), '14839', 4), '⛔ ড্রয়ারে ১৪,৮৩৯ নয়');

        $this->assertSame(0, bccomp(SalesInvoice::query()->latest('id')->firstOrFail()->dueAmount(), '0', 4));
        $this->assertSame($receipt->id, (int) $payment->fresh()->voucher_id);
        $this->assertSame(0, bccomp(bcadd('30000', '14839', 2), '44839', 2));
    }

    /** ⛔ ভুল চাবি, পুরনো সময় বা সই নেই — ৪০১, কিছুই বসে না; হাতের পথে সই-দরজাই নেই */
    public function test_a_result_without_the_gateways_signature_writes_nothing(): void
    {
        $payment = $this->start('1500', 'POS-1-3308');
        $body = $this->paid($payment, '1500.00');

        $this->signedResult($this->gateway, $body, 'another-secret')->assertStatus(401);
        $this->signedResult($this->gateway, $body, self::SECRET, time() - 301)->assertStatus(401);
        $this->call('POST', $this->url($this->gateway), [], [], [], ['CONTENT_TYPE' => 'application/json', 'HTTP_ACCEPT' => 'application/json'], $body)
            ->assertStatus(401);
        $this->signedResult($this->handGateway, $body)->assertStatus(404);

        $payment->refresh();
        $this->assertSame(MfsPayment::PENDING, $payment->status);
        $this->assertNull($payment->provider_trx_id);
    }

    /** @return array<string, array{0: string}> */
    public static function badResults(): array
    {
        return [
            'one paisa more' => ['amount'],
            'one paisa less' => ['less'],
            'a broken TrxID' => ['trx'],
            'a broken payer number' => ['msisdn'],
            'a checkout of another gateway' => ['other'],
            'an unknown checkout' => ['unknown'],
        ];
    }

    /** ⛔ অঙ্ক পয়সা পর্যন্ত, ঠিক TrxID, ঠিক নম্বর, নিজের পথের চেকআউট — নইলে বসে না */
    #[DataProvider('badResults')]
    public function test_a_wrong_result_is_refused(string $case): void
    {
        $payment = $this->start('1500', 'POS-1-3309');

        $other = MfsGateway::query()->create([
            'name' => 'bKash checkout 2', 'payment_method_id' => $this->bkashMethod->id,
            'driver' => MfsGatewayDrivers::SIGNED_CALLBACK, 'secret' => self::SECRET, 'is_active' => true,
        ]);

        [$gateway, $body, $status] = match ($case) {
            'amount' => [$this->gateway, $this->paid($payment, '1500.01'), 422],
            'less' => [$this->gateway, $this->paid($payment, '1499.99'), 422],
            'trx' => [$this->gateway, $this->paid($payment, '1500.00', 'BK-7A'), 422],
            'msisdn' => [$this->gateway, $this->paid($payment, '1500.00', self::TRX, '0171'), 422],
            'other' => [$other, $this->paid($payment, '1500.00'), 404],
            'unknown' => [$this->gateway, str_replace((string) $payment->public_id, '00000000-0000-4000-8000-000000000000', $this->paid($payment, '1500.00')), 404],
        };

        $this->signedResult($gateway, $body)->assertStatus($status);
        $this->assertSame(MfsPayment::PENDING, $payment->fresh()->status);
    }

    /** ⓘ একই ফল দুইবার — ঠিক আছে; অন্য ফল — ৪০৯, আগেরটা থাকে; একই TrxID অন্য চেকআউটে — ৪০৯ */
    public function test_the_same_result_twice_is_fine_and_a_different_one_conflicts(): void
    {
        $payment = $this->start('1500', 'POS-1-3310');
        $body = $this->paid($payment, '1500.00');

        $this->signedResult($this->gateway, $body)->assertOk();
        $this->signedResult($this->gateway, $body)->assertOk();

        $failed = json_encode(['payment' => $payment->public_id, 'status' => 'failed', 'amount' => '1500.00'], JSON_THROW_ON_ERROR);
        $this->signedResult($this->gateway, $failed)->assertStatus(409);
        $this->signedResult($this->gateway, $this->paid($payment, '1500.00', 'BK0000OTHER'))->assertStatus(409);

        $this->assertSame(MfsPayment::PAID, $payment->fresh()->status);
        $this->assertSame(self::TRX, $payment->fresh()->provider_trx_id);

        $second = $this->start('1500', 'POS-1-3311');
        $this->signedResult($this->gateway, $this->paid($second, '1500.00'))->assertStatus(409);
        $this->assertSame(MfsPayment::PENDING, $second->fresh()->status, '⛔ একটা TrxID দুই চেকআউটে বসেছে');
    }

    /** ⛔ জোড়া পথে TrxID হাতে নয়; হাতের পথে হাতে — একই TrxID দুবার নয় */
    public function test_a_trx_id_by_hand_only_where_nothing_is_connected(): void
    {
        $connected = $this->start('1500', 'POS-1-3312');
        $this->postJson(route('sales.pos.mfs_payment.by_hand', $connected->public_id), ['trx_id' => self::TRX])
            ->assertStatus(422)->assertJsonPath('errors.trx_id.0', __('sales::mfs_gateway.by_hand_not_here'));
        $this->assertSame(MfsPayment::PENDING, $connected->fresh()->status);

        $byHand = $this->start('900', 'POS-1-3313', $this->handGateway);
        $this->postJson(route('sales.pos.mfs_payment.by_hand', $byHand->public_id), ['trx_id' => 'ng12ab34cd', 'msisdn' => '+8801812345678'])
            ->assertOk()->assertJsonPath('data.trx_id', 'NG12AB34CD')->assertJsonPath('data.by_hand', true)->assertJsonPath('data.payer', '********678');

        $again = $this->start('900', 'POS-1-3314', $this->handGateway);
        $this->postJson(route('sales.pos.mfs_payment.by_hand', $again->public_id), ['trx_id' => 'NG12AB34CD'])
            ->assertStatus(422)->assertJsonPath('errors.trx_id.0', __('sales::mfs_gateway.trx_used', ['trx' => 'NG12AB34CD']));
        $this->assertSame(MfsPayment::PENDING, $again->fresh()->status);
    }

    /** @return array<string, array{0: string}> */
    public static function closedGateways(): array
    {
        return [
            'a switched-off gateway' => ['off'],
            'a switched-off method' => ['method_off'],
            'a cash method' => ['cash'],
            'a bank method' => ['bank'],
            'no amount' => ['zero'],
            'three decimals' => ['decimals'],
        ];
    }

    /** ⛔ বন্ধ পথ, বন্ধ পদ্ধতি, নগদ বা ব্যাংকের পদ্ধতি, ভুল অঙ্ক — চেকআউট খোলে না, কিছুই লেখে না */
    #[DataProvider('closedGateways')]
    public function test_a_checkout_opens_only_on_a_live_mfs_gateway(string $case): void
    {
        $gateway = $this->gateway;
        $amount = '1500';

        if ($case === 'off') {
            $gateway->update(['is_active' => false]);
        } elseif ($case === 'method_off') {
            $this->bkashMethod->update(['is_active' => false]);
        } elseif ($case === 'cash') {
            $till = app(CashTillService::class)->ensurePrimaryTill()->account;
            $gateway->update(['payment_method_id' => $this->method('CSGW', 'Cash', $till, 'cash')->id]);
        } elseif ($case === 'bank') {
            $bank = $this->mfsAccount('1102-BNGW', 'Bank', Account::BANK, StandardChart::BANK);
            $gateway->update(['payment_method_id' => $this->method('BNGW', 'Bank', $bank, 'bank')->id]);
        } else {
            $amount = $case === 'zero' ? '0' : '1500.005';
        }

        $before = MfsPayment::query()->count();

        [$field, $message] = match ($case) {
            'off', 'method_off' => ['mfs_gateway_id', __('sales::mfs_gateway.gateway_off')],
            'cash', 'bank' => ['mfs_gateway_id', __('sales::mfs_gateway.not_mfs')],
            'zero', 'decimals' => ['amount', __('sales::mfs_gateway.bad_amount')],
        };

        $this->postJson(route('sales.pos.mfs_payment.start'), ['mfs_gateway_id' => $gateway->id, 'amount' => $amount, 'bill_no' => 'POS-1-3315'])
            ->assertStatus(422)->assertJsonPath('errors.'.$field.'.0', $message);

        $this->assertSame($before, MfsPayment::query()->count(), '⛔ বন্ধ বা ভুল পথে চেকআউট খুলেছে');
    }

    /** @return array<string, array{0: string}> */
    public static function wrongMfsParts(): array
    {
        return [
            'pay-bill money with no checkout' => ['none'],
            'a checkout not paid yet' => ['pending'],
            'a checkout of another amount' => ['amount'],
            'a checkout of another account' => ['method'],
            'a checkout already used' => ['used'],
            'a gateway switched off after payment' => ['off'],
        ];
    }

    /** ⛔ বিকাশের টাকা কেবল পরিশোধিত, অখরচ, চালু পথের, একই অঙ্কের চেকআউটে — নইলে বিল বা রসিদ কিছুই নয় */
    #[DataProvider('wrongMfsParts')]
    public function test_mfs_money_needs_a_paid_unused_checkout_of_that_amount(string $case): void
    {
        $payment = $this->start('1500', 'POS-1-3316');

        if ($case !== 'pending') {
            $this->signedResult($this->gateway, $this->paid($payment, '1500.00'))->assertOk();
        }

        if ($case === 'used') {
            $this->checkout('1500', $this->mfsPart($payment, '1500'))->assertSessionHasNoErrors();
        }

        if ($case === 'off') {
            $this->gateway->update(['is_active' => false]);
        }

        $invoices = SalesInvoice::query()->count();
        $receipts = Voucher::query()->where('type', Voucher::RECEIPT)->count();

        [$part, $expected] = match ($case) {
            'none' => [['payment_method_id' => (string) $this->bkashMethod->id, 'amount' => '1500', 'reference' => 'TYPED12345',
                'transfer_mode_id' => (string) $this->payBill->id], __('sales::mfs_gateway.payment_required', ['method' => $this->bkashMethod->name()])],
            'pending' => [$this->mfsPart($payment, '1500')['payments'][0], __('sales::mfs_gateway.payment_not_paid')],
            'amount' => [$this->mfsPart($payment, '1400')['payments'][0],
                __('sales::mfs_gateway.payment_other_amount', ['payment' => '1500.00', 'part' => '1400.00'])],
            'method' => [['payment_method_id' => (string) $this->nagadMethod->id, 'amount' => '1500', 'reference' => '',
                'mfs_payment_id' => (string) $payment->id], __('sales::mfs_gateway.payment_other_method')],
            'used' => [$this->mfsPart($payment, '1500')['payments'][0], __('sales::mfs_gateway.trx_used', ['trx' => self::TRX])],
            'off' => [$this->mfsPart($payment, '1500')['payments'][0], __('sales::mfs_gateway.gateway_off')],
        };

        $rate = $case === 'amount' ? '1400' : '1500';
        $this->checkout($rate, ['paid' => $rate, 'payments' => [$part]])->assertSessionHasErrors('payments');
        $this->assertSame($expected, (string) session('errors')->first('payments'));

        $this->assertSame($invoices, SalesInvoice::query()->count(), '⛔ চেকআউট ছাড়া বিল বসে গেছে');
        $this->assertSame($receipts, Voucher::query()->where('type', Voucher::RECEIPT)->count(), '⛔ চেকআউট ছাড়া রসিদ বসে গেছে');
    }

    /** ⓘ হাতের পথের হিসাবে (নগদ) আগের পথ ভাঙে না — ক্যাশিয়ার TrxID লেখেন, চেকআউট লাগে না */
    public function test_a_typed_trx_id_still_works_where_nothing_is_connected(): void
    {
        $this->checkout('2500', ['paid' => '2500', 'payments' => [
            ['payment_method_id' => (string) $this->nagadMethod->id, 'amount' => '2500', 'reference' => 'NG99TYPED1',
                'transfer_mode_id' => (string) $this->payBill->id],
        ]])->assertSessionHasNoErrors()->assertRedirect();

        $this->assertSame(0, bccomp($this->nagadMethod->account->fresh()->balanceOn(), '2500', 4));
    }

    /** ⓘ ভাষার প্রতিটা চাবি দুই ভাষাতেই আছে */
    public function test_every_message_exists_in_both_languages(): void
    {
        $bn = require base_path('app/Modules/Sales/Resources/lang/bn/mfs_gateway.php');
        $en = require base_path('app/Modules/Sales/Resources/lang/en/mfs_gateway.php');

        $this->assertSame(array_keys($bn), array_keys($en));
    }

    // ── যন্ত্রপাতি ──────────────────────────────────────────────────────

    private function start(string $amount, string $billNo, ?MfsGateway $gateway = null): MfsPayment
    {
        $id = $this->postJson(route('sales.pos.mfs_payment.start'), [
            'mfs_gateway_id' => ($gateway ?? $this->gateway)->id, 'amount' => $amount, 'bill_no' => $billNo,
        ])->assertCreated()->json('data.id');

        return MfsPayment::query()->findOrFail($id);
    }

    private function paid(MfsPayment $payment, string $amount, string $trx = self::TRX, string $msisdn = '01712345678'): string
    {
        return json_encode([
            'payment' => $payment->public_id, 'status' => 'paid', 'amount' => $amount, 'trx_id' => $trx, 'msisdn' => $msisdn,
        ], JSON_THROW_ON_ERROR);
    }

    /** @return array<string, mixed> */
    private function mfsPart(MfsPayment $payment, string $amount): array
    {
        return ['paid' => $amount, 'payments' => [[
            'payment_method_id' => (string) $this->bkashMethod->id, 'amount' => $amount, 'reference' => '',
            'mfs_payment_id' => (string) $payment->id,
        ]]];
    }

    private function url(MfsGateway $gateway): string
    {
        return '/api/v1/mfs-gateways/'.$this->company->public_id.'/'.$gateway->public_id.'/result';
    }

    private function signedResult(MfsGateway $gateway, string $body, string $secret = self::SECRET, ?int $at = null): TestResponse
    {
        $ts = (string) ($at ?? time());

        return $this->call('POST', $this->url($gateway), [], [], [], [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_ACCEPT' => 'application/json',
            'HTTP_X_ABOS_TIMESTAMP' => $ts,
            'HTTP_X_ABOS_SIGNATURE' => 'sha256='.hash_hmac('sha256', $ts.'.'.$body, $secret),
        ], $body);
    }

    private function mfsAccount(string $code, string $name, string $kind = Account::MFS, string $parent = StandardChart::MOBILE_MONEY): Account
    {
        return Account::query()->create([
            'company_id' => $this->company->id, 'code' => $code, 'name_en' => $name, 'name_bn' => $name,
            'parent_id' => StandardChart::find($parent)->id, 'type' => Account::ASSET, 'nature' => Account::DEBIT,
            'money_kind' => $kind, 'is_active' => true, 'status' => DocumentStatus::CONFIRMED,
        ]);
    }

    private function method(string $code, string $name, Account $account, string $kind): PaymentMethod
    {
        return PaymentMethod::query()->create([
            'company_id' => $this->company->id, 'code' => $code, 'name_en' => $name, 'name_bn' => $name, 'kind' => $kind,
            'account_id' => $account->id, 'needs_reference' => $kind !== 'cash', 'is_active' => true,
        ]);
    }

    /** @param  array<string, mixed>  $money */
    private function checkout(string $rate, array $money): TestResponse
    {
        return $this->post(route('sales.pos.checkout'), [
            'warehouse_id' => $this->warehouse->id,
            'lines' => [['product_id' => $this->product->id, 'qty' => '1', 'rate' => $rate]],
            ...$money,
        ]);
    }
}
