<?php

declare(strict_types=1);

namespace Tests\Feature\Modules\Pos;

use App\Core\Support\CompanyContext;
use App\Models\Branch;
use App\Models\Company;
use App\Models\LedgerEntry;
use App\Models\User;
use App\Modules\Accounts\Models\Account;
use App\Modules\Accounts\Models\Voucher;
use App\Modules\Accounts\Services\StandardChart;
use App\Modules\Accounts\Services\VoucherService;
use App\Modules\Customer\Models\Customer;
use App\Modules\Pos\Models\GiftCard;
use App\Modules\Pos\Models\GiftCardMove;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Collection;
use PHPUnit\Framework\Attributes\DataProvider;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

/**
 * ⭐ গিফট কার্ড আর স্টোর ক্রেডিট — আগে নেওয়া টাকা আয় নয়, দায় ২১৫১ ([[GiftCardService]], মালিক, ১৮ ডিসেম্বর ২০২৬)।
 *
 * ভাঙার উপায়:
 * - `sell()`-এ ভাউচারের দুই খাত উল্টালে বা ২১৫১-এর বদলে আয়ে বসালে — বেচার খাতা পরীক্ষা লাল।
 * - `open()`-এ balance ≠ amount, বা `move()` না ডাকলে — বেচার পরীক্ষা লাল।
 * - `newCode()` ১৬ অঙ্ক না দিলে — নম্বরের পরীক্ষা লাল।
 * - `credit()`-এ জমার সীমা সরালে — বেশি স্টোর ক্রেডিটের পরীক্ষা লাল (হাওয়া থেকে টাকা)।
 * - `credit()`-এ ক্রেতার নাম (party) না দিলে — স্টোর ক্রেডিটের খাতা পরীক্ষা লাল।
 * - [[GiftCardController::credit()]]-এর চাবি-পাহারা সরালে — ৪০৩ পরীক্ষা লাল।
 * - `amount()`-এর ছাঁচ ঢিলে করলে — ভুল অঙ্কের পরীক্ষা লাল।
 * - `index()`-এ `inViewedBranch()` সরালে — শাখার পরীক্ষা লাল।
 */
final class AGiftCardIsADebtUntilItIsSpentTest extends TestCase
{
    use RefreshDatabase;

    private Company $company;

    private User $owner;

    private Account $cash;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DemoSeeder::class);
        $this->company = Company::query()->where('code', 'TDEPOT')->firstOrFail();
        CompanyContext::set($this->company->id, $this->company->defaultBranch()?->id);
        $this->owner = User::query()->where('email', 'owner@abos.test')->firstOrFail();
        $this->actingAs($this->owner);
        app(StandardChart::class)->install();
        $this->cash = Account::query()->postable()->active()->where('money_kind', Account::CASH)->orderBy('code')->firstOrFail();
    }

    /** @return Collection<int, LedgerEntry> */
    private function legs(int $voucherId): Collection
    {
        $voucher = Voucher::query()->findOrFail($voucherId);

        return LedgerEntry::query()->where('source_type', Voucher::SOURCE_TYPES[$voucher->type])->where('source_id', $voucher->id)->get();
    }

    private function liabilityId(): int
    {
        return (int) StandardChart::accountFor(StandardChart::GIFT_CARD_LIABILITY)->id;
    }

    /** ক্রেতার খাতায় জমা — নগদ রসিদ, ক্রেতার পাওনা কমে (হাতে: পাওনা থাকলে সেটা + ৳৫,০০০) */
    private function customerWithCredit(): array
    {
        $customer = Customer::query()->orderBy('id')->firstOrFail();
        $owes = $customer->outstanding();
        $advance = bcadd(bccomp($owes, '0', 4) > 0 ? $owes : '0', '5000', 4);

        $vouchers = app(VoucherService::class);
        $vouchers->post($vouchers->create([
            'type' => Voucher::RECEIPT,
            'trx_date' => now()->toDateString(),
            'branch_id' => CompanyContext::branchId(),
            'instrument' => 'cash',
            'party_type' => 'customer',
            'party_id' => $customer->id,
            'narration' => 'Advance for store credit test',
        ], $vouchers->twoLineEntry(
            type: Voucher::RECEIPT,
            fromAccountId: (int) StandardChart::accountFor(StandardChart::RECEIVABLE)->id,
            toAccountId: (int) $this->cash->id,
            amount: $advance,
        )));

        $have = bcsub('0', Customer::query()->findOrFail($customer->id)->outstanding(), 4);
        $this->assertSame(1, bccomp($have, '0', 4), '⛔ পরীক্ষার প্রস্তুতি: ক্রেতার খাতায় জমা তৈরি হয়নি।');

        return [$customer, $have];
    }

    /** @param list<string> $keys */
    private function person(array $keys, array $extra = []): User
    {
        $user = User::factory()->create(['is_active' => true, 'current_company_id' => $this->company->id] + $extra);
        $user->companies()->attach($this->company->id, ['is_active' => true]);
        foreach ($keys as $key) {
            Permission::findOrCreate($key, 'web');
        }
        $user->givePermissionTo($keys);
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        return $user->fresh();
    }

    public function test_selling_a_card_opens_it_full_and_books_money_against_the_2151_debt(): void
    {
        $this->post(route('pos.gift_cards.sell'), ['amount' => '2500', 'money_account_id' => $this->cash->id, 'note' => 'Birthday'])
            ->assertSessionHasNoErrors();

        $card = GiftCard::query()->sole();
        $this->assertSame(GiftCard::GIFT, $card->kind);
        $this->assertSame(GiftCard::ACTIVE, $card->status);
        $this->assertSame(0, bccomp('2500', (string) $card->amount, 4));
        $this->assertSame(0, bccomp('2500', (string) $card->balance, 4), '⛔ নতুন কার্ডের ব্যালান্স তার দামের সমান নয়।');
        $this->assertMatchesRegularExpression('/^\d{4}-\d{4}-\d{4}-\d{4}$/', (string) $card->code, '⛔ কার্ডের নম্বর ১৬ অঙ্কের নয়।');

        $move = GiftCardMove::query()->where('gift_card_id', $card->id)->sole();
        $this->assertSame(GiftCardMove::ISSUE, $move->kind);
        $this->assertSame(0, bccomp('2500', (string) $move->amount, 4));
        $this->assertSame(0, bccomp('2500', (string) $move->balance_after, 4));

        // ⭐ খাতা — ডেবিট টাকার খাত / ক্রেডিট ২১৫১, আয়ে কিছু নয়
        $legs = $this->legs((int) $move->voucher_id);
        $this->assertSame(0, bccomp('2500', (string) $legs->where('account_id', $this->cash->id)->sum('debit'), 4), '⛔ টাকার খাতে ডেবিট বসেনি।');
        $this->assertSame(0, bccomp('2500', (string) $legs->where('account_id', $this->liabilityId())->sum('credit'), 4), '⛔ ২১৫১ দায়ে ক্রেডিট বসেনি।');
        $this->assertSame(0, bccomp((string) $legs->sum('debit'), (string) $legs->sum('credit'), 4));
        $this->assertCount(2, $legs, '⛔ বেচার ভাউচারে দুইয়ের বেশি সারি — কোথাও আয় বসল?');
    }

    public function test_two_cards_get_different_numbers(): void
    {
        foreach (['100', '200'] as $amount) {
            $this->post(route('pos.gift_cards.sell'), ['amount' => $amount, 'money_account_id' => $this->cash->id])->assertSessionHasNoErrors();
        }

        $this->assertSame(2, GiftCard::query()->distinct()->count('code'));
    }

    /** @return array<string, array{0: string}> */
    public static function badAmounts(): array
    {
        return ['zero' => ['0'], 'negative' => ['-1'], 'three decimals' => ['10.123'], 'text' => ['ten'], 'zero with paisa' => ['0.00']];
    }

    #[DataProvider('badAmounts')]
    public function test_a_bad_amount_is_refused_for_a_card(string $amount): void
    {
        $this->from(route('pos.gift_cards'))
            ->post(route('pos.gift_cards.sell'), ['amount' => $amount, 'money_account_id' => $this->cash->id])
            ->assertSessionHasErrors('amount');

        $this->assertSame(0, GiftCard::query()->count(), "⛔ ভুল অঙ্ক {$amount}-এ কার্ড খুলে গেল।");
        $this->assertSame(0, GiftCardMove::query()->count());
    }

    #[DataProvider('badAmounts')]
    public function test_a_bad_amount_is_refused_for_store_credit(string $amount): void
    {
        [$customer] = $this->customerWithCredit();

        $this->from(route('pos.store_credit'))
            ->post(route('pos.store_credit.give'), ['customer_id' => $customer->id, 'amount' => $amount, 'note' => 'Return credit'])
            ->assertSessionHasErrors('amount');

        $this->assertSame(0, GiftCard::query()->count(), "⛔ ভুল অঙ্ক {$amount}-এ স্টোর ক্রেডিট খুলে গেল।");
    }

    public function test_store_credit_above_the_customers_credit_is_refused(): void
    {
        [$customer, $have] = $this->customerWithCredit();

        $this->from(route('pos.store_credit'))
            ->post(route('pos.store_credit.give'), ['customer_id' => $customer->id, 'amount' => bcadd($have, '0.01', 2), 'note' => 'Too much'])
            ->assertSessionHasErrors('amount');

        $this->assertSame(0, GiftCard::query()->count(), '⛔ ক্রেতার জমার বেশি স্টোর ক্রেডিট দেওয়া গেল — হাওয়া থেকে টাকা।');
    }

    public function test_store_credit_with_no_credit_in_the_books_is_refused(): void
    {
        $customer = Customer::query()->orderBy('id')->get()->first(fn (Customer $c) => bccomp($c->outstanding(), '0', 4) >= 0);
        $this->assertNotNull($customer, '⛔ পরীক্ষার প্রস্তুতি: জমাহীন কোনো ক্রেতা নেই।');

        $this->from(route('pos.store_credit'))
            ->post(route('pos.store_credit.give'), ['customer_id' => $customer->id, 'amount' => '1', 'note' => 'Nothing to give'])
            ->assertSessionHasErrors('amount');

        $this->assertSame(0, GiftCard::query()->count());
    }

    public function test_store_credit_within_the_credit_moves_it_from_the_customer_to_the_2151_debt(): void
    {
        [$customer, $have] = $this->customerWithCredit();
        $amount = bccomp($have, '3000', 4) >= 0 ? '3000' : $have;

        $this->post(route('pos.store_credit.give'), ['customer_id' => $customer->id, 'amount' => $amount, 'note' => 'Return credit'])
            ->assertSessionHasNoErrors();

        $card = GiftCard::query()->sole();
        $this->assertSame([GiftCard::CREDIT, (int) $customer->id], [$card->kind, (int) $card->customer_id]);
        $this->assertSame(0, bccomp($amount, (string) $card->balance, 4));

        $move = GiftCardMove::query()->where('gift_card_id', $card->id)->sole();
        $legs = $this->legs((int) $move->voucher_id);
        $receivable = (int) StandardChart::accountFor(StandardChart::RECEIVABLE)->id;
        $toCustomer = $legs->where('account_id', $receivable)->where('party_type', 'customer')->where('party_id', $customer->id);
        $this->assertSame(0, bccomp($amount, (string) $toCustomer->sum('debit'), 4), '⛔ ক্রেতার পাওনায় (তার নামে) ডেবিট বসেনি।');
        $this->assertSame(0, bccomp($amount, (string) $legs->where('account_id', $this->liabilityId())->sum('credit'), 4), '⛔ ২১৫১ দায়ে ক্রেডিট বসেনি।');

        // ⓘ জমা ততটুকু কমল
        $left = bcsub('0', Customer::query()->findOrFail($customer->id)->outstanding(), 4);
        $this->assertSame(0, bccomp(bcsub($have, $amount, 4), $left, 4), '⛔ স্টোর ক্রেডিটের পরে ক্রেতার জমা ঠিক ততটুকু কমেনি।');
    }

    public function test_store_credit_needs_the_settings_key(): void
    {
        [$customer] = $this->customerWithCredit();
        $clerk = $this->person(['pos.view', 'sales.pos']);

        $this->actingAs($clerk)
            ->post(route('pos.store_credit.give'), ['customer_id' => $customer->id, 'amount' => '100', 'note' => 'No key'])
            ->assertForbidden();

        $this->assertSame(0, GiftCard::query()->count(), '⛔ নিয়ন্ত্রণের চাবি ছাড়াই স্টোর ক্রেডিট দেওয়া গেল।');
    }

    public function test_a_card_is_found_by_its_number(): void
    {
        $this->post(route('pos.gift_cards.sell'), ['amount' => '750', 'money_account_id' => $this->cash->id])->assertSessionHasNoErrors();
        $card = GiftCard::query()->sole();

        $response = $this->get(route('pos.gift_cards', ['code' => ' '.$card->code.' ']))->assertOk();
        $this->assertSame((int) $card->id, (int) $response->viewData('found')?->id, '⛔ নম্বরে খুঁজে কার্ড পাওয়া গেল না।');

        $this->assertNull($this->get(route('pos.gift_cards', ['code' => '0000-0000-0000-0001']))->assertOk()->viewData('found'));
    }

    public function test_one_branchs_list_does_not_show_another_branchs_card(): void
    {
        $here = (int) $this->company->defaultBranch()?->id;
        $away = (int) Branch::query()->create(['company_id' => $this->company->id, 'code' => 'GC-AWAY', 'name_en' => 'Away branch', 'is_active' => true])->id;

        foreach ([[$here, '1111-2222-3333-4444'], [$away, '5555-6666-7777-8888']] as [$branch, $code]) {
            GiftCard::query()->create(['company_id' => $this->company->id, 'branch_id' => $branch, 'kind' => GiftCard::GIFT, 'code' => $code,
                'amount' => '100', 'balance' => '100', 'status' => GiftCard::ACTIVE, 'created_by' => $this->owner->id]);
        }

        $clerk = $this->person(['pos.view'], ['current_branch_id' => $here, 'view_all_branches' => false]);
        $cards = $this->actingAs($clerk)->get(route('pos.gift_cards'))->assertOk()->viewData('cards');

        $this->assertSame(['1111-2222-3333-4444'], $cards->pluck('code')->all(), '⛔ এক শাখার তালিকায় অন্য শাখার কার্ড এল।');
    }
}
