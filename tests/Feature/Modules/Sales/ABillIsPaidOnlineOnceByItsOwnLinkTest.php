<?php

declare(strict_types=1);

namespace Tests\Feature\Modules\Sales;

use App\Core\Contracts\OnlinePaymentGateways;
use App\Core\Services\SettingsService;
use App\Core\Support\CompanyContext;
use App\Models\Company;
use App\Models\User;
use App\Modules\Accounts\Models\Account;
use App\Modules\Accounts\Models\Voucher;
use App\Modules\Accounts\Services\AccountService;
use App\Modules\Customer\Models\Customer;
use App\Modules\Customer\Services\CustomerService;
use App\Modules\Inventory\Models\Product;
use App\Modules\Inventory\Models\Warehouse;
use App\Modules\Sales\Models\InvoicePayLink;
use App\Modules\Sales\Models\InvoiceWebPayment;
use App\Modules\Sales\Models\SalesInvoice;
use App\Modules\Sales\Services\InvoicePayLinks;
use App\Modules\Sales\Services\SalesInvoiceService;
use App\Modules\Sales\TokenDoors\InvoicePayLinkDoor;
use App\Modules\Sales\TokenDoors\InvoicePaymentTryDoor;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * An ordinary sales bill paid online by its own link (owner, 2 Jan 2027; [[InvoicePayLinks]]).
 *
 * Claims: off by default and nothing shows without a gateway; the customer is asked for what the bill owes at that moment;
 * only the gateway's own answer with the same amount and currency counts; return and IPN book one receipt against the bill;
 * money that came after the bill was paid another way becomes the customer's advance; money the books could not take yet is
 * kept, not asked for twice, and booked by the later sweep; an unknown, ended or cancelled key opens nothing.
 */
final class ABillIsPaidOnlineOnceByItsOwnLinkTest extends TestCase
{
    use RefreshDatabase;

    /** @var list<array{id: int, gateway: string}> */
    public static array $choices = [];

    /** @var array{account_id: int, instrument: ?string}|null */
    public static ?array $money = null;

    private Company $company;

    private User $owner;

    private Customer $customer;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DemoSeeder::class);
        $this->company = Company::query()->where('code', 'TDEPOT')->firstOrFail();
        CompanyContext::set($this->company->id, $this->company->defaultBranch()?->id);
        $this->owner = User::query()->where('email', 'owner@abos.test')->firstOrFail();
        $this->actingAs($this->owner);

        self::$choices = [['id' => 7, 'gateway' => 'sslcommerz']];
        self::$money = ['account_id' => (int) Account::query()->where('money_kind', Account::CASH)->where('is_group', false)->orderBy('code')->firstOrFail()->id, 'instrument' => null];
        app(SettingsService::class)->set(InvoicePayLinks::SWITCH, true);

        $this->customer = app(CustomerService::class)->create(['name_en' => 'Online Payer', 'credit_limit' => 0, 'credit_days' => 0]);
        $this->customer->forceFill(['credit_limit' => '1000000000'])->save();

        $this->app->instance(OnlinePaymentGateways::class, new class implements OnlinePaymentGateways
        {
            public function choices(): array
            {
                return ABillIsPaidOnlineOnceByItsOwnLinkTest::$choices;
            }

            public function start(int $gatewayId, array $attempt, array $buyer, array $urls): array
            {
                return ['redirect' => 'https://gateway.test/pay/'.$attempt['tran_id'].'?back='.urlencode($urls['success']), 'session_ref' => 'S-'.$attempt['tran_id']];
            }

            public function verify(int $gatewayId, array $attempt, array $input): array
            {
                $ok = ($input['status'] ?? '') === 'VALID';

                return ['ok' => $ok, 'gateway_ref' => $ok ? (string) ($input['val_id'] ?? '') : null, 'amount' => isset($input['amount']) ? (string) $input['amount'] : null,
                    'currency' => (string) ($input['currency'] ?? ''), 'reason' => $ok ? null : 'not_valid', 'raw' => ['status' => $input['status'] ?? null]];
            }

            public function moneyAccount(int $gatewayId): ?array
            {
                return ABillIsPaidOnlineOnceByItsOwnLinkTest::$money;
            }
        });
    }

    public function test_it_is_off_by_default_and_the_button_needs_the_switch_and_a_gateway(): void
    {
        $bill = $this->bill();
        $page = route('sales.invoice.show', $bill);
        $this->get($page)->assertOk()->assertSee('data-pay-link', false);

        self::$choices = [];
        $this->get($page)->assertOk()->assertDontSee('data-pay-link', false);

        self::$choices = [['id' => 7, 'gateway' => 'sslcommerz']];
        app(SettingsService::class)->set(InvoicePayLinks::SWITCH, false);
        $this->get($page)->assertOk()->assertDontSee('data-pay-link', false);
        $this->post(route('sales.invoice.pay_link', $bill))->assertSessionHasErrors('pay_link');
        $this->assertSame(0, InvoicePayLink::query()->count());

        $row = collect(require app_path('Modules/Sales/module.php'))->get('settings');
        $this->assertFalse(collect($row)->firstWhere('key', InvoicePayLinks::SWITCH)['default'], 'a company opts in');
    }

    public function test_the_verified_payment_books_one_receipt_against_the_bill(): void
    {
        // the real engine names a clearing account for card and MFS money; the receipt must take it
        self::$money = ['account_id' => (int) app(AccountService::class)->clearingFor(1, 'SSL')->id, 'instrument' => null];
        $bill = $this->bill();
        $due = bcadd($bill->dueAmount(), '0', 2);
        $token = $this->link($bill);
        $this->assertDatabaseMissing('sal_pay_links', ['token_hash' => $token]);

        $this->asGuest();
        $this->get(route('sales.bill_pay', $token))->assertOk()->assertSee((string) $bill->document_no)->assertSee('data-gateway="sslcommerz"', false);

        // the browser's word with another amount is not a payment
        $first = $this->startTry($token, $due);
        $this->post(route('api.sales.bill_pay.return', $first->tran_id), ['status' => 'VALID', 'val_id' => 'V-1', 'amount' => '1.00', 'currency' => 'BDT'])
            ->assertRedirect(route('sales.bill_pay.done', $first->tran_id));
        $this->assertSame(InvoiceWebPayment::FAILED, $first->fresh()?->status);
        $this->assertStringStartsWith('amount_mismatch', (string) $first->fresh()?->failed_reason);
        $this->get(route('sales.bill_pay.done', $first->tran_id))->assertOk()->assertSee('data-not-paid', false);

        $second = $this->startTry($token, $due);
        $paid = ['status' => 'VALID', 'val_id' => 'V-2', 'amount' => $due, 'currency' => 'BDT'];
        $this->post(route('api.sales.bill_pay.ipn', $second->tran_id), $paid)->assertOk();
        $this->post(route('api.sales.bill_pay.ipn', $second->tran_id), $paid)->assertOk();
        $this->get(route('api.sales.bill_pay.return', $second->tran_id).'?'.http_build_query($paid))->assertRedirect();
        $this->get(route('sales.bill_pay.done', $second->tran_id))->assertOk()->assertSee('data-paid', false);

        $row = $second->fresh();
        $this->assertSame(InvoiceWebPayment::PAID, $row?->status, (string) $row?->failed_reason);
        $this->assertNotNull($row->receipt_voucher_id, (string) $row->failed_reason);
        $this->inCompany();
        $receipts = Voucher::query()->where('against_type', SalesInvoice::drillSourceType())->where('against_id', $bill->id)->get();
        $this->assertCount(1, $receipts, 'return and IPN book one receipt');
        $this->assertSame(0, bccomp(SalesInvoice::query()->findOrFail($bill->id)->dueAmount(), '0', 2), 'the bill is paid');

        // nothing left: the page offers nothing and a new try is refused
        $this->asGuest();
        $this->get(route('sales.bill_pay', $token))->assertOk()->assertSee('data-closed', false);
        $this->post(route('sales.bill_pay.start', $token), ['gateway' => 7])->assertSessionHasErrors('gateway');
    }

    public function test_one_gateway_transaction_is_not_booked_twice_and_late_money_is_an_advance(): void
    {
        $bill = $this->bill();
        $due = bcadd($bill->dueAmount(), '0', 2);
        $token = $this->link($bill);
        $this->asGuest();
        [$a, $b, $c] = [$this->startTry($token, $due), $this->startTry($token, $due), $this->startTry($token, $due)];

        foreach ([[$a, 'SAME'], [$b, 'SAME'], [$c, 'OTHER']] as [$try, $ref]) {
            $this->post(route('api.sales.bill_pay.ipn', $try->tran_id), ['status' => 'VALID', 'val_id' => $ref, 'amount' => $due, 'currency' => 'BDT'])->assertOk();
        }

        $this->assertSame('duplicate_gateway_ref', $b->fresh()?->failed_reason);
        $this->assertSame(InvoiceWebPayment::PAID, $c->fresh()?->status, 'real money is never dropped');
        $this->inCompany();
        $late = Voucher::query()->findOrFail($c->fresh()?->receipt_voucher_id);
        $this->assertNull($late->against_id, 'the bill was already paid: an advance, not tied to it');
        $this->assertSame((int) $this->customer->id, (int) $late->party_id);
    }

    public function test_money_the_books_could_not_take_is_kept_not_asked_again_and_booked_later(): void
    {
        $bill = $this->bill();
        $due = bcadd($bill->dueAmount(), '0', 2);
        $token = $this->link($bill);
        $this->asGuest();
        $try = $this->startTry($token, $due);
        $money = self::$money;
        self::$money = null;
        $this->post(route('api.sales.bill_pay.ipn', $try->tran_id), ['status' => 'VALID', 'val_id' => 'V-9', 'amount' => $due, 'currency' => 'BDT'])->assertOk();

        $this->assertSame(InvoiceWebPayment::PAID, $try->fresh()?->status);
        $this->assertNull($try->fresh()?->receipt_voucher_id);
        $this->assertStringStartsWith('books:', (string) $try->fresh()?->failed_reason);
        $this->get(route('sales.bill_pay', $token))->assertOk()->assertSee('data-closed', false);

        self::$money = $money;
        $this->inCompany();
        app(InvoicePayLinks::class)->recheckDue();
        $this->assertNotNull($try->fresh()?->receipt_voucher_id, (string) $try->fresh()?->failed_reason);
        $this->assertSame(0, bccomp(SalesInvoice::query()->findOrFail($bill->id)->dueAmount(), '0', 2));
    }

    public function test_the_pay_link_door_shuts_unknown_ended_and_cancelled_links(): void
    {
        $door = app(InvoicePayLinkDoor::class);
        $this->assertNotSame('', $door->reason());
        $this->assertNull($door->open(Str::random(40)));

        $bill = $this->bill();
        $token = $this->link($bill);
        $key = $door->open($token);
        $this->assertSame((int) $this->company->id, $key?->companyId);
        $this->assertSame((int) $bill->branch_id, $key->branchId);

        $link = InvoicePayLink::query()->firstOrFail();
        foreach ([['cancelled_at' => now()], ['cancelled_at' => null, 'expires_at' => now()->subMinute()]] as $shut) {
            $link->forceFill($shut)->save();
            $this->assertNull($door->open($token));
            $this->get(route('sales.bill_pay', $token))->assertNotFound();
            $this->post(route('sales.bill_pay.start', $token), ['gateway' => 7])->assertNotFound();
        }

        $this->get('/bill-pay/'.Str::random(40))->assertNotFound();
        $this->get('/bill-pay/short')->assertNotFound();
    }

    public function test_the_payment_try_door_shuts_an_unknown_number_on_every_path(): void
    {
        $door = app(InvoicePaymentTryDoor::class);
        $this->assertNotSame('', $door->reason());
        $unknown = InvoicePayLinks::TRAN_SLOT;
        $this->assertNull($door->open($unknown));

        $this->get(route('sales.bill_pay.done', $unknown))->assertNotFound();
        $this->post(route('api.sales.bill_pay.return', $unknown))->assertNotFound();
        $this->post(route('api.sales.bill_pay.ipn', $unknown), ['status' => 'VALID'])->assertNotFound();

        $token = $this->link($this->bill());
        $try = $this->startTry($token, null);
        $this->assertSame((int) $this->company->id, $door->open($try->tran_id)?->companyId);
    }

    private function bill(): SalesInvoice
    {
        $service = app(SalesInvoiceService::class);

        return $service->confirm($service->create(
            ['customer_id' => $this->customer->id, 'warehouse_id' => Warehouse::query()->where('is_default', true)->firstOrFail()->id, 'trx_date' => now()->toDateString()],
            [['product_id' => Product::query()->firstOrFail()->id, 'qty' => '2', 'rate' => '100']],
        ))->fresh();
    }

    private function link(SalesInvoice $bill): string
    {
        $response = $this->post(route('sales.invoice.pay_link', $bill))->assertSessionHasNoErrors()->assertSessionHas('shared_link');
        $this->assertSame(1, preg_match('#/bill-pay/([A-Za-z0-9]{40})$#', (string) $response->getSession()->get('shared_link'), $m));

        return $m[1];
    }

    private function startTry(string $token, ?string $amount): InvoiceWebPayment
    {
        $before = (int) InvoiceWebPayment::acrossAllCompanies()->max('id');
        $response = $this->post(route('sales.bill_pay.start', $token), ['gateway' => 7])->assertSessionHasNoErrors();
        $try = InvoiceWebPayment::acrossAllCompanies()->where('id', '>', $before)->firstOrFail();
        $this->assertStringStartsWith('https://gateway.test/pay/'.$try->tran_id, (string) $response->headers->get('Location'));
        $this->assertStringContainsString(urlencode('/'.$try->tran_id.'/return'), (string) $response->headers->get('Location'), 'the gateway comes back to this try');

        if ($amount !== null) {
            $this->assertSame(0, bccomp($amount, (string) $try->amount, 4), 'asked for what the bill owes');
        }

        return $try;
    }

    private function asGuest(): void
    {
        $this->app['auth']->guard('web')->logout();
        $this->flushSession();
    }

    private function inCompany(): void
    {
        CompanyContext::set($this->company->id, $this->company->defaultBranch()?->id);
    }
}
