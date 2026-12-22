<?php

declare(strict_types=1);

namespace Tests\Feature\Modules\Pos;

use App\Core\Support\CompanyContext;
use App\Models\Company;
use App\Models\LedgerEntry;
use App\Models\User;
use App\Modules\Accounts\Models\Account;
use App\Modules\Accounts\Models\Voucher;
use App\Modules\Accounts\Services\StandardChart;
use App\Modules\Pos\Models\GiftCard;
use App\Modules\Pos\Models\GiftCardMove;
use App\Modules\Pos\Services\GiftCardService;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Collection;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

/**
 * ⭐ গিফট কার্ডের পুরো জীবন (CO/মালিক, ২০ ডিসেম্বর ২০২৬; Shopify POS / Square / Lightspeed / Toast) —
 *   তালিকা ঘরের ছাঁচে, নতুন কার্ডের তিন পথ, কার্ডের পাতা আর তার কাজ, দায়ের হিসাব আর মেয়াদ শেষের আয় (IFRS 15 B44–B47)।
 *
 * ভাঙার উপায়:
 * - তালিকা থেকে ছাঁকনি/⋮/"+ নতুন" সরালে — তালিকার পরীক্ষা লাল।
 * - `bulk()`-এ এক ভাউচারের বদলে কার্ডপ্রতি ভাউচার, বা গোপন কোড না দিলে — একসাথে অনেকের পরীক্ষা লাল।
 * - `giveFree()`-এ খাত উল্টালে বা সইয়ের নিয়ম সরালে — বিনামূল্যের দুই পরীক্ষা লাল।
 * - `block()`-এর পরে কার্ড খরচ হলে — আটকানোর পরীক্ষা লাল।
 * - `transfer()` দুই দিকের নড়াচড়া না লিখলে বা ব্যালান্স না মেলালে — সরানোর পরীক্ষা লাল।
 * - `close()` বাকি টাকা ফেরতের ভাউচার না বসালে — বন্ধের পরীক্ষা লাল।
 * - `breakage()` মেয়াদের ভেতরের কার্ড ধরলে, বা 4300-এ না বসালে — মেয়াদ শেষের পরীক্ষা লাল।
 * - ছাপার পাতায় গোপন কোড এলে — ছাপার পরীক্ষা লাল।
 */
final class AGiftCardLivesItsWholeLifeOnItsOwnPageTest extends TestCase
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

    private function accountId(string $code): int
    {
        return (int) StandardChart::accountFor($code)->id;
    }

    private function sold(string $amount = '1000'): GiftCard
    {
        $this->post(route('pos.gift_cards.sell'), ['amount' => $amount, 'money_account_id' => $this->cash->id])->assertSessionHasNoErrors();

        return GiftCard::query()->latest('id')->firstOrFail();
    }

    /** @param list<string> $keys */
    private function person(array $keys): User
    {
        $user = User::factory()->create(['is_active' => true, 'current_company_id' => $this->company->id]);
        $user->companies()->attach($this->company->id, ['is_active' => true]);
        foreach ($keys as $key) {
            Permission::findOrCreate($key, 'web');
        }
        $user->givePermissionTo($keys);
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        return $user->fresh();
    }

    public function test_the_list_has_its_filter_bar_row_menu_and_new_button(): void
    {
        $card = $this->sold();

        $page = $this->get(route('pos.gift_cards'))->assertOk();
        $html = $page->getContent();
        $this->assertStringContainsString('data-gift-new', $html, '⛔ "+ নতুন গিফট কার্ড" নেই।');
        $this->assertStringContainsString('data-gift-row="'.$card->code.'"', $html);
        $this->assertStringContainsString(route('pos.gift_cards.show', $card->public_id), $html, '⛔ সারি থেকে কার্ডের পাতার পথ নেই।');
        $this->assertStringContainsString(route('pos.gift_cards.liability'), $html, '⛔ দায়ের হিসাবের পথ নেই।');

        $this->assertSame([$card->code], $this->get(route('pos.gift_cards', ['state' => 'active']))->viewData('cards')->pluck('code')->all());
        $this->assertSame([], $this->get(route('pos.gift_cards', ['state' => 'closed']))->viewData('cards')->pluck('code')->all(), '⛔ "বন্ধ" ছাঁকনিতে চালু কার্ড এল।');
        $this->assertSame([$card->code], $this->get(route('pos.gift_cards', ['q' => substr((string) $card->code, 0, 9)]))->viewData('cards')->pluck('code')->all());
    }

    public function test_the_new_card_page_offers_sell_free_and_bulk(): void
    {
        foreach (['sell', 'free', 'bulk'] as $way) {
            $this->get(route('pos.gift_cards.create', ['way' => $way]))->assertOk()->assertSee('data-gift-create="'.$way.'"', false);
        }
    }

    public function test_a_sold_card_keeps_its_buyer_recipient_and_message(): void
    {
        $this->post(route('pos.gift_cards.sell'), [
            'way' => 'sell', 'amount' => '2000', 'money_account_id' => $this->cash->id,
            'buyer_name' => 'Rahim', 'buyer_mobile' => '01711000000', 'recipient_name' => 'Karim', 'recipient_email' => 'karim@example.test',
            'message' => 'Happy birthday', 'delivery' => 'email',
        ])->assertSessionHasNoErrors();

        $card = GiftCard::query()->sole();
        $this->assertSame(['sold', 'Rahim', 'Karim', 'Happy birthday', 'email'], [$card->origin, $card->buyer_name, $card->recipient_name, $card->message, $card->delivery]);
        $this->get(route('pos.gift_cards.show', $card->public_id))->assertOk()->assertSee('Happy birthday')->assertSee('data-gift-moves', false);
    }

    /** ⭐ ক্রেতা গ্রাহক-তালিকা থেকে — কার্ড তাঁর প্রোফাইলে, নাম আর ফোন নিজে বসে (গভীর অডিট, ২১ ডিসেম্বর ২০২৬) */
    public function test_a_buyer_picked_from_the_customers_owns_the_card(): void
    {
        $customer = \App\Modules\Customer\Models\Customer::acrossDealers()->where('company_id', CompanyContext::id())->firstOrFail();
        $this->get(route('pos.gift_cards.create'))->assertOk()->assertSee('name="buyer_customer_id"', false);

        $this->post(route('pos.gift_cards.sell'), [
            'way' => 'sell', 'amount' => '1500', 'money_account_id' => $this->cash->id, 'buyer_customer_id' => $customer->id,
        ])->assertSessionHasNoErrors();

        $card = GiftCard::query()->sole();
        $this->assertSame((int) $customer->id, (int) $card->customer_id, '⛔ কার্ড ক্রেতার প্রোফাইলে বসেনি');
        $this->assertSame($customer->name(), $card->buyer_name);
    }

    public function test_bulk_cards_share_one_receipt_and_each_gets_a_pin(): void
    {
        $response = $this->post(route('pos.gift_cards.sell'), ['way' => 'bulk', 'count' => 3, 'amount' => '500', 'money_account_id' => $this->cash->id, 'buyer_name' => 'Acme Ltd']);
        $response->assertSessionHasNoErrors();

        $cards = GiftCard::query()->orderBy('id')->get();
        $this->assertCount(3, $cards);
        $this->assertCount(1, $cards->pluck('batch_no')->unique());
        $issues = GiftCardMove::query()->where('kind', GiftCardMove::ISSUE)->get();
        $this->assertCount(1, $issues->pluck('voucher_id')->unique(), '⛔ একসাথে অনেক কার্ডে একটাই রসিদ হওয়ার কথা।');
        $legs = $this->legs((int) $issues->first()->voucher_id);
        $this->assertSame('1500.0000', bcadd((string) $legs->where('account_id', $this->accountId(StandardChart::GIFT_CARD_LIABILITY))->sum('credit'), '0', 4));
        $this->assertCount(3, session('bulk_cards'));
        $this->assertSame(6, strlen((string) session('bulk_cards')[0]['pin']));
    }

    public function test_a_free_card_by_the_owner_books_a_discount_against_the_debt(): void
    {
        $this->post(route('pos.gift_cards.sell'), ['way' => 'free', 'amount' => '300', 'reason' => 'Late delivery'])->assertSessionHasNoErrors();

        $card = GiftCard::query()->sole();
        $this->assertSame([GiftCard::ACTIVE, '300.0000', 'free'], [$card->status, (string) $card->balance, $card->origin]);
        $legs = $this->legs((int) GiftCardMove::query()->where('gift_card_id', $card->id)->sole()->voucher_id);
        $this->assertSame('300.0000', bcadd((string) $legs->where('account_id', $this->accountId(StandardChart::DISCOUNT_GIVEN))->sum('debit'), '0', 4));
        $this->assertSame('300.0000', bcadd((string) $legs->where('account_id', $this->accountId(StandardChart::GIFT_CARD_LIABILITY))->sum('credit'), '0', 4));
    }

    public function test_a_free_card_needs_a_reason_and_a_signature(): void
    {
        $this->from(route('pos.gift_cards.create'))->post(route('pos.gift_cards.sell'), ['way' => 'free', 'amount' => '300', 'reason' => ''])
            ->assertSessionHasErrors('reason');

        $manager = $this->person(['pos.view', 'pos.settings.manage', 'sales.pos']);
        $this->actingAs($manager)->from(route('pos.gift_cards.create'))
            ->post(route('pos.gift_cards.sell'), ['way' => 'free', 'amount' => '300', 'reason' => 'Promo'])
            ->assertSessionHasErrors('reason');
        $this->assertSame(0, GiftCard::query()->count(), '⛔ সই ছাড়া বিনামূল্যের কার্ড চালু হল।');
    }

    public function test_reload_block_unblock_and_pin(): void
    {
        $card = $this->sold('1000');

        $this->post(route('pos.gift_cards.reload', $card->public_id), ['amount' => '250', 'money_account_id' => $this->cash->id])->assertSessionHasNoErrors();
        $this->assertSame('1250.0000', (string) $card->fresh()->balance);

        $this->post(route('pos.gift_cards.block', $card->public_id), ['reason' => 'Lost'])->assertSessionHasNoErrors();
        $this->assertSame(GiftCard::BLOCKED, $card->fresh()->status);
        $this->expectsBlockedSpend($card->fresh());

        $this->post(route('pos.gift_cards.unblock', $card->public_id))->assertSessionHasNoErrors();
        $this->assertSame(GiftCard::ACTIVE, $card->fresh()->status);

        $before = (string) $card->fresh()->getAttribute('pin_hash');
        $this->post(route('pos.gift_cards.pin', $card->public_id))->assertSessionHasNoErrors();
        $this->assertNotSame($before, (string) $card->fresh()->getAttribute('pin_hash'), '⛔ কোড বদলায়নি।');
    }

    private function expectsBlockedSpend(GiftCard $card): void
    {
        try {
            app(GiftCardService::class)->assertCanRedeem((string) $card->code, '10', null, null);
            $this->fail('⛔ আটকানো কার্ডে খরচ চলল।');
        } catch (\Illuminate\Validation\ValidationException) {
            $this->addToAssertionCount(1);
        }
    }

    public function test_moving_balance_writes_both_sides(): void
    {
        $from = $this->sold('800');
        $to = $this->sold('100');

        $this->post(route('pos.gift_cards.transfer', $from->public_id), ['to_code' => $to->code, 'amount' => '300'])->assertSessionHasNoErrors();

        $this->assertSame(['500.0000', '400.0000'], [(string) $from->fresh()->balance, (string) $to->fresh()->balance]);
        $this->assertSame(1, GiftCardMove::query()->where('gift_card_id', $from->id)->where('kind', GiftCardMove::MOVE_OUT)->count());
        $this->assertSame(1, GiftCardMove::query()->where('gift_card_id', $to->id)->where('kind', GiftCardMove::MOVE_IN)->count());
    }

    public function test_closing_refunds_the_balance_from_the_chosen_account(): void
    {
        $card = $this->sold('600');

        $this->post(route('pos.gift_cards.close', $card->public_id), ['reason' => 'Customer asked', 'money_account_id' => $this->cash->id])->assertSessionHasNoErrors();

        $card->refresh();
        $this->assertSame([GiftCard::CLOSED, '0.0000'], [$card->status, (string) $card->balance]);
        $refund = GiftCardMove::query()->where('gift_card_id', $card->id)->where('kind', GiftCardMove::REFUND)->sole();
        $legs = $this->legs((int) $refund->voucher_id);
        $this->assertSame('600.0000', bcadd((string) $legs->where('account_id', $this->accountId(StandardChart::GIFT_CARD_LIABILITY))->sum('debit'), '0', 4));
        $this->assertSame('600.0000', bcadd((string) $legs->where('account_id', $this->cash->id)->sum('credit'), '0', 4));
    }

    public function test_only_expired_gift_cards_go_to_income(): void
    {
        $old = $this->sold('400');
        $old->forceFill(['expires_on' => today()->subDay()->toDateString()])->save();
        $fresh = $this->sold('900');

        $this->get(route('pos.gift_cards.liability'))->assertOk()->assertSee('data-liab-expired', false);
        $this->post(route('pos.gift_cards.breakage'))->assertSessionHasNoErrors();

        $this->assertSame([GiftCard::CLOSED, '0.0000'], [$old->fresh()->status, (string) $old->fresh()->balance]);
        $this->assertSame([GiftCard::ACTIVE, '900.0000'], [$fresh->fresh()->status, (string) $fresh->fresh()->balance], '⛔ মেয়াদের ভেতরের কার্ড আয়ে গেল।');
        $legs = $this->legs((int) GiftCardMove::query()->where('gift_card_id', $old->id)->where('kind', GiftCardMove::BREAKAGE)->sole()->voucher_id);
        $this->assertSame('400.0000', bcadd((string) $legs->where('account_id', $this->accountId(StandardChart::OTHER_INCOME))->sum('credit'), '0', 4));
    }

    /** ⭐ রাতের কাজ একই কাজ নিজে করে — কেউ বোতাম না চাপলেও (IFRS 15; [[PosGiftBreakage]]); দ্বিতীয়বার চললে কিছুই নয় */
    public function test_the_night_moves_expired_balances_to_income_once(): void
    {
        $old = $this->sold('300');
        $old->forceFill(['expires_on' => today()->subDay()->toDateString()])->save();
        $fresh = $this->sold('700');

        $this->artisan('pos:gift-breakage')->assertSuccessful();
        $this->artisan('pos:gift-breakage')->assertSuccessful();

        $this->assertSame([GiftCard::CLOSED, '0.0000'], [$old->fresh()->status, (string) $old->fresh()->balance]);
        $this->assertSame(GiftCard::ACTIVE, $fresh->fresh()->status, '⛔ মেয়াদের ভেতরের কার্ড আয়ে গেল।');
        $this->assertSame(1, GiftCardMove::query()->where('gift_card_id', $old->id)->where('kind', GiftCardMove::BREAKAGE)->count(), '⛔ দুবার আয়ে গেল।');
    }

    public function test_the_printed_card_shows_number_and_codes_but_never_the_pin(): void
    {
        $this->post(route('pos.gift_cards.sell'), ['amount' => '500', 'money_account_id' => $this->cash->id])->assertSessionHasNoErrors();
        $pin = preg_match('/\b(\d{6})\b/', (string) session('status'), $m) === 1 ? $m[1] : null;
        $card = GiftCard::query()->sole();

        $html = $this->get(route('pos.gift_cards.print', $card->public_id))->assertOk()->assertSee($card->code)->getContent();
        $this->assertStringContainsString('<svg', $html);
        $this->assertNotNull($pin);
        $this->assertStringNotContainsString((string) $pin, $html, '⛔ ছাপার কার্ডে গোপন কোড।');
    }

    /** ⛔ আটকানো কার্ড ছাপলে চালু কার্ডের মতোই দেখাত — ছাপা বন্ধ, বোতামও নেই (ACancelledPaperLooksValidTest, ২২ ডিসেম্বর ২০২৬) */
    public function test_a_card_that_is_not_live_does_not_print(): void
    {
        $card = $this->sold('300');
        $this->post(route('pos.gift_cards.block', $card->public_id), ['reason' => 'Lost'])->assertSessionHasNoErrors();
        $this->assertSame(GiftCard::BLOCKED, $card->fresh()->status);

        $this->get(route('pos.gift_cards.print', $card->public_id))->assertStatus(409);
        $this->get(route('pos.gift_cards.show', $card->public_id))->assertOk()->assertDontSee('data-gift-print', false);
    }

    public function test_a_cashier_without_the_manager_key_cannot_block_or_close(): void
    {
        $card = $this->sold('100');
        $cashier = $this->person(['pos.view', 'sales.pos']);

        $this->actingAs($cashier)->post(route('pos.gift_cards.block', $card->public_id), ['reason' => 'x'])->assertForbidden();
        $this->actingAs($cashier)->post(route('pos.gift_cards.close', $card->public_id), ['reason' => 'x', 'money_account_id' => $this->cash->id])->assertForbidden();
        $this->assertSame(GiftCard::ACTIVE, $card->fresh()->status);
    }
}
