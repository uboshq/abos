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
use Illuminate\Validation\ValidationException;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Spatie\Permission\Models\Role;
use Tests\Concerns\HasABankLeaf;
use Tests\TestCase;

/**
 * ⭐ কমার্সের টাকা একবারই নড়ে (CO, কমার্স রিভিউ ৪ — 19 Dec 2026):
 *   - ফেরতের পোর্টাল-নম্বর দুবার, বা শেষ সইয়ের খবর দুবার — ফেরত একবারই;
 *   - সরাসরি ফেরত গেটওয়েতে যাওয়ার আগে তালায় জায়গা ধরে, তাই একসাথে দুটো গেটওয়েতে পৌঁছায় না;
 *   - অর্ডার আগেই শোধ হলে পরে আসা গেটওয়ের টাকা "বাড়তি" লেখা; অঙ্ক না মিললে টাকা বসে না, কত এসেছিল লেখা।
 */
final class OnlineMoneyMovesOnlyOnceTest extends TestCase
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

    /** ⛔ নম্বর দুবার জমা পড়লে ফেরত একবারই গোনা */
    public function test_a_portal_number_sent_twice_counts_the_refund_once(): void
    {
        $this->aFlow();
        [, $payment] = $this->paid('nagad');
        $this->post(route('commerce.payment.refund', $payment), ['amount' => '50', 'reason' => 'damaged'])->assertSessionHasNoErrors();
        app(ApprovalEngine::class)->approve($this->pending(), $this->signer);
        $refund = OnlineRefund::query()->latest('id')->firstOrFail();
        $this->assertSame(OnlineRefund::AWAITING_REF, $refund->status);

        $this->post(route('commerce.refund.ref', $refund), ['refund_ref' => 'NGP-1'])->assertSessionHasNoErrors();
        $this->post(route('commerce.refund.ref', $refund), ['refund_ref' => 'NGP-1'])->assertSessionHasErrors('refund_ref');
        $this->expectRefused(fn () => app(OnlinePayments::class)->recordRef($refund, 'NGP-1'));

        $this->assertSame(0, bccomp((string) $payment->fresh()?->refunded_amount, '50', 4), '⛔ একই ফেরত দুবার গোনা হলো');
        $this->assertSame(OnlineRefund::DONE, $refund->fresh()?->status);
    }

    /** ⛔ শেষ সইয়ের খবর দুবার এলে গেটওয়েকে একবারই */
    public function test_the_last_signature_heard_twice_sends_one_refund(): void
    {
        $this->aFlow();
        [, $payment] = $this->paid('bkash');
        $calls = 0;
        Http::fake([
            'tokenized.sandbox.bka.sh/*/token/grant' => Http::response(['id_token' => 'T1']),
            'tokenized.sandbox.bka.sh/*/payment/refund' => function () use (&$calls) {
                $calls++;

                return Http::response(['transactionStatus' => 'Completed', 'refundTrxID' => 'RF'.$calls]);
            },
        ]);
        $this->post(route('commerce.payment.refund', $payment), ['amount' => '100', 'reason' => 'damaged'])->assertSessionHasNoErrors();
        $approval = $this->pending();
        app(ApprovalEngine::class)->approve($approval, $this->signer);
        app(OnlinePayments::class)->applySigned($approval->fresh() ?? $approval);

        $this->assertSame(1, $calls, '⛔ একই সইয়ে গেটওয়েতে দুবার ফেরত');
        $this->assertSame(0, bccomp((string) $payment->fresh()?->refunded_amount, '100', 4));
    }

    /** ⛔ সরাসরি ফেরত গেটওয়েতে যাওয়ার আগে জায়গা ধরে — একসাথে আরেকটা পুরো ফেরত গেটওয়েতে পৌঁছায় না */
    public function test_a_direct_refund_holds_its_room_before_the_gateway_is_told(): void
    {
        [, $payment] = $this->paid('bkash');
        $calls = 0;
        $refused = false;
        Http::fake([
            'tokenized.sandbox.bka.sh/*/token/grant' => Http::response(['id_token' => 'T1']),
            'tokenized.sandbox.bka.sh/*/payment/refund' => function () use (&$calls, &$refused, $payment) {
                $calls++;
                if ($calls === 1) {
                    // ⓘ প্রথম ফেরত গেটওয়েতে থাকা অবস্থায় দ্বিতীয় অনুরোধ
                    try {
                        app(OnlinePayments::class)->refund($payment->fresh() ?? $payment, (string) $payment->amount, 'again');
                    } catch (ValidationException) {
                        $refused = true;
                    }
                }

                return Http::response(['transactionStatus' => 'Completed', 'refundTrxID' => 'RD'.$calls]);
            },
        ]);

        $done = app(OnlinePayments::class)->refund($payment, (string) $payment->amount, 'damaged');

        $this->assertTrue($refused, '⛔ প্রথম ফেরত চলাকালে দ্বিতীয়টা জায়গা পেল');
        $this->assertSame(1, $calls, '⛔ গেটওয়েতে দুবার টাকা ফেরত গেল');
        $this->assertSame(OnlineRefund::DONE, $done->status);
        $this->assertSame(0, bccomp((string) $payment->fresh()?->refunded_amount, (string) $payment->amount, 4));
    }

    /** ⭐ অর্ডার আগেই শোধ, তারপর গেটওয়ের টাকা — বসে, কিন্তু বাড়তিটা লেখা আর অর্ডারের পাতায় দেখা যায় */
    public function test_money_after_the_order_was_paid_is_marked_as_extra(): void
    {
        [$order] = $this->paid('bkash');
        $late = $this->started($order, '50.0000', 'P2');
        $this->fakeExecute('P2', $late->tran_id, '50.00');

        $done = app(OnlinePayments::class)->complete($late, ['paymentID' => 'P2', 'status' => 'success']);

        $this->assertSame(PaymentStatus::PAID, $done->status);
        $this->assertSame(0, bccomp((string) $done->overpaid, '50', 4), '⛔ বাড়তি টাকা চুপচাপ বসে গেল');
        $this->get(route('commerce.order.show', $order))->assertOk()->assertSee('data-overpaid', false);
    }

    /** ⓘ গেটওয়ে "হয়েছে" বলল, অঙ্ক মেলেনি — টাকা বসে না, কত এসেছিল লেখা থাকে */
    public function test_a_gateway_amount_that_differs_is_refused_and_written_down(): void
    {
        $this->post(route('commerce.storefront.checkout', $this->shop->public_id), [
            'name' => 'Odd Buyer', 'phone' => '01999-525252', 'fulfilment' => 'pickup', 'pay_mode' => 'prepaid', 'qty' => [$this->tea->id => '1'],
        ])->assertSessionHasNoErrors();
        $order = OnlineOrder::query()->latest('id')->firstOrFail();
        $try = $this->started($order, '170.0000', 'P3');
        $this->fakeExecute('P3', $try->tran_id, '17.00');

        $done = app(OnlinePayments::class)->complete($try, ['paymentID' => 'P3', 'status' => 'success']);

        $this->assertSame(PaymentStatus::FAILED, $done->status);
        $this->assertStringStartsWith('amount_mismatch: 17.00 BDT', (string) $done->failed_reason);
        $this->assertNotSame('paid', $order->fresh()?->payment_state);
    }

    private function started(OnlineOrder $order, string $amount, string $session): OnlinePayment
    {
        return OnlinePayment::query()->create([
            'company_id' => $order->company_id, 'online_order_id' => $order->id, 'gateway' => 'bkash',
            'gateway_id' => PaymentGateway::query()->where('gateway', 'bkash')->value('id'), 'amount' => $amount,
            'currency' => 'BDT', 'status' => PaymentStatus::STARTED, 'tran_id' => 'C'.now()->format('ymd').strtoupper(substr(md5($session), 0, 14)),
            'session_ref' => $session,
        ]);
    }

    private function fakeExecute(string $paymentId, string $tran, string $amount): void
    {
        Http::fake([
            'tokenized.sandbox.bka.sh/*/token/grant' => Http::response(['id_token' => 'T1']),
            'tokenized.sandbox.bka.sh/*/checkout/execute' => Http::response(['transactionStatus' => 'Completed', 'paymentID' => $paymentId,
                'merchantInvoiceNumber' => $tran, 'trxID' => 'TX'.$paymentId, 'amount' => $amount, 'currency' => 'BDT']),
        ]);
    }

    private function expectRefused(callable $call): void
    {
        try {
            $call();
            $this->fail('⛔ দ্বিতীয়বারও চলল');
        } catch (ValidationException) {
            $this->addToAssertionCount(1);
        }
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
