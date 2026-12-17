<?php

declare(strict_types=1);

namespace Tests\Feature\Modules\Sales;

use App\Core\Services\SettingsService;
use App\Core\Support\CompanyContext;
use App\Models\Company;
use App\Models\User;
use App\Modules\Accounts\Models\Account;
use App\Modules\Accounts\Services\CashTillService;
use App\Modules\Accounts\Services\StandardChart;
use App\Modules\Customer\Models\Customer;
use App\Modules\Inventory\Models\Product;
use App\Modules\Inventory\Models\Warehouse;
use App\Modules\Pos\Models\GiftCard;
use App\Modules\Pos\Models\GiftCardMove;
use App\Modules\Pos\Services\GiftCardService;
use App\Modules\Sales\Models\SalesInvoice;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/**
 * ⭐ গিফট কার্ডের গোপন কোড (মালিক, ১৯ ডিসেম্বর ২০২৬; [[GiftCardService::issuePin()]], [[GiftCardService::pinMatches()]])।
 *
 * হাতে: কার্ড বেচলে ছয় অঙ্কের কোড একবারই দেখায়, খাতায় কেবল হ্যাশ। ভুল কোডে কাউন্টার ব্যালান্সও দেখায় না,
 * বিলও হয় না। কোড ছাড়া পুরনো কার্ড (pin_hash ফাঁকা) কেবল নম্বরে চলে।
 *
 * ভাঙার উপায়:
 * - `issuePin()` আসল কোডটা রাখলে বা হ্যাশ না করলে — প্রথম পরীক্ষা লাল।
 * - [[PosController::giftCard()]]-এ কোডের পাহারা সরালে — খোঁজার পরীক্ষা লাল।
 * - [[GiftCardService::assertCanRedeem()]]-এ কোড না মেলালে — বিলের পরীক্ষা লাল।
 * - `pinMatches()`-এ ফাঁকা হ্যাশে false দিলে — পুরনো কার্ডের পরীক্ষা লাল।
 */
final class AGiftCardAsksForItsSecretCodeTest extends TestCase
{
    use RefreshDatabase;

    private Account $cash;

    private Warehouse $warehouse;

    private Product $product;

    private Customer $buyer;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DemoSeeder::class);
        $company = Company::query()->where('code', 'TDEPOT')->firstOrFail();
        CompanyContext::set($company->id, $company->defaultBranch()?->id);
        $this->actingAs(User::query()->where('email', 'owner@abos.test')->firstOrFail());
        app(StandardChart::class)->install();
        app(CashTillService::class)->ensurePrimaryTill();
        app(SettingsService::class)->set('sales.screen_pos', true);

        $this->cash = Account::query()->postable()->active()->where('money_kind', Account::CASH)->orderBy('code')->firstOrFail();
        $this->warehouse = Warehouse::query()->where('is_default', true)->firstOrFail();
        $this->product = Product::query()->firstOrFail();
        $walkIn = (int) app(SettingsService::class)->get('sales.walkin_customer_id', 0);
        $this->buyer = Customer::query()->whereKeyNot($walkIn)->firstOrFail();
    }

    /** @return array{0: GiftCard, 1: string} কার্ড আর বেচার সময় একবার দেখানো কোড */
    private function sellWithPin(string $amount = '1000'): array
    {
        $response = $this->post(route('pos.gift_cards.sell'), ['amount' => $amount, 'money_account_id' => $this->cash->id]);
        $response->assertSessionHasNoErrors();
        $status = (string) session('status');
        $card = GiftCard::query()->latest('id')->firstOrFail();

        // ⓘ কার্ডের নম্বর ৪-৪-৪-৪ অঙ্কের, তাই ছয় অঙ্কের টানা সংখ্যা কেবল কোডটাই
        $this->assertSame(1, preg_match('/(?<![\d-])(\d{6})(?![\d-])/', $status, $m), "⛔ বেচার বার্তায় ছয় অঙ্কের গোপন কোড নেই: {$status}");

        return [$card, $m[1]];
    }

    private function checkout(GiftCard $card, ?string $pin, string $key): TestResponse
    {
        $gift = ['code' => $card->code, 'amount' => '300'];
        if ($pin !== null) {
            $gift['pin'] = $pin;
        }

        return $this->from(route('sales.pos.index'))->post(route('sales.pos.checkout'), [
            'warehouse_id' => $this->warehouse->id,
            'customer_id' => $this->buyer->id,
            'paid' => '100000',
            'idempotency_key' => $key,
            'lines' => [['product_id' => $this->product->id, 'qty' => '1', 'rate' => '2000']],
            'gift_card' => $gift,
        ]);
    }

    private function wrong(string $pin): string
    {
        return str_pad((string) (((int) $pin + 1) % 1000000), 6, '0', STR_PAD_LEFT);
    }

    public function test_selling_shows_a_six_digit_code_once_and_keeps_only_its_hash(): void
    {
        [$card, $pin] = $this->sellWithPin();

        $hash = (string) $card->fresh()->getAttribute('pin_hash');
        $this->assertNotSame('', $hash, '⛔ নতুন কার্ডে গোপন কোডের হ্যাশ নেই।');
        $this->assertNotSame($pin, $hash, '⛔ গোপন কোড খোলা অবস্থায় রাখা।');
        $this->assertStringNotContainsString($pin, $hash, '⛔ হ্যাশে আসল কোডটা দেখা যায়।');
        $this->assertTrue(Hash::check($pin, $hash), '⛔ রাখা হ্যাশ দেখানো কোডের নয়।');
        $this->assertArrayNotHasKey('pin_hash', $card->fresh()->toArray(), '⛔ কার্ডের JSON-এ হ্যাশ বেরিয়ে যায়।');
    }

    public function test_the_counter_lookup_hides_the_balance_on_a_wrong_or_missing_code(): void
    {
        [$card, $pin] = $this->sellWithPin();

        foreach ([$this->wrong($pin), ''] as $bad) {
            $this->postJson(route('sales.pos.gift_card'), ['code' => $card->code, 'pin' => $bad])->assertOk()
                ->assertJsonPath('ok', false)
                ->assertJsonPath('message', __('pos::gift.pin_wrong'))
                ->assertJsonMissingPath('balance');
        }

        $this->postJson(route('sales.pos.gift_card'), ['code' => $card->code, 'pin' => ' '.$pin.' '])->assertOk()
            ->assertJsonPath('ok', true)
            ->assertJson(fn ($json) => $json->where('balance', fn ($b) => bccomp((string) $b, '1000', 4) === 0)->etc());
    }

    public function test_checkout_refuses_a_wrong_or_missing_code_and_makes_no_bill(): void
    {
        [$card, $pin] = $this->sellWithPin();
        $bills = SalesInvoice::query()->count();

        foreach (['wrong' => $this->wrong($pin), 'blank' => '', 'none' => null] as $name => $bad) {
            $this->checkout($card, $bad, 'pin-'.$name)->assertSessionHasErrors('gift_card.pin');
        }

        $this->assertSame($bills, SalesInvoice::query()->count(), '⛔ ভুল কোডেও বিল হয়ে গেল।');
        $this->assertSame(0, bccomp('1000', (string) $card->fresh()->balance, 4), '⛔ ভুল কোডে কার্ড থেকে টাকা কাটা গেল।');
        $this->assertSame(0, GiftCardMove::query()->where('kind', GiftCardMove::REDEEM)->count());

        $this->checkout($card, $pin, 'pin-right')->assertSessionHasNoErrors();
        $this->assertSame(0, bccomp('700', (string) $card->fresh()->balance, 4), '⛔ ঠিক কোডেও কার্ড চলল না।');
    }

    public function test_an_old_card_without_a_code_still_works_on_its_number(): void
    {
        $card = app(GiftCardService::class)->sell('1000', (int) $this->cash->id, null, null, null);
        $this->assertNull($card->fresh()->getAttribute('pin_hash'), 'ⓘ পুরনো ধরনের কার্ড — কোড ছাড়া');

        $this->postJson(route('sales.pos.gift_card'), ['code' => $card->code])->assertOk()->assertJsonPath('ok', true);

        $this->checkout($card, null, 'old-card')->assertSessionHasNoErrors();
        $this->assertSame(0, bccomp('700', (string) $card->fresh()->balance, 4), '⛔ কোড ছাড়া পুরনো কার্ড আর চলে না।');
    }
    public function test_the_lookup_takes_the_code_only_in_a_post_body(): void
    {
        [$card, $pin] = $this->sellWithPin();

        // ⛔ GET-এ নম্বর+PIN ঠিকানায় উঠত — access log আর ইতিহাসে
        $this->get(route('sales.pos.gift_card').'?code='.$card->code.'&pin='.$pin)->assertStatus(405);
    }

    public function test_five_wrong_codes_lock_the_card_for_fifteen_minutes_on_both_paths(): void
    {
        [$card, $pin] = $this->sellWithPin();
        $bad = $this->wrong($pin);

        for ($i = 1; $i <= 4; $i++) {
            $this->postJson(route('sales.pos.gift_card'), ['code' => $card->code, 'pin' => $bad])->assertJsonPath('message', __('pos::gift.pin_wrong'));
        }
        $this->postJson(route('sales.pos.gift_card'), ['code' => $card->code, 'pin' => $bad])->assertJsonPath('message', __('pos::gift.pin_locked'));

        // ⛔ তালার সময় ঠিক কোডও চলে না — খোঁজায়ও, বিলেও
        $this->postJson(route('sales.pos.gift_card'), ['code' => $card->code, 'pin' => $pin])
            ->assertJsonPath('ok', false)->assertJsonPath('message', __('pos::gift.pin_locked'))->assertJsonMissingPath('balance');
        $this->checkout($card, $pin, 'locked')->assertSessionHasErrors(['gift_card.pin' => __('pos::gift.pin_locked')]);
        $this->assertSame(0, bccomp('1000', (string) $card->fresh()->balance, 4));

        $this->travel(16)->minutes();
        $this->postJson(route('sales.pos.gift_card'), ['code' => $card->code, 'pin' => $pin])->assertJsonPath('ok', true);
    }

    public function test_wrong_codes_at_the_bill_count_toward_the_same_lock(): void
    {
        [$card, $pin] = $this->sellWithPin();

        for ($i = 1; $i <= 5; $i++) {
            $this->checkout($card, $this->wrong($pin), 'bad-'.$i)->assertSessionHasErrors('gift_card.pin');
        }

        $this->postJson(route('sales.pos.gift_card'), ['code' => $card->code, 'pin' => $pin])->assertJsonPath('message', __('pos::gift.pin_locked'));
    }

    public function test_a_right_code_clears_the_count(): void
    {
        [$card, $pin] = $this->sellWithPin();

        for ($round = 0; $round < 2; $round++) {
            for ($i = 1; $i <= 4; $i++) {
                $this->postJson(route('sales.pos.gift_card'), ['code' => $card->code, 'pin' => $this->wrong($pin)]);
            }
            $this->postJson(route('sales.pos.gift_card'), ['code' => $card->code, 'pin' => $pin])->assertJsonPath('ok', true);
        }
    }
}
