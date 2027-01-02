<?php

declare(strict_types=1);

namespace Tests\Feature\Modules\Commerce;

use App\Core\Services\SettingsService;
use App\Core\Support\CompanyContext;
use App\Core\Support\PaymentRecheckSteps;
use App\Models\Branch;
use App\Models\Company;
use App\Models\User;
use App\Modules\Accounts\Models\Voucher;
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
use Illuminate\Http\Client\Factory;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Tests\Concerns\HasABankLeaf;
use Tests\TestCase;

/**
 * Money the gateway took is never lost with its answer (31 Dec 2026): a silent gateway does not make a try "failed", our own
 * server asks again (five times, then closes the try), the money is booked once by the usual road, and nothing is ever
 * taken by the sweep itself. The keys can be checked from the screen, and new keys are used at once.
 */
final class APaidBuyerWhoNeverCameBackIsStillFoundTest extends TestCase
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

    public function test_an_answer_lost_at_bkash_is_not_called_failed_and_the_sweep_finds_the_money_once(): void
    {
        [$order, $payment, $total] = $this->startedAtBkash($up);
        $this->get(route('api.commerce.pay.return', $payment->tran_id).'?paymentID=PID1&status=success')->assertRedirect();

        $this->assertSame(PaymentStatus::STARTED, $payment->fresh()?->status, 'money may be taken - this is not a failure');
        $this->get(route('commerce.pay.show', $order->pay_token))->assertOk()->assertSee('data-payment-waiting', false)
            ->assertDontSee(route('commerce.pay.start', [$order->pay_token, 'bkash']));

        // not due yet: nobody is asked
        $up = true;
        $this->artisan('payments:recheck')->expectsOutput('asked: 0, paid: 0')->assertSuccessful();

        $this->travel(11)->minutes();
        $this->artisan('payments:recheck')->expectsOutput('asked: 1, paid: 1')->assertSuccessful();
        $this->artisan('payments:recheck')->expectsOutput('asked: 0, paid: 0')->assertSuccessful();

        $this->assertSame(PaymentStatus::PAID, $payment->fresh()?->status);
        $this->assertNull($payment->fresh()?->failed_reason);
        $this->assertSame('paid', $order->fresh()?->payment_state);
        $this->assertSame(1, Voucher::query()->where('against_id', $order->sales_order_id)->where('type', Voucher::RECEIPT)->count());
        // the sweep only asks - it never takes money the buyer did not finish
        $sent = fn (string $path): int => Http::recorded(fn ($r) => str_contains($r->url(), $path))->count();
        $this->assertSame(1, $sent('/checkout/execute'), 'only the buyer\'s own return executes');
        $this->assertSame(2, $sent('/checkout/payment/status'), 'at the return, and once by the sweep');
    }

    public function test_the_sweep_never_executes_a_payment_the_buyer_left_open(): void
    {
        [, $payment] = $this->startedAtBkash($up, 'Initiated');
        $up = true;
        $this->travel(11)->minutes();
        $this->artisan('payments:recheck')->expectsOutput('asked: 1, paid: 0')->assertSuccessful();

        $this->assertSame(PaymentStatus::STARTED, $payment->fresh()?->status);
        Http::assertNotSent(fn ($r) => str_contains($r->url(), '/checkout/execute'));
    }

    public function test_a_gateway_that_stays_silent_is_asked_five_times_and_then_the_try_closes(): void
    {
        [, $payment] = $this->startedAtBkash($up);

        foreach (PaymentRecheckSteps::MINUTES as $i => $minutes) {
            $this->travelTo($payment->created_at->addMinutes($minutes + 1));
            $this->artisan('payments:recheck')->expectsOutput('asked: 1, paid: 0')->assertSuccessful();
            $this->assertSame($i === 4 ? PaymentStatus::FAILED : PaymentStatus::STARTED, $payment->fresh()?->status);
        }

        $this->travel(1)->days();
        $this->artisan('payments:recheck')->expectsOutput('asked: 0, paid: 0')->assertSuccessful();
    }

    public function test_a_lost_sslcommerz_ipn_is_found_by_our_own_number_and_the_amount_must_still_match(): void
    {
        Queue::fake();
        $order = $this->order();
        $total = (string) $order->salesOrder?->total;
        $amount = $total;
        Http::fake([
            'sandbox.sslcommerz.com/gwprocess/*' => Http::response(['GatewayPageURL' => 'https://sandbox.sslcommerz.com/EasyCheckOut/r1', 'sessionkey' => 'S1']),
            'sandbox.sslcommerz.com/validator/api/merchantTransIDvalidationAPI.php*' => fn ($r) => Http::response(['APIConnect' => 'DONE', 'no_of_trans_found' => 2,
                'element' => [['status' => 'FAILED', 'tran_id' => $r['tran_id']], ['status' => 'VALID', 'tran_id' => $r['tran_id'], 'val_id' => 'V-'.$r['tran_id']]]]),
            'sandbox.sslcommerz.com/validator/api/validationserverAPI.php*' => function ($r) use (&$amount) {
                return Http::response(['status' => 'VALID', 'tran_id' => substr($r['val_id'], 2), 'amount' => $amount, 'currency_amount' => $amount, 'currency_type' => 'BDT']);
            },
        ]);

        $this->post(route('commerce.pay.start', [$order->pay_token, 'sslcommerz']));
        $payment = OnlinePayment::query()->latest('id')->firstOrFail();
        $this->travel(11)->minutes();
        $this->artisan('payments:recheck')->expectsOutput('asked: 1, paid: 1')->assertSuccessful();
        $this->assertSame(PaymentStatus::PAID, $payment->fresh()?->status);

        $amount = '1.00';
        $second = $this->order();
        $this->post(route('commerce.pay.start', [$second->pay_token, 'sslcommerz']));
        $short = OnlinePayment::query()->latest('id')->firstOrFail();
        $this->travel(11)->minutes();
        $this->artisan('payments:recheck')->expectsOutput('asked: 1, paid: 0')->assertSuccessful();
        $this->assertSame(PaymentStatus::FAILED, $short->fresh()?->status);
        $this->assertStringStartsWith('amount_mismatch', (string) $short->fresh()?->failed_reason);
        // staff settle that one by hand - it is not asked again
        $this->travel(1)->hours();
        $this->artisan('payments:recheck')->expectsOutput('asked: 0, paid: 0')->assertSuccessful();
    }

    public function test_a_shop_with_the_module_off_is_not_touched(): void
    {
        $this->startedAtBkash($up);
        app(SettingsService::class)->set('commerce.enabled', false);
        $this->travel(11)->minutes();
        $this->artisan('payments:recheck')->expectsOutput('asked: 0, paid: 0')->assertSuccessful();
    }

    public function test_new_bkash_keys_are_used_at_once_not_after_the_old_token_runs_out(): void
    {
        $granted = [];
        Http::fake([
            '*/token/grant' => function ($r) use (&$granted) {
                $granted[] = $r['app_key'];

                return Http::response(['id_token' => 'T-'.$r['app_key']]);
            },
            '*/checkout/create' => Http::response(['paymentID' => 'PID1', 'bkashURL' => 'https://sandbox.payment.bkash.com/?paymentId=PID1']),
        ]);
        $order = $this->order();
        $this->post(route('commerce.pay.start', [$order->pay_token, 'bkash']));
        PaymentGateway::query()->where('gateway', 'bkash')->firstOrFail()->update(['credentials' => ['username' => 'u', 'password' => 'p', 'app_key' => 'k2', 'app_secret' => 's2']]);
        $this->post(route('commerce.pay.start', [$order->pay_token, 'bkash']));

        $this->assertSame(['k', 'k2'], $granted);
    }

    public function test_the_check_button_says_whether_the_keys_work_and_never_shows_a_key(): void
    {
        $this->actingAs(User::query()->where('email', 'owner@abos.test')->firstOrFail());
        $ok = true;
        Http::fake([
            '*/token/grant' => function () use (&$ok) {
                return $ok ? Http::response(['id_token' => 'T1']) : Http::response(['statusCode' => '2001', 'statusMessage' => 'Invalid App Key'], 401);
            },
            'sandbox.sslcommerz.com/validator/*' => function () use (&$ok) {
                return $ok ? Http::response(['APIConnect' => 'DONE', 'no_of_trans_found' => 0]) : Http::response('down', 503);
            },
        ]);
        $page = route('commerce.gateway.index');

        foreach (['bkash', 'sslcommerz'] as $gateway) {
            $this->from($page)->followingRedirects()->post(route('commerce.gateway.check', $gateway))->assertOk()->assertSee('data-connection="ok"', false);
        }

        $ok = false;
        $this->from($page)->followingRedirects()->post(route('commerce.gateway.check', 'bkash'))->assertOk()
            ->assertSee('data-connection="no"', false)->assertSee('Invalid App Key');
        $this->from($page)->followingRedirects()->post(route('commerce.gateway.check', 'sslcommerz'))->assertOk()
            ->assertSee(__('commerce::payment.connection.silent'))->assertDontSee(self::STORE_PASS);
        $this->assertSame(0, OnlinePayment::query()->count());
    }

    public function test_an_error_with_words_at_the_return_is_not_called_failed(): void
    {
        foreach ([[['message' => 'Internal error'], 500], [['message' => 'The incoming token has expired'], 401], [['statusCode' => '9999', 'statusMessage' => 'System Error'], 200]] as [$body, $code]) {
            Queue::fake();
            Http::swap(new Factory);
            Http::fake([
                '*/token/grant' => Http::response(['id_token' => 'T1']),
                '*/checkout/create' => Http::response(['paymentID' => 'PID1', 'bkashURL' => 'https://sandbox.payment.bkash.com/?paymentId=PID1']),
                '*/checkout/execute' => Http::response($body, $code),
                '*/checkout/payment/status' => Http::response($body, $code),
            ]);
            $order = $this->order();
            $this->post(route('commerce.pay.start', [$order->pay_token, 'bkash']))->assertRedirect();
            $payment = OnlinePayment::query()->latest('id')->firstOrFail();
            $this->assertSame(20, strlen($payment->tran_id));
            $this->get(route('api.commerce.pay.return', $payment->tran_id).'?paymentID=PID1&status=success')->assertRedirect();
            $this->assertSame(PaymentStatus::STARTED, $payment->fresh()?->status, 'HTTP '.$code);
            $this->get(route('commerce.pay.show', $order->pay_token))->assertOk()->assertSee('data-payment-waiting', false);
        }
    }

    /** @return array{0: OnlineOrder, 1: OnlinePayment, 2: string} */
    private function startedAtBkash(?bool &$up, string $said = 'Completed'): array
    {
        Queue::fake();
        $up = false;
        $order = $this->order();
        $total = (string) $order->salesOrder?->total;
        Http::fake([
            '*/token/grant' => Http::response(['id_token' => 'T1']),
            '*/checkout/create' => Http::response(['paymentID' => 'PID1', 'bkashURL' => 'https://sandbox.payment.bkash.com/?paymentId=PID1']),
            '*/checkout/execute' => Http::response('', 504),
            '*/checkout/payment/status' => function () use (&$up, $said, $total) {
                return ! $up ? Http::response('', 504) : Http::response(['paymentID' => 'PID1', 'transactionStatus' => $said, 'trxID' => 'TRX9',
                    'amount' => $total, 'currency' => 'BDT', 'merchantInvoiceNumber' => OnlinePayment::query()->latest('id')->value('tran_id')]);
            },
        ]);
        $this->post(route('commerce.pay.start', [$order->pay_token, 'bkash']))->assertRedirect();

        return [$order, OnlinePayment::query()->latest('id')->firstOrFail(), $total];
    }

    private function order(): OnlineOrder
    {
        $this->post(route('commerce.storefront.checkout', $this->shop->public_id), [
            'name' => 'Payer', 'phone' => '01999-555777', 'fulfilment' => 'pickup', 'pay_mode' => 'prepaid', 'qty' => [$this->tea->id => '2'],
        ])->assertSessionHasNoErrors();

        return OnlineOrder::query()->with('salesOrder')->latest('id')->firstOrFail();
    }
}
