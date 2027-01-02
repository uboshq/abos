<?php

declare(strict_types=1);

namespace Tests\Feature\Modules\Commerce;

use App\Core\Contracts\OnlinePaymentGateways;
use App\Core\Services\SettingsService;
use App\Core\Support\CompanyContext;
use App\Models\Company;
use App\Models\User;
use App\Modules\Accounts\Models\Account;
use App\Modules\Accounts\Models\Voucher;
use App\Modules\Accounts\Services\StandardChart;
use App\Modules\Beauty\Models\PayLink;
use App\Modules\Beauty\Models\WebPayment;
use App\Modules\Beauty\Services\Digital\PayLinks;
use App\Modules\Commerce\Models\PaymentGateway;
use App\Modules\Customer\Services\CustomerService;
use App\Modules\MasterData\Models\PaymentMethod;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Tests\Concerns\HasABankLeaf;
use Tests\TestCase;

/**
 * A module that borrows the gateway engine ([[OnlinePaymentGateways]]) gets a receipt for card and MFS money too.
 *
 * Found 2 Jan 2027: the engine names the method's clearing account (1106), and Beauty asked again whether it was a cash or
 * bank account - it is not, on purpose - so a paid deposit never got its receipt. Every earlier test used a made-up gateway.
 */
final class GatewayMoneyForAnotherModuleLandsInClearingTest extends TestCase
{
    use HasABankLeaf;
    use RefreshDatabase;

    private Company $company;

    private PaymentGateway $gateway;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DemoSeeder::class);
        $this->company = Company::query()->where('code', 'TDEPOT')->firstOrFail();
        CompanyContext::set($this->company->id, $this->company->defaultBranch()?->id);
        $this->actingAs(User::query()->where('email', 'owner@abos.test')->firstOrFail());
        app(SettingsService::class)->set('commerce.enabled', true);

        $method = PaymentMethod::query()->create(['code' => 'WEBMFS', 'name_en' => 'Web MFS', 'kind' => 'mfs', 'account_id' => $this->aBankLeaf()->id, 'is_active' => true]);
        $this->gateway = PaymentGateway::query()->create(['gateway' => 'sslcommerz', 'payment_method_id' => $method->id, 'sandbox' => true, 'is_active' => true,
            'credentials' => ['store_id' => 'x', 'store_password' => 'y']]);
    }

    public function test_a_beauty_payment_through_the_real_engine_gets_one_receipt_in_clearing(): void
    {
        $customer = app(CustomerService::class)->create(['name_en' => 'Web Guest', 'credit_limit' => 0, 'credit_days' => 0]);
        $link = PayLink::query()->forceCreate(['company_id' => $this->company->id, 'branch_id' => $this->company->defaultBranch()?->id, 'customer_id' => $customer->id,
            'purpose' => PayLink::ORDER, 'amount' => '200', 'currency' => 'BDT', 'token_hash' => hash('sha256', 'one'), 'expires_at' => now()->addDay()]);
        $payment = WebPayment::query()->forceCreate(['company_id' => $this->company->id, 'pay_link_id' => $link->id, 'gateway_id' => $this->gateway->id, 'gateway' => 'sslcommerz',
            'amount' => '200', 'currency' => 'BDT', 'status' => WebPayment::PAID, 'tran_id' => 'T-ONE', 'gateway_ref' => 'V-ONE', 'paid_at' => now()]);

        app(PayLinks::class)->book($payment);
        app(PayLinks::class)->book($payment->fresh());

        $row = $payment->fresh();
        $this->assertNotNull($row?->receipt_voucher_id, (string) $row?->failed_reason);
        $receipt = Voucher::query()->with('lines')->findOrFail($row->receipt_voucher_id);
        $clearing = Account::query()->where('code', StandardChart::CARD_MFS_CLEARING)->firstOrFail();
        $debit = $receipt->lines->first(fn ($l) => bccomp((string) $l->debit, '0', 4) > 0);
        $this->assertSame($clearing->id, Account::query()->findOrFail($debit?->account_id)->parent_id, 'the money waits in clearing until it is settled');
        $this->assertSame(1, Voucher::query()->where('instrument_no', 'V-ONE')->count());
    }

    public function test_the_engine_still_refuses_an_account_that_cannot_take_money(): void
    {
        $income = Account::query()->where('type', Account::INCOME)->where('is_group', false)->firstOrFail();

        foreach (['mfs', 'bank'] as $kind) {
            PaymentMethod::query()->whereKey($this->gateway->payment_method_id)->update(['kind' => $kind, 'account_id' => $income->id]);

            try {
                app(OnlinePaymentGateways::class)->moneyAccount($this->gateway->id);
                $this->fail('an income account took gateway money: '.$kind);
            } catch (ValidationException $e) {
                $this->assertArrayHasKey('payment_method_id', $e->errors());
            }
        }

        PaymentMethod::query()->whereKey($this->gateway->payment_method_id)->update(['account_id' => null]);
        $this->assertNull(app(OnlinePaymentGateways::class)->moneyAccount($this->gateway->id));
    }
}
