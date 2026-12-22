<?php

declare(strict_types=1);

namespace Tests\Feature\Modules\Commerce;

use App\Core\Engines\Approval\ApprovalEngine;
use App\Core\Services\PermissionSyncer;
use App\Core\Services\SettingsService;
use App\Core\Support\CompanyContext;
use App\Models\Approval;
use App\Models\ApprovalFlow;
use App\Models\ApprovalFlowStep;
use App\Models\Branch;
use App\Models\Company;
use App\Models\User;
use App\Modules\Accounts\Models\Account;
use App\Modules\Accounts\Services\StandardChart;
use App\Modules\Commerce\Models\OnlineOrder;
use App\Modules\Commerce\Models\OnlinePayment;
use App\Modules\Commerce\Models\OnlineRefund;
use App\Modules\Commerce\Models\PaymentGateway;
use App\Modules\Commerce\Models\Storefront;
use App\Modules\Commerce\Models\StorefrontProduct;
use App\Modules\Commerce\Services\OnlinePayments;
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
use Spatie\Permission\Models\Role;
use Tests\Concerns\HasABankLeaf;
use Tests\TestCase;

/**
 * ⭐ CO-র দুই সিদ্ধান্ত (17 Dec 2026):
 *   ১. ফেরতে সই — কোম্পানির ছক (`commerce.refund`) চালু থাকলে শেষ সইয়ের আগে গেটওয়েকে কিছুই বলা হয় না, "না"-তে কিছুই না;
 *      অপেক্ষার ফেরতও "পাওয়ার বেশি নয়"-তে গোনা হয়। গেটওয়ে নিজে না পারলে সইয়ের পরে পোর্টালের নম্বর।
 *   ২. settlement কাগজে "এই দিনের ফেরত" — নিট = রসিদ − ফেরত − ফি, আর clearing খাত শূন্যে মেলে।
 */
final class ARefundWaitsForItsSignatureAndTheSettlementNetsItTest extends TestCase
{
    use HasABankLeaf;
    use RefreshDatabase;

    private Storefront $shop;

    private Product $tea;

    private PaymentMethod $method;

    private Account $bank;

    private User $signer;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DemoSeeder::class);
        Queue::fake();

        $company = Company::query()->where('code', 'TDEPOT')->firstOrFail();
        $branch = Branch::query()->where('company_id', $company->id)->where('code', 'MMS')->firstOrFail();
        CompanyContext::set($company->id, $branch->id);
        app(SettingsService::class)->set('commerce.enabled', true);
        // ⓘ নতুন অনলাইন ক্রেতার শুরুর বাকি-সীমা (CO, 20 Dec 2026) — নিয়ম ক-তে ক্যাশ অন ডেলিভারি সীমায় মাপা হয়, আর নতুন ক্রেতা সীমা ০ নিয়ে
        //   জন্মান; এই পরীক্ষা বাকির নিয়মের নয়, তাই দোকানের নিজের সেটিংয়ে শুরুর সীমা (ch1, 20 Dec 2026)
        app(SettingsService::class)->set('commerce.new_buyer_credit_limit', '1000000');

        $warehouse = Warehouse::query()->where('code', 'WH-MMS')->firstOrFail();
        $this->tea = Product::query()->where('name_en', 'Premium Tea 250gm')->firstOrFail();
        $list = PriceList::query()->create(['code' => 'TWEB8', 'name_en' => 'Web', 'is_active' => true]);
        PriceListItem::query()->create(['price_list_id' => $list->id, 'product_id' => $this->tea->id, 'price' => '170', 'valid_from' => now()->subDay()->toDateString()]);
        $this->shop = Storefront::query()->create(['code' => 'WEBS', 'name_en' => 'Web Sign', 'branch_id' => $branch->id, 'price_list_id' => $list->id,
            'status' => StorefrontStatus::LIVE, 'default_locale' => 'bn', 'currency' => 'BDT']);
        $this->shop->warehouses()->create(['company_id' => $company->id, 'warehouse_id' => $warehouse->id]);
        StorefrontProduct::query()->create(['storefront_id' => $this->shop->id, 'product_id' => $this->tea->id, 'published' => true]);

        $this->bank = $this->aBankLeaf();
        $this->method = PaymentMethod::query()->create(['code' => 'WEBSG', 'name_en' => 'Web wallet', 'kind' => 'mfs', 'account_id' => $this->bank->id, 'is_active' => true]);

        PaymentGateway::query()->create(['gateway' => 'bkash', 'payment_method_id' => $this->method->id, 'sandbox' => true, 'is_active' => true,
            'credentials' => ['username' => 'u', 'password' => 'p', 'app_key' => 'k', 'app_secret' => 's']]);
        PaymentGateway::query()->create(['gateway' => 'nagad', 'payment_method_id' => $this->method->id, 'sandbox' => true, 'is_active' => true,
            'credentials' => ['merchant_id' => 'm', 'merchant_private_key' => 'x', 'nagad_public_key' => 'y']]);

        // ⓘ সইদাতা আলাদা মানুষ — নিজের ফেরতে নিজে সই নয়
        $this->signer = User::create(['name' => 'Refund Signer', 'email' => 'refund-signer@abos.test', 'password' => 'x']);
        $this->signer->companies()->attach($company->id, ['is_active' => true]);
        CompanyContext::forCompany((int) $company->id, fn () => $this->signer->assignRole(Role::findOrCreate(PermissionSyncer::SUPER_ADMIN_ROLE, 'web')));

        $this->actingAs(User::query()->where('email', 'owner@abos.test')->firstOrFail());
    }

    public function test_with_the_flow_on_nothing_goes_back_before_the_last_signature(): void
    {
        $this->aFlow();
        [$order, $payment] = $this->paid('bkash');
        $calls = 0;
        Http::fake([
            'tokenized.sandbox.bka.sh/*/token/grant' => Http::response(['id_token' => 'T1']),
            'tokenized.sandbox.bka.sh/*/payment/refund' => function () use (&$calls) {
                $calls++;

                return Http::response(['transactionStatus' => 'Completed', 'refundTrxID' => 'RFS1']);
            },
        ]);

        $this->post(route('commerce.payment.refund', $payment), ['amount' => '100', 'reason' => 'damaged'])->assertSessionHasNoErrors();
        $refund = OnlineRefund::query()->firstOrFail();
        $this->assertSame(OnlineRefund::PENDING, $refund->status);
        $this->assertNotNull($refund->approval_id);
        $this->assertSame(0, $calls, '⛔ সইয়ের আগেই গেটওয়েকে ফেরত বলা হলো');
        $this->assertNull($refund->voucher_id);

        // ⛔ অপেক্ষার ফেরতও গোনা — বাকিটার বেশি চাওয়া যায় না
        $this->post(route('commerce.payment.refund', $payment), ['amount' => (string) $payment->amount, 'reason' => 'again'])->assertSessionHasErrors('amount');

        $this->actingAs($this->signer)->get(route('approval.inbox.show', $this->pending()->id))->assertOk();
        app(ApprovalEngine::class)->approve($this->pending(), $this->signer);

        $refund->refresh();
        $this->assertSame(OnlineRefund::DONE, $refund->status);
        $this->assertSame('RFS1', $refund->ref);
        $this->assertSame(1, $calls);
        $this->assertNotNull($refund->voucher_id);
        $this->assertSame(0, bccomp((string) $payment->fresh()?->refunded_amount, '100', 4));
        $this->assertSame('unpaid', $order->fresh()?->payment_state);
    }

    public function test_a_no_moves_nothing_and_a_signed_nagad_refund_waits_for_the_portal_number(): void
    {
        $this->aFlow();
        [, $payment] = $this->paid('nagad');

        $this->post(route('commerce.payment.refund', $payment), ['amount' => '50', 'reason' => 'no'])->assertSessionHasNoErrors();
        app(ApprovalEngine::class)->reject($this->pending(), $this->signer, 'not damaged');
        $this->assertSame(OnlineRefund::REJECTED, OnlineRefund::query()->latest('id')->value('status'));
        $this->assertSame(0, bccomp((string) $payment->fresh()?->refunded_amount, '0', 4));

        $this->post(route('commerce.payment.refund', $payment), ['amount' => '50', 'reason' => 'yes'])->assertSessionHasNoErrors();
        app(ApprovalEngine::class)->approve($this->pending(), $this->signer);
        $refund = OnlineRefund::query()->latest('id')->firstOrFail();
        $this->assertSame(OnlineRefund::AWAITING_REF, $refund->status);
        $this->assertSame(0, bccomp((string) $payment->fresh()?->refunded_amount, '0', 4), 'নম্বরের আগেই ফেরত ধরা হলো');

        $this->post(route('commerce.refund.ref', $refund), ['refund_ref' => 'NGP-9'])->assertSessionHasNoErrors();
        $refund->refresh();
        $this->assertSame(OnlineRefund::DONE, $refund->status);
        $this->assertSame('NGP-9', $refund->ref);
        $this->assertNotNull($refund->voucher_id);
    }

    public function test_the_settlement_takes_the_days_refunds_off_the_net_and_clearing_ends_at_zero(): void
    {
        [, $payment] = $this->paid('nagad');
        $this->post(route('commerce.payment.refund', $payment), ['amount' => '40', 'reason' => 'short', 'refund_ref' => 'NGR-1'])->assertSessionHasNoErrors();
        $refund = OnlineRefund::query()->firstOrFail();
        $clearing = Account::query()->where('code', StandardChart::CARD_MFS_CLEARING.'-'.$this->method->id)->firstOrFail();
        $gross = (string) $payment->amount;
        $this->assertSame(0, bccomp($clearing->balanceOn(), bcsub($gross, '40', 4), 4));
        $bankBefore = $this->bank->fresh()->balanceOn();

        $this->post(route('commerce.payment.compare'), ['payment_method_id' => $this->method->id, 'report' => "G-nagad,{$gross}"])
            ->assertOk()->assertSee('NGR-1');
        // ⓘ ব্যাংক/বিকাশে টাকা গেলে লেনদেন নম্বর লাগে (হিসাবের নিয়ম, অক্টোবর ২০২৬; ফর্মে bank_reference) — আগে পরীক্ষা পাঠাত না (rt22b)
        $this->post(route('commerce.payment.submit'), [
            'payment_method_id' => $this->method->id, 'receipts' => [$payment->receipt_voucher_id], 'refunds' => [$refund->voucher_id],
            'fee' => '5', 'bank_date' => today()->toDateString(), 'bank_reference' => 'RFSET5001',
        ])->assertSessionHasNoErrors();

        $doc = CardSettlement::query()->firstOrFail();
        $this->assertSame(CardSettlement::POSTED, $doc->status);
        $this->assertSame(0, bccomp((string) $doc->refunds, '40', 4));
        $this->assertSame(0, bccomp((string) $doc->net, bcsub(bcsub($gross, '40', 4), '5', 4), 4));
        $this->assertSame(0, bccomp($clearing->fresh()->balanceOn(), '0', 4), '⛔ clearing শূন্যে মেলেনি');
        $this->assertSame(0, bccomp(bcsub($this->bank->fresh()->balanceOn(), $bankBefore, 4), (string) $doc->net, 4));

        // ⛔ একই ফেরত দ্বিতীয় কাগজে নয়
        $this->post(route('commerce.payment.submit'), [
            'payment_method_id' => $this->method->id, 'receipts' => [$payment->receipt_voucher_id], 'refunds' => [$refund->voucher_id],
            'bank_date' => today()->toDateString(), 'bank_reference' => 'RFSET5002',
        ])->assertSessionHasErrors();
    }

    private function aFlow(): void
    {
        $flow = ApprovalFlow::create(['module' => 'commerce', 'action' => 'refund', 'threshold_amount' => null]);
        ApprovalFlowStep::create(['approval_flow_id' => $flow->id, 'level' => 1, 'approver_type' => ApprovalFlowStep::BY_USER, 'approver_id' => $this->signer->id]);
    }

    private function pending(): Approval
    {
        return Approval::query()->where('module', 'commerce')->where('action', 'refund')->where('status', Approval::PENDING)->latest('id')->firstOrFail();
    }

    /** @return array{0: OnlineOrder, 1: OnlinePayment} */
    private function paid(string $gateway): array
    {
        $this->post(route('commerce.storefront.checkout', $this->shop->public_id), [
            'name' => 'Sign Buyer', 'phone' => '01999-515151', 'fulfilment' => 'pickup', 'pay_mode' => 'prepaid', 'qty' => [$this->tea->id => '2'],
        ])->assertSessionHasNoErrors();
        $order = OnlineOrder::query()->with('salesOrder')->latest('id')->firstOrFail();

        $payment = OnlinePayment::query()->create([
            'company_id' => $order->company_id, 'online_order_id' => $order->id, 'gateway' => $gateway,
            'gateway_id' => PaymentGateway::query()->where('gateway', $gateway)->value('id'), 'amount' => (string) $order->salesOrder?->total,
            'currency' => 'BDT', 'status' => PaymentStatus::PAID, 'tran_id' => 'C'.now()->format('ymd').strtoupper(substr(md5('s'.$gateway), 0, 14)),
            'session_ref' => 'S1', 'gateway_ref' => 'G-'.$gateway, 'paid_at' => now(),
        ]);
        $order->update(['payment_state' => 'paid']);
        $this->assertNotNull(app(OnlinePayments::class)->book($payment));

        return [$order->fresh(), $payment->fresh()];
    }
}
