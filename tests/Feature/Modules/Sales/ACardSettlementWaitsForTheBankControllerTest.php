<?php

declare(strict_types=1);

namespace Tests\Feature\Modules\Sales;

use App\Core\Engines\Approval\ApprovalEngine;
use App\Core\Services\PermissionSyncer;
use App\Core\Services\SettingsService;
use App\Core\Support\CompanyContext;
use App\Core\Support\DocumentStatus;
use App\Models\Approval;
use App\Models\ApprovalFlow;
use App\Models\ApprovalFlowStep;
use App\Models\Company;
use App\Models\User;
use App\Modules\Accounts\Models\Account;
use App\Modules\Accounts\Models\Voucher;
use App\Modules\Accounts\Services\CashTillService;
use App\Modules\Accounts\Services\StandardChart;
use App\Modules\Inventory\Models\Product;
use App\Modules\Inventory\Models\Warehouse;
use App\Modules\MasterData\Models\PaymentMethod;
use App\Modules\Sales\Models\CardSettlement;
use App\Modules\Sales\Services\CardSettlements;
use App\Modules\Sales\Services\PosService;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

/**
 * ⭐ কার্ড ও MFS-এর টাকা clearing থেকে ব্যাংকে — settlement কাগজ (CST), ব্যাংক-নিয়ন্ত্রকের সইয়ে (মালিকের বিকল্প খ, 13 Dec 2026;
 *   [[CardSettlements]])।
 *
 * দাবি:
 * - কাগজ তুললে খাতায় কিছু নড়ে না; শেষ সইয়ে: Dr ব্যাংক নিট + Dr ৫২১০ ফি / Cr clearing মোট — clearing শূন্য, ব্যাংকে নিট।
 * - MFS-এর ফি ৫২১১-এ।
 * - "না" পড়লে খাতায় কিছু নয়, আর রসিদগুলো আবার মুক্ত — নতুন কাগজে যায়।
 * - সইয়ের ছক বন্ধ থাকলে পাঠালেই বসে (নিজে থেকে অনুমোদন নয় — ছক বন্ধের নিয়ম)।
 * - একটা রসিদ দুই চলতি কাগজে নয়; ফি মোটের সমান বা বেশি, ব্যাংকের তারিখ বিক্রির আগে, নগদের পদ্ধতি — কাগজই ওঠে না।
 */
final class ACardSettlementWaitsForTheBankControllerTest extends TestCase
{
    use RefreshDatabase;

    private Company $company;

    private User $owner;

    private User $controller;

    private Warehouse $warehouse;

    private Product $product;

    private Account $bank;

    private Account $wallet;

    private PaymentMethod $card;

    private PaymentMethod $bkash;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DemoSeeder::class);

        $this->company = Company::query()->where('code', 'TDEPOT')->firstOrFail();
        CompanyContext::set($this->company->id, $this->company->defaultBranch()?->id);
        $this->owner = User::query()->where('email', 'owner@abos.test')->firstOrFail();
        $this->actingAs($this->owner);

        // ⓘ ব্যাংক-নিয়ন্ত্রক আলাদা মানুষ — নিজের কাগজে নিজে সই নয়
        $this->controller = User::create(['name' => 'Bank Controller', 'email' => 'bank-controller@abos.test', 'password' => 'x']);
        $this->controller->companies()->attach($this->company->id, ['is_active' => true]);
        CompanyContext::forCompany((int) $this->company->id, fn () => $this->controller->assignRole(
            Role::findOrCreate(PermissionSyncer::SUPER_ADMIN_ROLE, 'web')));
        $this->controller->unsetRelation('roles');

        app(StandardChart::class)->install();
        app(CashTillService::class)->ensurePrimaryTill();
        app(SettingsService::class)->set('sales.screen_pos', true);

        $this->warehouse = Warehouse::query()->where('is_default', true)->firstOrFail();
        $this->product = Product::query()->firstOrFail();

        $this->bank = $this->moneyAccount('1102-STLB', 'City Bank Card Account', StandardChart::BANK, Account::BANK);
        $this->wallet = $this->moneyAccount('1105-STLW', 'bKash Merchant Wallet', StandardChart::MOBILE_MONEY, Account::MFS);
        $this->card = $this->method('CARDST', 'City Bank card machine', 'card', $this->bank);
        $this->bkash = $this->method('BKST', 'bKash', 'mfs', $this->wallet);
    }

    protected function tearDown(): void
    {
        CompanyContext::clear();
        parent::tearDown();
    }

    public function test_nothing_moves_until_the_last_signature_then_net_to_bank_and_fee_to_charges(): void
    {
        $this->aFlow();
        $this->sell($this->card, '1000', 'APR-1');
        $this->sell($this->card, '500', 'APR-2');
        $charges = StandardChart::find(StandardChart::BANK_CHARGES);
        $chargesBefore = $charges->fresh()->balanceOn();

        $doc = $this->settle($this->card, '22.50');

        $this->assertSame(CardSettlement::PENDING, $doc->status);
        $this->assertNotNull($doc->approval_id, '⛔ অনুমোদনের অনুরোধ ওঠেনি।');
        $this->assertStringStartsWith('CST', (string) $doc->document_no);
        $this->assertSame(0, bccomp((string) $doc->gross, '1500', 4));
        $this->assertSame(0, bccomp((string) $doc->net, '1477.5', 4));
        $this->assertSame(0, bccomp($this->bank->fresh()->balanceOn(), '0', 4), '⛔ সইয়ের আগেই ব্যাংকে টাকা।');
        $this->assertSame(0, bccomp($this->clearing($this->card)->balanceOn(), '1500', 4));
        $sheet = $doc->signingSheet();
        $this->assertCount(2, $sheet['rows'], '⛔ সইদাতা সব রসিদ দেখেন না।');
        // ⭐ স্বাক্ষরের পাতা প্রতিটা কলাম array হিসেবে পড়ে — সরল লেখার কলাম দিলে পাতাটাই ৫০০ (pcc L5, 13 Dec 2026)
        $keys = array_column($sheet['columns'], 'key');
        $this->assertCount(count($sheet['columns']), $keys, '⛔ কোনো কলামের key নেই।');
        foreach ($sheet['rows'] as $row) {
            $this->assertSame([], array_values(array_diff(array_keys($row), $keys)), '⛔ সারির ঘর কলামের key-তে নেই।');
        }
        $this->actingAs($this->controller)->get(route('approval.inbox.show', $this->pending()->id))
            ->assertOk()->assertSee('APR-1')->assertSee('APR-2');

        app(ApprovalEngine::class)->approve($this->pending(), $this->controller);

        $doc->refresh();
        $this->assertSame(CardSettlement::POSTED, $doc->status);
        $this->assertNotNull($doc->voucher_id);
        $voucher = Voucher::query()->findOrFail($doc->voucher_id);
        $this->assertSame(Voucher::CONTRA, $voucher->type);
        $this->assertSame(DocumentStatus::CONFIRMED, $voucher->status);
        $this->assertSame(0, bccomp($this->bank->fresh()->balanceOn(), '1477.5', 4), '⛔ ব্যাংকে নিট নামেনি।');
        $this->assertSame(0, bccomp(bcsub($charges->fresh()->balanceOn(), $chargesBefore, 4), '22.5', 4), '⛔ ফি ৫২১০-এ বসেনি।');
        $this->assertSame(0, bccomp($this->clearing($this->card)->balanceOn(), '0', 4), '⛔ clearing শূন্য হয়নি।');
        $this->assertCount(0, app(CardSettlements::class)->waitingReceipts($this->card), '⛔ বসা রসিদ এখনো অপেক্ষার তালিকায়।');
        $this->assertTrue(Approval::query()->findOrFail($doc->approval_id)->isUsed(), 'সই একবার খাটার ছাপ নেই।');
    }

    public function test_an_mfs_fee_goes_to_the_mfs_charges(): void
    {
        $this->assertFalse(app(ApprovalEngine::class)->requires('sales', 'card_settlement', null, 'CardSettlement'), 'ডেমোতে ছক চালু — দাবিটা অন্য কিছু মাপছে।');
        $this->sell($this->bkash, '2000', 'TRX-9');
        $charges = StandardChart::find(StandardChart::MFS_CHARGES);
        $before = $charges->fresh()->balanceOn();

        $doc = $this->settle($this->bkash, '30');

        $this->assertSame(CardSettlement::POSTED, $doc->status, '⛔ ছক বন্ধ, তবু পাঠানোর মুহূর্তে বসেনি।');
        $this->assertNull($doc->approval_id);
        $this->assertSame(0, bccomp($this->wallet->fresh()->balanceOn(), '1970', 4));
        $this->assertSame(0, bccomp(bcsub($charges->fresh()->balanceOn(), $before, 4), '30', 4), '⛔ MFS-এর ফি ৫২১১-এ বসেনি।');
    }

    public function test_a_no_moves_nothing_and_frees_the_receipts(): void
    {
        $this->aFlow();
        $this->sell($this->card, '800', 'APR-7');
        $doc = $this->settle($this->card, '0');

        $this->assertCount(0, app(CardSettlements::class)->waitingReceipts($this->card), '⛔ চলতি কাগজের রসিদ আবার অপেক্ষার তালিকায়।');

        app(ApprovalEngine::class)->reject($this->pending(), $this->controller, 'bank line not found');

        $this->assertSame(CardSettlement::REJECTED, $doc->fresh()->status);
        $this->assertNull($doc->fresh()->voucher_id);
        $this->assertSame(0, bccomp($this->bank->fresh()->balanceOn(), '0', 4));
        $this->assertSame(0, bccomp($this->clearing($this->card)->balanceOn(), '800', 4));
        $this->assertCount(1, app(CardSettlements::class)->waitingReceipts($this->card), '⛔ "না"-র পরে রসিদ মুক্ত হয়নি।');

        $again = $this->settle($this->card, '0');
        $this->assertSame(CardSettlement::PENDING, $again->status);
    }

    public function test_a_bad_paper_is_never_raised(): void
    {
        $this->aFlow();
        $this->sell($this->card, '600', 'APR-8');
        $this->sell($this->bkash, '100', 'TRX-8'); // ⓘ বিকাশের clearing-ও থাকুক — কার্ডের রসিদ সেখানে "অপেক্ষায় নেই" ধরা পড়ুক
        $receipt = (int) app(CardSettlements::class)->waitingReceipts($this->card)->sole()['receipt']->id;
        $service = app(CardSettlements::class);

        foreach ([
            'fee' => fn () => $service->submit($this->card, [$receipt], '600', today()->toDateString(), null, $this->owner),
            'bank_date' => fn () => $service->submit($this->card, [$receipt], '0', today()->subDays(3)->toDateString(), null, $this->owner),
            'receipts' => fn () => $service->submit($this->bkash, [$receipt], '0', today()->toDateString(), null, $this->owner),
        ] as $field => $raise) {
            try {
                $raise();
                $this->fail("⛔ ভুল কাগজ উঠে গেল ({$field})।");
            } catch (ValidationException $e) {
                $this->assertArrayHasKey($field, $e->errors());
            }
        }

        $cash = PaymentMethod::query()->where('code', 'CASH')->firstOrFail();
        try {
            $service->submit($cash, [$receipt], '0', today()->toDateString(), null, $this->owner);
            $this->fail('⛔ নগদের পদ্ধতিতে settlement উঠল।');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('payment_method_id', $e->errors());
        }

        $this->assertSame(0, CardSettlement::query()->count());

        $this->settle($this->card, '0');
        try {
            $service->submit($this->card, [$receipt], '0', today()->toDateString(), null, $this->owner);
            $this->fail('⛔ একই রসিদ দুই চলতি কাগজে উঠল।');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('receipts', $e->errors());
        }
        $this->assertSame(1, CardSettlement::query()->count());
    }

    public function test_bank_lines_match_by_slip_code_and_amount_only(): void
    {
        $this->sell($this->card, '1000', 'APR-1188-22');
        $this->sell($this->card, '500', 'APR-2');
        $this->sell($this->card, '300', 'APR-3');

        $result = app(CardSettlements::class)->match($this->card, [
            ['reference' => 'apr118822', 'amount' => '1,000'],   // ⓘ বড়-ছোট হাত, ড্যাশ আর কমা — তবু একই
            ['reference' => 'APR-2', 'amount' => '450'],         // ⛔ কোড মিলেছে, টাকা কম — "মিলেছে" নয়
            ['reference' => 'APR-404', 'amount' => '70'],        // ব্যাংকে আছে, কাউন্টারে নেই
        ]);

        $this->assertSame(['APR-1188-22'], array_map(fn (array $r) => $r['receipt']->instrument_no, $result['matched']));
        $this->assertSame(['APR-2'], array_map(fn (array $r) => $r['receipt']->instrument_no, $result['amount_differs']));
        $this->assertSame('450', $result['amount_differs'][0]['bank_amount']);
        $this->assertSame([2], $result['bank_only']);
        $this->assertSame(['APR-3'], array_map(fn (array $r) => $r['receipt']->instrument_no, $result['not_in_bank']),
            '⛔ ব্যাংকে না-আসা রসিদ তালিকায় নেই।');
    }

    public function test_receipts_still_in_clearing_are_listed_by_cashier(): void
    {
        $this->sell($this->card, '1000', 'APR-A1');
        $this->sell($this->card, '200', 'APR-A2');
        $this->actingAs($this->controller);
        $this->sell($this->card, '700', 'APR-B1');
        $this->actingAs($this->owner);

        $service = app(CardSettlements::class);
        $this->assertSame([], $service->notFoundByCashier($this->card, 1), '⛔ আজকের রসিদ "পরের দিন"-এর আগেই তালিকায়।');

        $list = $service->notFoundByCashier($this->card, 0);

        $this->assertCount(2, $list);
        $this->assertSame((int) $this->owner->id, $list[0]['cashier_id'], 'বেশি টাকার ক্যাশিয়ার আগে নন।');
        $this->assertSame(2, $list[0]['count']);
        $this->assertSame(0, bccomp($list[0]['total'], '1200', 4));
        $this->assertSame((int) $this->controller->id, $list[1]['cashier_id']);
        $this->assertSame(0, bccomp($list[1]['total'], '700', 4));
    }

    private function settle(PaymentMethod $method, string $fee): CardSettlement
    {
        $service = app(CardSettlements::class);
        $ids = $service->waitingReceipts($method)->map(fn (array $r) => (int) $r['receipt']->id)->all();

        return $service->submit($method, $ids, $fee, today()->toDateString(), 'STL-'.$method->code, $this->owner);
    }

    private function sell(PaymentMethod $method, string $amount, string $reference): void
    {
        app(PosService::class)->checkout([
            'warehouse_id' => $this->warehouse->id,
            'payments' => [['payment_method_id' => $method->id, 'amount' => $amount, 'reference' => $reference]],
        ], [
            ['product_id' => $this->product->id, 'qty' => '1', 'rate' => $amount],
        ]);
    }

    private function clearing(PaymentMethod $method): Account
    {
        return Account::query()->where('code', StandardChart::CARD_MFS_CLEARING.'-'.$method->id)->firstOrFail();
    }

    private function aFlow(): void
    {
        $flow = ApprovalFlow::create(['module' => 'sales', 'action' => 'card_settlement', 'threshold_amount' => null]);

        ApprovalFlowStep::create([
            'approval_flow_id' => $flow->id, 'level' => 1,
            'approver_type' => ApprovalFlowStep::BY_USER, 'approver_id' => $this->controller->id,
        ]);
    }

    private function pending(): Approval
    {
        return Approval::query()->where('module', 'sales')->where('action', 'card_settlement')
            ->where('status', Approval::PENDING)->latest('id')->firstOrFail();
    }

    private function moneyAccount(string $code, string $name, string $parent, string $kind): Account
    {
        return Account::query()->create([
            'company_id' => $this->company->id,
            'code' => $code,
            'name_en' => $name,
            'name_bn' => $name,
            'parent_id' => StandardChart::find($parent)->id,
            'type' => Account::ASSET,
            'nature' => Account::DEBIT,
            'money_kind' => $kind,
            'is_active' => true,
            'status' => DocumentStatus::CONFIRMED,
        ]);
    }

    private function method(string $code, string $name, string $kind, Account $account): PaymentMethod
    {
        return PaymentMethod::query()->create([
            'company_id' => $this->company->id,
            'code' => $code,
            'name_en' => $name,
            'name_bn' => $name,
            'kind' => $kind,
            'account_id' => $account->id,
            'needs_reference' => true,
            'is_active' => true,
        ]);
    }
}
