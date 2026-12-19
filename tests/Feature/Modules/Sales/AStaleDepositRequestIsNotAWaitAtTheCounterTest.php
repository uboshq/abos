<?php

declare(strict_types=1);

namespace Tests\Feature\Modules\Sales;

use App\Core\Support\CompanyContext;
use App\Models\Approval;
use App\Models\ApprovalFlow;
use App\Models\ApprovalFlowStep;
use App\Models\Company;
use App\Models\User;
use App\Modules\Accounts\Models\Account;
use App\Modules\Accounts\Models\Voucher;
use App\Modules\Accounts\Services\CashTillService;
use App\Modules\Accounts\Services\StandardChart;
use App\Modules\Accounts\Services\VoucherApproval;
use App\Modules\Accounts\Services\VoucherSigning;
use App\Modules\Customer\Models\Customer;
use App\Modules\Inventory\Models\Product;
use App\Modules\Inventory\Models\Warehouse;
use App\Modules\Sales\Models\SalesInvoice;
use App\Modules\Sales\Services\DirectSaleService;
use App\Modules\Sales\Services\HeldCounterSaleFinisher;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

/**
 * ⭐ কাউন্টারের জমা-ভাউচারের সই-অপেক্ষা ভাউচারের নিজের একমাত্র উত্তর থেকে ([[VoucherApproval::waitingIds()]] / signingOf(); CO, ২০ ডিসেম্বর ২০২৬)।
 *
 * ⛔ আগে কাউন্টার নিজে `pending` গুনত: অনুরোধের পরে ভাউচার বদলালেও (বাসি অনুরোধ) বিলটা "সইয়ের অপেক্ষায়" আটকে থাকত — অথচ বোর্ড ঐ
 * ভাউচারকে খসড়া বলে, আর ঐ সই পড়লেও কাগজ ঢাকত না। ⭐ এখন বোর্ডের পথের হুবহু: বাসি অপেক্ষা নয়; "আবার চেষ্টা" ভাউচারের পোস্টে
 * পুরনোটা তুলে নতুন সই চায়, আর বিলটা আবার টাটকা অনুরোধে অপেক্ষায় বসে।
 */
final class AStaleDepositRequestIsNotAWaitAtTheCounterTest extends TestCase
{
    use RefreshDatabase;

    private User $maker;

    private User $signer;

    private Company $company;

    private Customer $customer;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DemoSeeder::class);

        $this->company = Company::query()->where('code', 'TDEPOT')->firstOrFail();
        $this->maker = User::query()->where('email', 'owner@abos.test')->firstOrFail();
        CompanyContext::set($this->company->id, $this->company->defaultBranch()?->id);
        $this->actingAs($this->maker);

        app(StandardChart::class)->install();
        app(CashTillService::class)->ensurePrimaryTill();

        $this->customer = Customer::query()->where('name_en', 'Rahim Traders')->firstOrFail();
        $this->customer->forceFill(['credit_limit' => '1000000000'])->save();

        $this->signer = User::query()->create([
            'name' => 'Deposit Signer', 'email' => 'deposit-signer-'.uniqid().'@abos.test',
            'password' => Hash::make('secret-secret'), 'is_active' => true,
        ]);
        $this->signer->companies()->attach($this->company->id, ['is_active' => true]);

        $flow = ApprovalFlow::query()->create([
            'company_id' => $this->company->id, 'module' => VoucherApproval::MODULE, 'action' => VoucherApproval::COUNTER_DEPOSIT,
            'document_type' => '', 'threshold_amount' => null, 'is_active' => true,
        ]);
        ApprovalFlowStep::query()->create(['approval_flow_id' => $flow->id, 'level' => 1, 'approver_type' => 'user', 'approver_id' => $this->signer->id]);
    }

    public function test_a_fresh_deposit_request_holds_the_sale_as_before(): void
    {
        [$invoice, $voucher] = $this->heldSale();

        $this->assertSame(VoucherSigning::AWAITING, app(VoucherApproval::class)->waitFor($voucher), 'বোর্ড বলছে না যে ভাউচারটা অপেক্ষায়।');
        $this->assertTrue(DirectSaleService::awaitingApproval()->whereKey($invoice->id)->exists(), '⛔ টাটকা অনুরোধে বিলটা অপেক্ষার ভাগে নেই।');
        $this->assertFalse(DirectSaleService::trueDrafts()->whereKey($invoice->id)->exists());
        $this->assertTrue(DirectSaleService::isHeldForSignature($invoice));
        $this->assertCount(1, DirectSaleService::pendingApprovalsOf($invoice), 'অনুমোদনের পাতার ঠিকানার জন্য অনুরোধটা পাওয়া গেল না।');
        $this->assertTrue(collect(app(HeldCounterSaleFinisher::class)->latestApprovals($invoice))
            ->contains(fn (Approval $a) => $a->approvable_type === Voucher::class && $a->status === Approval::PENDING));
    }

    public function test_a_stale_deposit_request_is_a_draft_on_the_counter_as_on_the_board(): void
    {
        [$invoice, $voucher] = $this->heldSale();
        $old = $this->makeStale($voucher);

        // ⭐ বোর্ডের কথা — আর কাউন্টার ঠিক একই কথা বলে
        $this->assertSame(VoucherSigning::STALE, app(VoucherApproval::class)->waitFor($voucher), 'দৃশ্যটাই বানানো যায়নি — অনুরোধটা বাসি হয়নি।');
        $this->assertFalse(DirectSaleService::awaitingApproval()->whereKey($invoice->id)->exists(), '⛔ বাসি অনুরোধে বিলটা এখনো "সইয়ের অপেক্ষায়" — বোর্ড বলে খসড়া।');
        $this->assertTrue(DirectSaleService::trueDrafts()->whereKey($invoice->id)->exists());
        $this->assertFalse(DirectSaleService::isHeldForSignature($invoice));
        $this->assertCount(0, DirectSaleService::pendingApprovalsOf($invoice), '⛔ বাসি অনুরোধ অনুমোদনের পাতার ঠিকানা হয়ে গেল।');
        $this->assertFalse(collect(app(HeldCounterSaleFinisher::class)->latestApprovals($invoice))
            ->contains(fn (Approval $a) => $a->approvable_type === Voucher::class), '⛔ বাসি অনুরোধ শেষ করার হিসাবে অপেক্ষা হয়ে রইল।');

        // ⓘ বিলটা "সই নেই" নয় — শেষ করার চেষ্টা করা যায়, আর তাতেই নতুন সই চাওয়া হয়
        $this->assertTrue(HeldCounterSaleFinisher::signedNotFinished()->whereKey($invoice->id)->exists());
        $this->assertNotSame(HeldCounterSaleFinisher::NOT_HELD, app(HeldCounterSaleFinisher::class)->readiness($invoice)['state'],
            '⛔ কেবল বাসি অনুরোধে "আবার চেষ্টা" কিছুই করবে না।');

        $this->actingAs($this->maker);
        app(HeldCounterSaleFinisher::class)->finish($invoice->fresh(), null, false);

        $this->assertSame('draft', $invoice->fresh()->status, '⛔ বাসি অনুরোধে বিক্রিটা সই ছাড়াই শেষ হয়ে গেল।');
        $this->assertSame(Approval::CANCELLED, $old->fresh()->status, 'পুরনো (বাসি) অনুরোধটা তুলে নেওয়া হয়নি।');
        $this->assertTrue((bool) (((array) $old->fresh()->payload)['stale'] ?? false));
        $this->assertSame(VoucherSigning::AWAITING, app(VoucherApproval::class)->waitFor($voucher->fresh()), 'নতুন সই চাওয়া হয়নি।');
        $this->assertTrue(DirectSaleService::awaitingApproval()->whereKey($invoice->id)->exists(), 'নতুন অনুরোধে বিলটা আবার অপেক্ষার ভাগে বসেনি।');
    }

    public function test_returning_a_stale_sale_to_draft_leaves_no_open_request_behind(): void
    {
        [$invoice, $voucher] = $this->heldSale();
        $old = $this->makeStale($voucher);

        $this->actingAs($this->maker);
        app(HeldCounterSaleFinisher::class)->returnToDraft($invoice->fresh(), $this->maker);

        $this->assertNotNull($invoice->fresh()->counter_draft, 'বিলটা কাউন্টারের খসড়ায় ফেরেনি।');
        $this->assertTrue($voucher->fresh()->isCancelled());
        $this->assertSame(Approval::CANCELLED, $old->fresh()->status, '⛔ বাতিল ভাউচারের খোলা অনুরোধ সইয়ের বাক্সে পড়ে রইল।');
    }

    /** @return array{0: SalesInvoice, 1: Voucher} কাউন্টারের বিক্রি, ব্যাংকের জমা সইয়ের অপেক্ষায় */
    private function heldSale(): array
    {
        $this->actingAs($this->maker);
        $this->post(route('sales.direct.store'), [
            'own_transport' => '1', 'vehicle_no' => 'DHA-GA-11-2233',
            'customer_id' => $this->customer->id,
            'warehouse_id' => Warehouse::query()->where('is_default', true)->firstOrFail()->id,
            'deposits' => [$this->bank('500')],
            'lines' => [['product_id' => Product::query()->orderBy('id')->firstOrFail()->id, 'qty' => '10', 'rate' => '100']],
        ])->assertSessionHasNoErrors();

        $invoice = SalesInvoice::query()->latest('id')->firstOrFail();
        $this->assertSame('draft', $invoice->status, 'দৃশ্যটাই বানানো যায়নি — বিক্রিটা সইয়ের অপেক্ষায় থাকার কথা।');

        $voucher = Voucher::acrossBranches()->where('against_type', SalesInvoice::drillSourceType())->where('against_id', $invoice->id)->firstOrFail();

        return [$invoice, $voucher];
    }

    /** অনুরোধের পরে ভাউচার বদলেছে — অনুরোধের ছাপ আর ভাউচারের এখনকার ছাপ মেলে না */
    private function makeStale(Voucher $voucher): Approval
    {
        $request = Approval::query()->where('approvable_type', Voucher::class)->where('approvable_id', $voucher->id)
            ->orderByDesc('id')->firstOrFail();
        $request->forceFill(['state_hash' => str_repeat('0', 64)])->save();

        return $request;
    }

    /** @return array<string, mixed> */
    private function bank(string $amount): array
    {
        $bank = Account::query()->ofMoneyKind(Account::BANK)->postable()->active()->orderBy('id')->first();

        if ($bank === null) {
            $sibling = Account::query()->ofMoneyKind(Account::CASH)->postable()->orderBy('id')->firstOrFail();
            $bank = $sibling->replicate(['public_id']);
            $bank->forceFill(['code' => 'BANK-AUTO', 'name_en' => 'BANK-AUTO', 'name_bn' => 'BANK-AUTO', 'money_kind' => Account::BANK])->save();
        }

        return ['amount' => $amount, 'account_id' => $bank->id, 'reference' => 'TRX-'.uniqid()];
    }
}
