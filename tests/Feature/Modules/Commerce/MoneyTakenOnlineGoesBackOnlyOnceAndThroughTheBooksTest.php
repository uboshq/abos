<?php

declare(strict_types=1);

namespace Tests\Feature\Modules\Commerce;

use App\Core\Services\SettingsService;
use App\Core\Support\CompanyContext;
use App\Models\Branch;
use App\Models\Company;
use App\Models\User;
use App\Modules\Accounts\Models\Voucher;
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
use Illuminate\Http\Client\Factory;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;
use Tests\Concerns\HasABankLeaf;
use Tests\TestCase;

/**
 * ⭐ D3-২ (17 Dec 2026): অনলাইনে নেওয়া টাকার ফেরত — পাওয়ার বেশি নয়; গেটওয়ে নিজে না পারলে (নগদ) পোর্টালের নম্বর ছাড়া কিছুই নয়;
 *    হিসাব চালু থাকলে পরিশোধ ভাউচার রসিদের উল্টো খাতে (clearing ক্রেডিট, পাওনা ডেবিট); আলাদা চাবি `commerce.payment.refund`।
 */
final class MoneyTakenOnlineGoesBackOnlyOnceAndThroughTheBooksTest extends TestCase
{
    use HasABankLeaf;
    use RefreshDatabase;

    private Storefront $shop;

    private Product $tea;

    private PaymentMethod $method;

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
        $list = PriceList::query()->create(['code' => 'TWEB7', 'name_en' => 'Web', 'is_active' => true]);
        PriceListItem::query()->create(['price_list_id' => $list->id, 'product_id' => $this->tea->id, 'price' => '170', 'valid_from' => now()->subDay()->toDateString()]);
        $this->shop = Storefront::query()->create(['code' => 'WEBR', 'name_en' => 'Web Refund', 'branch_id' => $branch->id, 'price_list_id' => $list->id,
            'status' => StorefrontStatus::LIVE, 'default_locale' => 'bn', 'currency' => 'BDT']);
        $this->shop->warehouses()->create(['company_id' => $company->id, 'warehouse_id' => $warehouse->id]);
        StorefrontProduct::query()->create(['storefront_id' => $this->shop->id, 'product_id' => $this->tea->id, 'published' => true]);

        $bank = $this->aBankLeaf();
        $this->method = PaymentMethod::query()->create(['code' => 'WEBRF', 'name_en' => 'Web wallet', 'kind' => 'mfs', 'account_id' => $bank->id, 'is_active' => true]);

        PaymentGateway::query()->create(['gateway' => 'bkash', 'payment_method_id' => $this->method->id, 'sandbox' => true, 'is_active' => true,
            'credentials' => ['username' => 'u', 'password' => 'p', 'app_key' => 'k', 'app_secret' => 's']]);
        PaymentGateway::query()->create(['gateway' => 'nagad', 'payment_method_id' => $this->method->id, 'sandbox' => true, 'is_active' => true,
            'credentials' => ['merchant_id' => 'm', 'merchant_private_key' => 'x', 'nagad_public_key' => 'y']]);

        $this->actingAs(User::query()->where('email', 'owner@abos.test')->firstOrFail());
    }

    public function test_bkash_refunds_part_then_the_rest_and_each_goes_through_the_books(): void
    {
        [$order, $payment] = $this->paid('bkash');
        $receipt = Voucher::query()->findOrFail($payment->receipt_voucher_id);
        $total = (string) $payment->amount;
        $half = bcdiv($total, '2', 2);
        $calls = 0;

        Http::fake([
            'tokenized.sandbox.bka.sh/*/token/grant' => Http::response(['id_token' => 'T1']),
            'tokenized.sandbox.bka.sh/*/payment/refund' => function () use (&$calls) {
                $calls++;

                return Http::response(['transactionStatus' => 'Completed', 'refundTrxID' => 'RF'.$calls]);
            },
        ]);

        // ⛔ পাওয়ার বেশি নয় — গেটওয়েকে জিজ্ঞেসও করা হয় না
        $this->post(route('commerce.payment.refund', $payment), ['amount' => bcadd($total, '1', 2), 'reason' => 'too much'])->assertSessionHasErrors('amount');
        $this->assertSame(0, $calls);

        $this->post(route('commerce.payment.refund', $payment), ['amount' => $half, 'reason' => 'one broken'])->assertSessionHasNoErrors();
        $this->assertSame(PaymentStatus::PAID, $payment->fresh()?->status);
        $this->assertSame('unpaid', $order->fresh()?->payment_state);

        $refund = OnlineRefund::query()->latest('id')->firstOrFail();
        $this->assertTrue($refund->by_gateway);
        $this->assertSame('RF1', $refund->ref);
        $voucher = Voucher::query()->with('lines')->findOrFail($refund->voucher_id);
        $clearing = (int) $receipt->lines->first(fn ($l) => bccomp((string) $l->debit, '0', 4) > 0)?->account_id;
        $this->assertSame(Voucher::PAYMENT, $voucher->type);
        $this->assertSame(0, bccomp((string) $voucher->lines->firstWhere('account_id', $clearing)?->credit, $half, 2), 'ফেরত রসিদের খাত থেকে বেরোল না');

        $this->post(route('commerce.payment.refund', $payment), ['amount' => bcsub($total, $half, 2), 'reason' => 'rest'])->assertSessionHasNoErrors();
        $this->assertSame(PaymentStatus::REFUNDED, $payment->fresh()?->status);
        $this->assertSame('refunded', $order->fresh()?->payment_state);
        $this->assertSame(2, OnlineRefund::query()->whereNotNull('voucher_id')->count());

        // ⛔ পুরো ফেরতের পরে আর নয়
        $this->post(route('commerce.payment.refund', $payment), ['amount' => '1', 'reason' => 'again'])->assertSessionHasErrors('amount');
        $this->assertSame(2, $calls);
    }

    public function test_nagad_needs_the_portal_number_and_writes_nothing_without_it(): void
    {
        [, $payment] = $this->paid('nagad');

        $this->post(route('commerce.payment.refund', $payment), ['amount' => '10', 'reason' => 'late'])->assertSessionHasErrors('refund_ref');
        /*
         * ⓘ "কিছুই লেখা নয়" মানে খাতায় কিছু নয়, টাকা বেরোয় না — ফেরত গেটওয়েতে যাওয়ার আগে "পাঠানো হচ্ছে" সারিতে জায়গা ধরে
         *   (CO-র টাকা-২ রিভিউ ৪: একসাথে দুটো ফেরত দুবার যায় না), নম্বর না থাকলে সারিটা REJECTED হয়ে চিহ্ন হিসেবে থাকে (rt22b)
         */
        $this->assertSame(0, OnlineRefund::query()->where('status', '!=', OnlineRefund::REJECTED)->count());
        $this->assertSame(0, OnlineRefund::query()->whereNotNull('voucher_id')->count());
        $this->assertSame(0, bccomp('0', (string) $payment->fresh()?->refunded_amount, 4));

        $this->post(route('commerce.payment.refund', $payment), ['amount' => '10', 'reason' => 'late', 'refund_ref' => 'NGR-55'])->assertSessionHasNoErrors();
        $refund = OnlineRefund::query()->where('status', '!=', OnlineRefund::REJECTED)->sole();
        $this->assertFalse($refund->by_gateway);
        $this->assertSame('NGR-55', $refund->ref);
        $this->assertNotNull($refund->voucher_id);
    }

    public function test_handling_orders_is_not_the_key_to_give_money_back(): void
    {
        [, $payment] = $this->paid('nagad');
        $company = (int) CompanyContext::id();
        $staff = User::factory()->create(['is_active' => true, 'current_company_id' => $company]);
        $staff->companies()->attach($company, ['is_active' => true]);
        CompanyContext::forCompany($company, fn () => $staff->givePermissionTo([
            Permission::findOrCreate('commerce.view', 'web'), Permission::findOrCreate('commerce.order.manage', 'web')]));
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        $this->actingAs($staff->fresh())->post(route('commerce.payment.refund', $payment), ['amount' => '10', 'reason' => 'x', 'refund_ref' => 'R'])->assertForbidden();
        $this->assertSame(0, OnlineRefund::query()->count());
    }

    /** ⭐ মিলানো: গেটওয়ের রিপোর্ট পেস্ট → মেলে → এক settlement কাগজ (কাউন্টারের কার্ডের একই ইঞ্জিন) */
    public function test_the_gateway_report_is_matched_and_raised_as_one_settlement_paper(): void
    {
        [, $payment] = $this->paid('bkash');
        $amount = \App\Core\Support\Money::round($payment->amount, 2);

        $this->get(route('commerce.payment.index'))->assertOk()->assertSee('G-bkash');

        $this->post(route('commerce.payment.compare'), [
            'payment_method_id' => $this->method->id,
            'report' => "trxID,amount\nG-bkash,{$amount}\nSTRANGER,5.00",
        ])->assertOk()->assertSee(__('commerce::payment.matched', ['n' => 1]))->assertSee(__('commerce::payment.gateway_only', ['n' => 1]));

        // ⓘ ব্যাংক/বিকাশে টাকা গেলে লেনদেন নম্বর লাগে (হিসাবের নিয়ম, অক্টোবর ২০২৬; ফর্মে bank_reference) — আগে পরীক্ষা পাঠাত না (rt22b)
        $this->post(route('commerce.payment.submit'), [
            'payment_method_id' => $this->method->id, 'receipts' => [$payment->receipt_voucher_id], 'fee' => '1.50', 'bank_date' => today()->toDateString(), 'bank_reference' => 'GWSET1501',
        ])->assertSessionHasNoErrors()->assertRedirect(route('commerce.payment.index'));

        $doc = CardSettlement::query()->with('lines')->firstOrFail();
        $this->assertSame((int) $payment->receipt_voucher_id, (int) $doc->lines->first()?->receipt_id);
        $this->assertSame(0, bccomp((string) $doc->fee, '1.5', 2));
    }

    /** ⛔ গেটওয়ে ফেরত নিয়ে চুপ — "হয়নি" নয়: আবার চাপলে দ্বিতীয় ফেরত যায় না, পোর্টালের নম্বরে শেষ হয় */
    public function test_a_lost_refund_answer_is_not_a_no_and_cannot_pay_back_twice(): void
    {
        foreach ([Http::response('', 504), Http::response(['message' => 'Internal error'], 500), Http::response(['statusCode' => '9999', 'statusMessage' => 'System Error'])] as $i => $silence) {
            [$order, $payment] = $this->paid('bkash');
            $calls = 0;
            Http::swap(new Factory);
            Http::fake([
                'tokenized.sandbox.bka.sh/*/token/grant' => Http::response(['id_token' => 'T1']),
                'tokenized.sandbox.bka.sh/*/payment/refund' => function () use (&$calls, $silence) {
                    $calls++;

                    return $silence;
                },
            ]);

            $this->post(route('commerce.payment.refund', $payment), ['amount' => (string) $payment->amount, 'reason' => 'broken'])->assertSessionHasNoErrors();
            $refund = OnlineRefund::query()->latest('id')->firstOrFail();
            $this->assertSame(OnlineRefund::AWAITING_REF, $refund->status, 'case '.$i);
            $this->assertNull($refund->voucher_id);
            $this->get(route('commerce.order.show', $order))->assertOk()->assertSee($refund->waitingWords());
            $this->assertStringContainsString(__('commerce::payment.refund_unsure', ['amount' => \App\Core\Support\Money::format((string) $refund->amount, 2)]), $refund->waitingWords());

            $this->post(route('commerce.payment.refund', $payment), ['amount' => (string) $payment->amount, 'reason' => 'again'])->assertSessionHasErrors('amount');
            $this->assertSame(1, $calls, 'the gateway was told twice');

            $this->post(route('commerce.refund.ref', $refund), ['refund_ref' => 'PORTAL-'.$i])->assertSessionHasNoErrors();
            $this->assertSame(OnlineRefund::DONE, $refund->fresh()?->status);
            $this->assertNull($refund->fresh()?->books_note);
            $this->assertNotNull($refund->fresh()?->voucher_id);
            $payment->fresh()?->update(['gateway_ref' => 'OLD-'.$i, 'tran_id' => 'OLD'.$i]);
        }
    }

    public function test_a_clear_no_from_the_gateway_still_leaves_the_money_free_to_refund(): void
    {
        [, $payment] = $this->paid('bkash');
        Http::fake([
            'tokenized.sandbox.bka.sh/*/token/grant' => Http::response(['id_token' => 'T1']),
            'tokenized.sandbox.bka.sh/*/payment/refund' => Http::response(['statusCode' => '2023', 'statusMessage' => 'Insufficient Balance']),
        ]);
        $this->post(route('commerce.payment.refund', $payment), ['amount' => '10', 'reason' => 'x'])->assertSessionHasErrors('refund_ref');
        $this->assertSame(OnlineRefund::REJECTED, OnlineRefund::query()->sole()->status);
    }

    /** ⛔ পোর্টালের নম্বর দেওয়া মানে টাকা সেখানেই গেছে */
    public function test_with_a_portal_number_the_gateway_is_not_asked_to_refund_again(): void
    {
        [, $payment] = $this->paid('bkash');
        Http::fake();
        $this->post(route('commerce.payment.refund', $payment), ['amount' => '10', 'reason' => 'x', 'refund_ref' => 'BKP-1'])->assertSessionHasNoErrors();
        Http::assertNothingSent();
        $refund = OnlineRefund::query()->sole();
        $this->assertFalse($refund->by_gateway);
        $this->assertSame('BKP-1', $refund->ref);
    }

    /** ⓘ পাঠানোর মাঝপথে সার্ভার থামলে টাকার জায়গা চিরকাল আটকে থাকত */
    public function test_a_refund_that_stopped_half_way_can_be_finished_with_the_portal_number(): void
    {
        [, $payment] = $this->paid('bkash');
        $row = OnlineRefund::query()->create(['company_id' => $payment->company_id, 'online_payment_id' => $payment->id, 'amount' => '10',
            'by_gateway' => false, 'reason' => 'x', 'status' => OnlineRefund::SENDING]);
        $this->post(route('commerce.refund.ref', $row), ['refund_ref' => 'P-1'])->assertSessionHasErrors('refund_ref');
        $this->travel(OnlineRefund::STUCK_MINUTES + 1)->minutes();
        $this->post(route('commerce.refund.ref', $row), ['refund_ref' => 'P-1'])->assertSessionHasNoErrors();
        $this->assertSame(OnlineRefund::DONE, $row->fresh()?->status);
    }

    /** @return array{0: OnlineOrder, 1: OnlinePayment} */
    private function paid(string $gateway): array
    {
        $this->post(route('commerce.storefront.checkout', $this->shop->public_id), [
            'name' => 'Refund Buyer', 'phone' => '01999-424242', 'fulfilment' => 'pickup', 'pay_mode' => 'prepaid', 'qty' => [$this->tea->id => '2'],
        ])->assertSessionHasNoErrors();
        $order = OnlineOrder::query()->with('salesOrder')->latest('id')->firstOrFail();

        $payment = OnlinePayment::query()->create([
            'company_id' => $order->company_id, 'online_order_id' => $order->id, 'gateway' => $gateway,
            'gateway_id' => PaymentGateway::query()->where('gateway', $gateway)->value('id'), 'amount' => (string) $order->salesOrder?->total,
            'currency' => 'BDT', 'status' => PaymentStatus::PAID, 'tran_id' => 'C'.now()->format('ymd').strtoupper(substr(md5($gateway), 0, 14)),
            'session_ref' => 'S1', 'gateway_ref' => 'G-'.$gateway, 'paid_at' => now(),
        ]);
        $order->update(['payment_state' => 'paid']);

        $this->assertNotNull(app(OnlinePayments::class)->book($payment), 'পাওয়া টাকা খাতায় উঠল না');

        return [$order->fresh(), $payment->fresh()];
    }
}
