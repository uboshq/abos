<?php

declare(strict_types=1);

namespace Tests\Feature\Modules\Sales;

use App\Core\Support\CompanyContext;
use App\Models\Company;
use App\Models\User;
use App\Modules\Accounts\Models\Account;
use App\Modules\Accounts\Services\StandardChart;
use App\Modules\Pos\Models\GiftCard;
use App\Modules\Pos\Services\GiftCardService;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

/**
 * ⭐ কাউন্টারে কার্ডের নম্বর লিখলে ব্যালান্স দেখা — `sales.pos.gift_card` ([[PosController::giftCard()]], ১৮ ডিসেম্বর ২০২৬)।
 * ⓘ কেবল দেখায়; কাটার আসল যাচাই বিল পাকা হওয়ার সময় ([[GiftCardService::redeem()]], [[AGiftCardPaysPartOfACounterBillTest]])।
 *
 * ভাঙার উপায়: খরচ হওয়া/মেয়াদ-পেরোনো কার্ডে ok=true দিলে, অচেনা নম্বরে ভুল না বললে, বা throttle সরালে — এই পরীক্ষা লাল।
 */
final class TheCounterLooksUpAGiftCardTest extends TestCase
{
    use RefreshDatabase;

    private GiftCard $card;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DemoSeeder::class);
        $company = Company::query()->where('code', 'TDEPOT')->firstOrFail();
        CompanyContext::set($company->id, $company->defaultBranch()?->id);
        $this->actingAs(User::query()->where('email', 'owner@abos.test')->firstOrFail());
        app(StandardChart::class)->install();
        // ⓘ কার্ড খোঁজা কাউন্টারের ঠিকানা (sales.pos.*) — কাউন্টারের পর্দা ডিফল্টে বন্ধ, বন্ধে ৪০৪ (Mac tg18b: সুইচ ছাড়া পাঁচটাই ৪০৪)
        app(\App\Core\Services\SettingsService::class)->set('sales.screen_pos', true);

        $cash = Account::query()->postable()->active()->where('money_kind', Account::CASH)->orderBy('code')->firstOrFail();
        $this->card = app(GiftCardService::class)->sell('1250.50', (int) $cash->id, null, null, null);
    }

    public function test_an_active_card_returns_its_balance(): void
    {
        $this->postJson(route('sales.pos.gift_card'), ['code' => ' '.$this->card->code.' '])->assertOk()
            ->assertJsonPath('ok', true)
            ->assertJsonPath('kind', GiftCard::GIFT)
            ->assertJsonPath('message', '')
            ->assertJson(fn ($json) => $json->where('balance', fn ($b) => bccomp((string) $b, '1250.50', 4) === 0)->etc());
    }

    public function test_an_unknown_number_says_so(): void
    {
        $this->postJson(route('sales.pos.gift_card'), ['code' => '0000-0000-0000-0009'])->assertOk()
            ->assertJsonPath('ok', false)
            ->assertJsonPath('message', __('pos::gift.not_found'))
            ->assertJsonMissingPath('balance');
    }

    public function test_a_blank_number_says_not_found(): void
    {
        $this->postJson(route('sales.pos.gift_card'))->assertOk()
            ->assertJsonPath('ok', false)
            ->assertJsonPath('message', __('pos::gift.not_found'));
    }

    public function test_a_spent_card_is_not_usable(): void
    {
        $this->card->forceFill(['status' => GiftCard::USED, 'balance' => '0'])->save();

        $this->postJson(route('sales.pos.gift_card'), ['code' => $this->card->code])->assertOk()
            ->assertJsonPath('ok', false)
            ->assertJsonPath('message', __('pos::gift.spent'));
    }

    public function test_an_expired_card_is_not_usable(): void
    {
        $this->card->forceFill(['expires_on' => now()->subDay()->toDateString()])->save();

        $this->postJson(route('sales.pos.gift_card'), ['code' => $this->card->code])->assertOk()
            ->assertJsonPath('ok', false)
            ->assertJsonPath('message', __('pos::gift.expired_cant'));
    }

    public function test_with_the_counter_switched_off_the_lookup_is_shut(): void
    {
        app(\App\Core\Services\SettingsService::class)->set('sales.screen_pos', false);

        $this->postJson(route('sales.pos.gift_card'), ['code' => $this->card->code])->assertNotFound();
    }

    public function test_the_lookup_is_throttled(): void
    {
        $middleware = Route::getRoutes()->getByName('sales.pos.gift_card')?->gatherMiddleware() ?? [];

        $this->assertContains('throttle:60,1,sales.gift_card', $middleware, '⛔ কার্ডের নম্বর খোঁজায় throttle নেই — নম্বর অনুমান করে করে খোঁজা যেত।');
    }
}
