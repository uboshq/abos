<?php

declare(strict_types=1);

namespace Tests\Feature\Modules\Sales;

use App\Core\Contracts\SetsUpABusinessKind;
use App\Core\Services\SettingsService;
use App\Core\Support\CompanyContext;
use App\Core\Support\DocumentStatus;
use App\Models\AuditTrail;
use App\Models\Company;
use App\Models\Notification;
use App\Models\User;
use App\Modules\Accounts\Models\Account;
use App\Modules\Accounts\Models\Voucher;
use App\Modules\Accounts\Services\StandardChart;
use App\Modules\Customer\Models\Customer;
use App\Modules\Inventory\Models\Product;
use App\Modules\Inventory\Models\Warehouse;
use App\Modules\MasterData\Models\PaymentMethod;
use App\Modules\MasterData\Models\ReasonCode;
use App\Modules\Sales\Models\CounterRefund;
use App\Modules\Sales\Models\SalesInvoice;
use App\Modules\Sales\Services\CounterPins;
use App\Modules\Sales\Services\CounterRefunds;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/**
 * ⭐ টাকা ফেরতের পথ আর অনুমোদন (CO, মালিকের OK ২১ ডিসেম্বর ২০২৬; [[CounterRefunds]])।
 *
 *  · মালিক নিজে, দোকানের ছাড় চালু → সাথে সাথে, অডিটে self_approved।
 *  · কর্মচারী, সীমা ০, পিন নেই → অপেক্ষা, টাকা যায় না; মালিকের ঘণ্টিতে খবর; মালিক ছাড়লে টাকা যায়।
 *  · মালিকের পিন কাউন্টারে → সাথে সাথে; সীমার ভিতরে → নিজেই।
 *  · দুই পথে শোধ: না বাছলে আগে নগদ; বাছলে সেই পথে, পথের টাকার বেশি নয়।
 *  · গ্রাহকের জমায় রাখা → টাকা যায় না; সাধারণ ক্রেতা পারেন না। জমা নগদে → জমার বেশি নয়, কারণ লাগে।
 *  · দোকানের ধরন ছাড় চালু করে, ডিপো করে না। দিন বন্ধের তালিকায় আজকের ফেরত।
 *
 * ভাঙার উপায়: [[CounterRefunds::decide()]] সবসময় ছাড়লে দ্বিতীয়টা লাল; [[CounterRefunds::split()]] নগদ আগে না নিলে পঞ্চমটা লাল।
 */
final class TheMoneyGoesBackTheWayItCameTest extends TestCase
{
    use RefreshDatabase;

    private Company $company;

    private User $owner;

    private User $cashier;

    private Warehouse $warehouse;

    private Product $product;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DemoSeeder::class);

        $this->company = Company::query()->where('code', 'TDEPOT')->firstOrFail();
        CompanyContext::set($this->company->id, $this->company->defaultBranch()?->id);

        $this->owner = User::query()->where('email', 'owner@abos.test')->firstOrFail();
        $this->cashier = User::factory()->create(['is_active' => true, 'current_company_id' => $this->company->id,
            'current_branch_id' => $this->company->defaultBranch()?->id]);
        $this->cashier->companies()->attach($this->company->id, ['is_active' => true]);
        $this->cashier->givePermissionTo(['sales.pos', 'sales.return.create']);

        $this->warehouse = Warehouse::query()->where('is_default', true)->firstOrFail();
        $this->product = Product::query()->where('name_en', 'Cosmos Biscuit 40gm')->firstOrFail();

        app(SettingsService::class)->set('sales.screen_pos', true);
    }

    public function test_a_shop_owner_refunds_at_once_and_the_audit_says_self_approved(): void
    {
        // ⓘ কিছু না বসিয়ে — ডিফল্টেই চালু: ধরন-না-বাছা কোম্পানিতে মালিক আগের মতো নিজে ফেরত দেন (CO, ২১ ডিসেম্বর ২০২৬)
        $invoice = $this->paidAtTheCounter();
        $payments = $this->payments();

        $this->takeBack($this->owner, $invoice, '1')->assertSessionHasNoErrors();

        $refund = CounterRefund::query()->latest('id')->firstOrFail();
        $this->assertSame(CounterRefund::PAID, $refund->status);
        $this->assertSame(CounterRefund::SELF_APPROVED, $refund->approval);
        $this->assertSame($payments + 1, $this->payments(), '⛔ মালিকের নিজের ফেরতে টাকা যায়নি।');
        $this->assertTrue(AuditTrail::query()->where('auditable_type', CounterRefund::class)->where('auditable_id', $refund->id)
            ->where('action', 'refund_self_approved')->exists(), '⛔ অডিটে "মালিক নিজে" লেখা নেই।');
    }

    public function test_a_cashier_with_no_pin_waits_and_the_money_goes_when_the_owner_allows_it(): void
    {
        $invoice = $this->paidAtTheCounter();
        $payments = $this->payments();

        $this->takeBack($this->cashier, $invoice, '1')->assertSessionHasNoErrors();

        $refund = CounterRefund::query()->latest('id')->firstOrFail();
        $this->assertSame(CounterRefund::WAITING, $refund->status, '⛔ সীমা ০, পিন নেই — তবু টাকা চলে গেছে।');
        $this->assertSame($payments, $this->payments());
        $this->assertTrue(Notification::query()->where('user_id', $this->owner->id)->where('type', 'sales.refund_waiting')->exists(),
            '⛔ মালিকের কাছে অনুরোধের খবর যায়নি।');

        // ⛔ যিনি চাইলেন তিনি নিজে ছাড়তে পারেন না
        $this->expectsNoPayment(fn () => $this->actingAs($this->cashier->fresh())->post(route('sales.refund.approve', $refund)));

        $this->actingAs($this->owner)->post(route('sales.refund.approve', $refund))->assertSessionHasNoErrors();
        $refund->refresh();
        $this->assertSame(CounterRefund::PAID, $refund->status);
        $this->assertSame(CounterRefund::REQUEST, $refund->approval);
        $this->assertSame((int) $this->owner->id, (int) $refund->approved_by);
        $this->assertSame($payments + 1, $this->payments(), '⛔ মালিক ছাড়ার পরেও টাকা যায়নি।');
    }

    public function test_the_owners_pin_at_the_counter_lets_it_go_now(): void
    {
        app(CounterPins::class)->set($this->owner, '4825'); // ⓘ টানা অঙ্ক (৪৩২১) পিনের নিয়মে চলে না
        $invoice = $this->paidAtTheCounter();

        $this->takeBack($this->cashier, $invoice, '1', ['approver_id' => $this->owner->id, 'approver_pin' => '9999'])
            ->assertSessionHasErrors('approver_pin');
        $this->assertSame(0, CounterRefund::query()->count(), '⛔ ভুল পিনেও ফেরত বসেছে।');

        $this->takeBack($this->cashier, $invoice, '1', ['approver_id' => $this->owner->id, 'approver_pin' => '4825'])
            ->assertSessionHasNoErrors();
        $refund = CounterRefund::query()->latest('id')->firstOrFail();
        $this->assertSame(CounterRefund::PAID, $refund->status);
        $this->assertSame(CounterRefund::OWNER_PIN, $refund->approval);
    }

    public function test_within_the_staff_limit_the_cashier_gives_it_alone(): void
    {
        app(SettingsService::class)->set('sales.refund.staff_limit', 1000);
        $invoice = $this->paidAtTheCounter();

        $this->takeBack($this->cashier, $invoice, '1')->assertSessionHasNoErrors();

        $refund = CounterRefund::query()->latest('id')->firstOrFail();
        $this->assertSame(CounterRefund::PAID, $refund->status);
        $this->assertSame(CounterRefund::WITHIN_LIMIT, $refund->approval);
    }

    public function test_a_bill_paid_two_ways_goes_back_cash_first_or_the_way_the_cashier_chose(): void
    {
        app(SettingsService::class)->set('sales.refund.owner_self', true);
        $bank = $this->bankMethod();
        $invoice = $this->paidTwoWays($bank, '700');

        $ways = app(CounterRefunds::class)->waysOf($invoice);
        $this->assertNull($ways[0]['method_id'], '⛔ নগদ পথটা আগে নেই।');

        // না বাছলে আগে নগদ
        $parts = app(CounterRefunds::class)->split($invoice, '100');
        $this->assertSame([null], array_column($parts, 'method_id'));

        // বাছলে সেই পথে — ব্যাংকের খাতে, রেফারেন্সসহ
        $this->takeBack($this->owner, $invoice, '1', ['refund_parts' => [
            ['method_id' => $bank->id, 'amount' => '100', 'reference' => 'RF-1001'],
        ]])->assertSessionHasNoErrors();
        $refund = CounterRefund::query()->latest('id')->firstOrFail();
        $voucher = Voucher::query()->findOrFail(((array) $refund->voucher_ids)[0]);
        $this->assertSame('RF-1001', $voucher->instrument_no);
        $this->assertTrue($voucher->lines()->where('account_id', $bank->account_id)->where('credit', '>', 0)->exists(),
            '⛔ ব্যাংকে আসা টাকা ব্যাংক থেকে ফেরত যায়নি।');

        // ⛔ পথে আসা টাকার বেশি সেই পথে নয়
        $this->takeBack($this->owner, $invoice, '1', ['refund_parts' => [
            ['method_id' => $bank->id, 'amount' => '100', 'reference' => 'RF-2002'],
        ]])->assertSessionHasNoErrors();
        $this->assertSame(0, bccomp(app(CounterRefunds::class)->waysOf($invoice->fresh())[1]['room'], '500', 4));
    }

    public function test_kept_on_the_account_pays_nothing_and_a_walk_in_cannot_keep_it(): void
    {
        $customer = $this->shopper();
        $invoice = $this->paidAtTheCounter(['customer_id' => $customer->id]);
        $payments = $this->payments();

        $this->takeBack($this->owner, $invoice, '1', ['refund_mode' => 'credit'])->assertSessionHasNoErrors();
        $this->assertSame($payments, $this->payments(), '⛔ জমায় রাখার কথা, টাকা চলে গেছে।');
        $this->assertSame(0, CounterRefund::query()->count());
        $this->assertSame(-1, bccomp($customer->fresh()->outstanding(), '0', 4), '⛔ গ্রাহকের নামে জমা বসেনি।');

        $walkin = $this->paidAtTheCounter();
        $this->takeBack($this->owner, $walkin, '1', ['refund_mode' => 'credit'])->assertSessionHasErrors('refund_mode');
    }

    public function test_the_customer_deposit_goes_back_in_cash_no_more_than_it_holds(): void
    {
        app(SettingsService::class)->set('sales.refund.owner_self', true);
        $customer = $this->shopper();
        $invoice = $this->paidAtTheCounter(['customer_id' => $customer->id]);
        $this->takeBack($this->owner, $invoice, '1', ['refund_mode' => 'credit'])->assertSessionHasNoErrors();
        $holds = bcsub('0', $customer->fresh()->outstanding(), 4);

        $this->actingAs($this->owner)->get(route('sales.refund.advance.create', $customer))->assertOk()->assertSee('data-advance-have', false);

        $this->post(route('sales.refund.advance.store', $customer), ['amount' => bcadd($holds, '1', 2), 'reason' => 'চাইলেন'])
            ->assertSessionHasErrors('amount');
        $this->post(route('sales.refund.advance.store', $customer), ['amount' => '50', 'reason' => ''])
            ->assertSessionHasErrors('reason');

        $payments = $this->payments();
        $this->post(route('sales.refund.advance.store', $customer), ['amount' => '50', 'reason' => 'গ্রাহক নগদ চাইলেন'])
            ->assertSessionHasNoErrors();
        $this->assertSame($payments + 1, $this->payments());
        $this->assertSame(0, bccomp(bcsub('0', $customer->fresh()->outstanding(), 4), bcsub($holds, '50', 4), 4), '⛔ জমা ৫০ কমেনি।');
    }

    public function test_a_shop_kind_turns_the_owners_own_refund_on_and_a_depot_kind_leaves_it_off(): void
    {
        $this->actingAs($this->owner);
        $kinds = app(SetsUpABusinessKind::class);

        // ⓘ ডিফল্ট চালু — দোকানে বদলের কিছু নেই (বা চালুতেই বসে); ডিপো বন্ধ করে
        $this->assertTrue((bool) ($kinds->preview($this->company, 'mobile')['settings']['sales.refund.owner_self']['to'] ?? true),
            '⛔ দোকানে মালিকের নিজের ফেরতে ছাড় বন্ধ হয়ে গেছে।');
        $this->assertSame(['from' => true, 'to' => false], $kinds->preview($this->company, 'distributor')['settings']['sales.refund.owner_self'] ?? null,
            '⛔ ডিপোর ধরন মালিকের ছাড় বন্ধ করেনি।');

        // ⓘ ডিপো বসলে মালিকের নিজের ফেরতও দুই জনের নিয়মে — অপেক্ষায় যায়
        $kinds->apply($this->company, 'distributor', $this->owner);
        CompanyContext::set($this->company->id, $this->company->defaultBranch()?->id);
        $this->takeBack($this->owner, $this->paidAtTheCounter(), '1')->assertSessionHasNoErrors();
        $this->assertSame(CounterRefund::WAITING, CounterRefund::query()->latest('id')->firstOrFail()->status, '⛔ ডিপোতে মালিকের নিজের ফেরত সাথে সাথে চলে গেছে।');
    }

    public function test_the_day_close_list_shows_todays_refunds(): void
    {
        app(SettingsService::class)->set('sales.refund.owner_self', true);
        $this->takeBack($this->owner, $this->paidAtTheCounter(), '1')->assertSessionHasNoErrors();

        $rows = app(CounterRefunds::class)->onDay(now()->toDateString());
        $this->assertCount(1, $rows);

        $html = view('sales::refund.partials.day-list', ['refundsToday' => $rows])->render();
        $this->assertStringContainsString('data-day-refunds', $html);
        $this->assertStringContainsString((string) $this->owner->name, $html);
    }

    // ── যন্ত্রপাতি ──────────────────────────────────────────────────────

    /** নতুন নামের গ্রাহক — আগের কোনো পাওনা নেই, তাই জমাটা পরিষ্কার মাপা যায় */
    private function shopper(): Customer
    {
        return Customer::query()->create([
            'company_id' => $this->company->id, 'branch_id' => $this->company->defaultBranch()?->id,
            'code' => 'RFND-1', 'name_en' => 'Refund Shopper', 'name_bn' => 'ফেরত ক্রেতা', 'is_active' => true,
        ]);
    }

    private function payments(): int
    {
        return Voucher::query()->where('type', Voucher::PAYMENT)->count();
    }

    private function expectsNoPayment(\Closure $act): void
    {
        $before = $this->payments();
        $act();
        $this->assertSame($before, $this->payments(), '⛔ যিনি চাইলেন তিনিই নিজের অনুরোধ ছেড়ে দিলেন।');
    }

    /** কাউন্টারে ২ × ১৫০, পুরো বিল নগদে */
    private function paidAtTheCounter(array $more = []): SalesInvoice
    {
        $this->actingAs($this->owner)->post(route('sales.pos.checkout'), [
            'warehouse_id' => $this->warehouse->id,
            'lines' => [['product_id' => $this->product->id, 'qty' => '2', 'rate' => '150']],
            'paid' => '300',
            ...$more,
        ])->assertSessionHasNoErrors();

        return SalesInvoice::query()->latest('id')->firstOrFail();
    }

    /** ১০ × ১০০ — ব্যাংকে ৭০০, বাকিটা নগদে */
    private function paidTwoWays(PaymentMethod $bank, string $inBank): SalesInvoice
    {
        $this->actingAs($this->owner)->post(route('sales.pos.checkout'), [
            'warehouse_id' => $this->warehouse->id,
            'lines' => [['product_id' => $this->product->id, 'qty' => '10', 'rate' => '100']],
            'paid' => '1000',
            'payments' => [
                ['payment_method_id' => null, 'amount' => bcsub('1000', $inBank, 2)],
                ['payment_method_id' => (string) $bank->id, 'amount' => $inBank, 'reference' => 'TXN84213'],
            ],
        ])->assertSessionHasNoErrors();

        return SalesInvoice::query()->latest('id')->firstOrFail();
    }

    private function bankMethod(): PaymentMethod
    {
        $account = Account::query()->create([
            'company_id' => $this->company->id, 'code' => '1102-RFND', 'name_en' => 'Refund Bank', 'name_bn' => 'Refund Bank',
            'parent_id' => StandardChart::find(StandardChart::BANK)->id, 'type' => Account::ASSET, 'nature' => Account::DEBIT,
            'money_kind' => Account::BANK, 'is_active' => true, 'status' => DocumentStatus::CONFIRMED,
        ]);

        return PaymentMethod::query()->create([
            'company_id' => $this->company->id, 'code' => 'RFNDBANK', 'name_en' => 'Refund Bank', 'name_bn' => 'Refund Bank',
            'kind' => 'bank', 'account_id' => $account->id, 'needs_reference' => true, 'is_active' => true,
        ]);
    }

    /** @param  array<string, mixed>  $more */
    private function takeBack(User $who, SalesInvoice $invoice, string $qty, array $more = []): TestResponse
    {
        return $this->actingAs($who->fresh())->post(route('sales.pos.return'), [
            'document_no' => $invoice->document_no,
            'warehouse_id' => $this->warehouse->id,
            'reason_code_id' => ReasonCode::query()->inContext(ReasonCode::SALES_RETURN)->where('code', 'DAMAGE')->value('id'),
            'refund_mode' => 'way',
            'lines' => [['product_id' => $this->product->id, 'qty' => $qty, 'sales_invoice_line_id' => $invoice->lines()->value('id')]],
            ...$more,
        ]);
    }
}
