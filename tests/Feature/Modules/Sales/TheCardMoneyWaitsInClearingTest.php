<?php

declare(strict_types=1);

namespace Tests\Feature\Modules\Sales;

use App\Core\Services\SettingsService;
use App\Core\Support\CompanyContext;
use App\Core\Support\DocumentStatus;
use App\Models\Approval;
use App\Models\Company;
use App\Models\User;
use App\Modules\Accounts\Models\Account;
use App\Modules\Accounts\Models\Voucher;
use App\Modules\Accounts\Services\CashTillService;
use App\Modules\Accounts\Services\MoneyAccountRule;
use App\Modules\Accounts\Services\StandardChart;
use App\Modules\Inventory\Models\Product;
use App\Modules\Inventory\Models\Warehouse;
use App\Modules\MasterData\Models\PaymentMethod;
use App\Modules\Sales\Services\PosService;
use Database\Seeders\DemoSeeder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

/**
 * ⭐ কাউন্টারের কার্ড ও MFS-এর টাকা আগে clearing-এ — মালিকের বিকল্প খ, 13 Dec 2026 ([[CardClearing]])।
 *
 * দাবি:
 * - কার্ডের (kind card) ভাগ বসে পদ্ধতির নিজের clearing খাতে (`1106-<id>`), ব্যাংকে নয় — ব্যাংকের খাতা settlement-এর আগে নড়ে না।
 * - MFS-এর ভাগও নিজের clearing-এ; দুই পদ্ধতির দুই আলাদা খাত, একই পদ্ধতির দ্বিতীয় বিক্রিতে একই খাত।
 * - clearing খাত ১১০৬-এর সন্তান, টাকার খাত নয় (`money_kind` নেই) — কেউ হাতে টাকার খাত হিসেবে বাছতে পারেন না।
 * - নগদ আর ব্যাংক ট্রান্সফার আগের মতোই সোজা টিলে বা ব্যাংকে; রসিদ নিজে পাকা, সইয়ের অপেক্ষায় নয় (সই settlement-এ)।
 */
final class TheCardMoneyWaitsInClearingTest extends TestCase
{
    use RefreshDatabase;

    private Company $company;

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
        $this->actingAs(User::query()->where('email', 'owner@abos.test')->firstOrFail());

        app(StandardChart::class)->install();
        app(CashTillService::class)->ensurePrimaryTill();
        app(SettingsService::class)->set('sales.screen_pos', true);

        $this->warehouse = Warehouse::query()->where('is_default', true)->firstOrFail();
        $this->product = Product::query()->firstOrFail();

        $this->bank = $this->moneyAccount('1102-CLRB', 'City Bank Card Account', StandardChart::BANK, Account::BANK);
        $this->wallet = $this->moneyAccount('1105-CLRW', 'bKash Merchant Wallet', StandardChart::MOBILE_MONEY, Account::MFS);
        $this->card = $this->method('CARDCB', 'City Bank card machine', 'card', $this->bank);
        $this->bkash = $this->method('BKCLR', 'bKash', 'mfs', $this->wallet);
    }

    protected function tearDown(): void
    {
        CompanyContext::clear();
        parent::tearDown();
    }

    public function test_a_card_part_lands_in_its_own_clearing_and_the_bank_does_not_move(): void
    {
        $this->sell('1500', [['payment_method_id' => $this->card->id, 'amount' => '1500', 'reference' => 'APR-118822']]);

        $clearing = $this->clearingOf($this->card);
        $receipt = $this->counterReceipts()->sole();

        $this->assertSame(DocumentStatus::CONFIRMED, $receipt->status, '⛔ কাউন্টারের রসিদ নিজে পাকা হয়নি।');
        $this->assertSame('APR-118822', $receipt->instrument_no, '⛔ রসিদে স্লিপের কোড নেই — settlement মেলানো যাবে না।');
        $this->assertTrue($this->debits($receipt, (int) $clearing->id, '1500'), '⛔ কার্ডের ভাগ পদ্ধতির clearing খাতে ডেবিট নয়।');
        $this->assertSame(0, bccomp($clearing->fresh()->balanceOn(), '1500', 4));
        $this->assertSame(0, bccomp($this->bank->fresh()->balanceOn(), '0', 4), '⛔ settlement-এর আগেই ব্যাংকের খাতা নড়েছে।');
        $this->assertFalse(Approval::query()->where('approvable_id', $receipt->id)->where('status', Approval::PENDING)->exists(),
            '⛔ কাউন্টারের রসিদ সইয়ের অপেক্ষায় — সই settlement-এ, বিক্রিতে নয়।');
    }

    public function test_each_method_has_its_own_clearing_and_a_second_sale_reuses_it(): void
    {
        $this->sell('3000', [
            ['payment_method_id' => $this->card->id, 'amount' => '2000', 'reference' => 'APR-1'],
            ['payment_method_id' => $this->bkash->id, 'amount' => '1000', 'reference' => 'TRX-1'],
        ]);
        $this->sell('700', [['payment_method_id' => $this->card->id, 'amount' => '700', 'reference' => 'APR-2']]);

        $cardClearing = $this->clearingOf($this->card);
        $mfsClearing = $this->clearingOf($this->bkash);

        $this->assertNotSame((int) $cardClearing->id, (int) $mfsClearing->id, '⛔ দুই পদ্ধতির টাকা এক clearing খাতে মিশেছে।');
        $this->assertSame(0, bccomp($cardClearing->fresh()->balanceOn(), '2700', 4));
        $this->assertSame(0, bccomp($mfsClearing->fresh()->balanceOn(), '1000', 4));
        $this->assertSame(0, bccomp($this->wallet->fresh()->balanceOn(), '0', 4), '⛔ settlement-এর আগেই টাকা MFS-এর খাতে।');
        $this->assertSame(1, Account::query()->where('code', StandardChart::CARD_MFS_CLEARING.'-'.$this->card->id)->count());
    }

    public function test_a_clearing_account_sits_under_1106_and_is_not_a_money_account(): void
    {
        $this->sell('900', [['payment_method_id' => $this->card->id, 'amount' => '900', 'reference' => 'APR-9']]);

        $clearing = $this->clearingOf($this->card);
        $group = StandardChart::find(StandardChart::CARD_MFS_CLEARING);

        $this->assertNotNull($group, '⛔ ছকে ১১০৬ কার্ড ও MFS ক্লিয়ারিং নেই।');
        $this->assertTrue((bool) $group->is_group);
        $this->assertSame((int) $group->id, (int) $clearing->parent_id);
        $this->assertSame(Account::ASSET, $clearing->type);
        $this->assertNull($clearing->money_kind, '⛔ clearing খাত টাকার খাত হয়ে গেছে — picker-এ হাতে বাছা যেত।');
        $this->assertStringContainsString('City Bank card machine', (string) $clearing->name_en);

        $this->expectException(ValidationException::class);
        app(MoneyAccountRule::class)->assert((int) $clearing->id);
    }

    public function test_cash_and_a_bank_transfer_still_land_straight_away(): void
    {
        $transfer = $this->method('BTCLR', 'Bank transfer', 'bank', $this->bank);
        $till = app(CashTillService::class)->ensurePrimaryTill()->account;
        $tillBefore = $till->fresh()->balanceOn();

        $this->sell('1000', [
            ['payment_method_id' => $transfer->id, 'amount' => '600', 'reference' => 'NPSB-77'],
            ['payment_method_id' => '', 'amount' => '400'],
        ]);

        $this->assertSame(0, bccomp($this->bank->fresh()->balanceOn(), '600', 4), '⛔ ব্যাংক ট্রান্সফার আর সোজা ব্যাংকে নামে না।');
        $this->assertSame(0, bccomp(bcsub($till->fresh()->balanceOn(), $tillBefore, 4), '400', 4), '⛔ নগদ টিলে নামেনি।');
        $this->assertNull(Account::query()->where('code', StandardChart::CARD_MFS_CLEARING.'-'.$transfer->id)->first(),
            '⛔ ব্যাংক ট্রান্সফারের জন্য clearing খাত খুলেছে।');
    }

    /**
     * @param  list<array<string, mixed>>  $payments
     * @return array<string, mixed>
     */
    private function sell(string $rate, array $payments): array
    {
        return app(PosService::class)->checkout([
            'warehouse_id' => $this->warehouse->id,
            'payments' => $payments,
        ], [
            ['product_id' => $this->product->id, 'qty' => '1', 'rate' => $rate],
        ]);
    }

    private function clearingOf(PaymentMethod $method): Account
    {
        return Account::query()->where('code', StandardChart::CARD_MFS_CLEARING.'-'.$method->id)->firstOrFail();
    }

    /** @return Collection<int, Voucher> */
    private function counterReceipts()
    {
        return Voucher::query()->where('type', Voucher::RECEIPT)->where('origin', Voucher::ORIGIN_COUNTER)
            ->with('lines')->orderBy('id')->get();
    }

    private function debits(Voucher $voucher, int $accountId, string $amount): bool
    {
        return $voucher->lines->contains(fn ($l) => (int) $l->account_id === $accountId && bccomp((string) $l->debit, $amount, 4) === 0);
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
