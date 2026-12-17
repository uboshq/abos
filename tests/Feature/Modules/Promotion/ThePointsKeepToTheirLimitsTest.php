<?php

declare(strict_types=1);

namespace Tests\Feature\Modules\Promotion;

use App\Core\Services\SettingsService;
use App\Core\Support\CompanyContext;
use App\Models\Company;
use App\Models\User;
use App\Modules\Customer\Models\Customer;
use App\Modules\Promotion\Models\LoyaltyEntry;
use App\Modules\Promotion\Services\LoyaltyLedger;
use App\Modules\Promotion\Support\LoyaltyKind;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

/**
 * ⭐ পয়েন্টের সীমা — [[LoyaltyLedger]]-এর হাতের বদল, খরচ, মেয়াদ আর টাকার মূল্যের কিনারা।
 *
 * ⓘ যা ধরে: হাতের বদলে ০, `1e3`, লেখা চলে না; ফাঁকা কারণ চলে না; ব্যালান্সের বেশি কাটা থামে, সমান চলে; যোগে মেয়াদ বসে (০ = মেয়াদহীন),
 *   কাটায় কখনো নয়; খরচে ০, ঋণাত্মক, `1e3` চলে না; অচেনা ক্রেতা থামে; মূল্য সেটিং ধরে, ভুল সেটিংয়ে ১; মেয়াদ-শেষ একবারই লেখা।
 */
final class ThePointsKeepToTheirLimitsTest extends TestCase
{
    use RefreshDatabase;

    private Customer $customer;

    private LoyaltyLedger $ledger;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DemoSeeder::class);
        $company = Company::query()->where('code', 'TDEPOT')->firstOrFail();
        CompanyContext::set($company->id, $company->defaultBranch()?->id);
        $this->actingAs(User::query()->where('email', 'owner@abos.test')->firstOrFail());
        $this->customer = Customer::query()->firstOrFail();
        $this->ledger = app(LoyaltyLedger::class);
    }

    public function test_a_hand_change_needs_a_real_number_and_a_reason(): void
    {
        foreach (['0', '0.0000', '1e3', 'abc', '', '+5'] as $bad) {
            $this->assertRefused(fn () => $this->ledger->adjust((int) $this->customer->id, $bad, 'Gift'), 'points');
        }
        $this->assertRefused(fn () => $this->ledger->adjust((int) $this->customer->id, '10', '   '), 'note');
        $this->assertSame(0, LoyaltyEntry::query()->count());
    }

    public function test_taking_away_stops_at_the_balance_and_equal_is_allowed(): void
    {
        $id = (int) $this->customer->id;
        $this->ledger->adjust($id, '100', 'Opening', 0);

        $this->assertRefused(fn () => $this->ledger->adjust($id, '-100.0001', 'Too much'), 'points');
        $taken = $this->ledger->adjust($id, '-100', 'All of it');

        $this->assertNull($taken->expires_on, 'কাটায় মেয়াদ বসে না।');
        $this->assertSame(0, bccomp($this->ledger->balance($id), '0', 4));
        $this->assertRefused(fn () => $this->ledger->adjust($id, '-1', 'Nothing left'), 'points');
    }

    public function test_adding_sets_its_expiry_and_zero_days_never_expire(): void
    {
        $id = (int) $this->customer->id;

        $dated = $this->ledger->adjust($id, '10', 'Dated', 30);
        $this->assertSame(now()->addDays(30)->toDateString(), $dated->expires_on?->toDateString());

        $this->assertNull($this->ledger->adjust($id, '10', 'Forever', 0)->expires_on);

        app(SettingsService::class)->set('promotion.loyalty_valid_days', 7);
        $this->assertSame(now()->addDays(7)->toDateString(), $this->ledger->adjust($id, '10', 'From setting')->expires_on?->toDateString());
    }

    public function test_spending_needs_a_plain_positive_number(): void
    {
        $id = (int) $this->customer->id;
        $this->ledger->adjust($id, '100', 'Opening', 0);

        foreach (['0', '-5', '1e3', 'ten'] as $bad) {
            $this->assertRefused(fn () => $this->ledger->redeem($id, $bad, 'test:bill', 1), 'points');
        }
        $this->assertSame(0, LoyaltyEntry::query()->where('kind', LoyaltyKind::REDEEM->value)->count());
    }

    public function test_an_unknown_customer_is_stopped(): void
    {
        $this->assertRefused(fn () => $this->ledger->adjust(999999, '10', 'Ghost'), 'customer_id');
        $this->assertRefused(fn () => $this->ledger->redeem(999999, '10', 'test:bill', 1), 'customer_id');
    }

    public function test_the_worth_follows_the_setting_and_a_bad_setting_counts_as_one(): void
    {
        $settings = app(SettingsService::class);
        $this->assertSame(0, bccomp($this->ledger->worthOf('100'), '100', 4));

        $settings->set('promotion.loyalty_point_value', '0.5');
        $this->assertSame(0, bccomp($this->ledger->worthOf('100'), '50', 4));

        $settings->set('promotion.loyalty_point_value', 'abc');
        $this->assertSame(0, bccomp($this->ledger->worthOf('100'), '100', 4));
    }

    public function test_expiry_is_written_once_and_leaves_the_balance(): void
    {
        $id = (int) $this->customer->id;
        $this->ledger->adjust($id, '40', 'Short-lived', 1);
        $this->ledger->adjust($id, '60', 'Forever', 0);

        $this->travel(3)->days();

        $this->assertSame(1, $this->ledger->expireDue());
        $this->assertSame(0, $this->ledger->expireDue(), 'দুবার চললে দুবার লেখে না।');
        $this->assertSame(1, LoyaltyEntry::query()->where('kind', LoyaltyKind::EXPIRE->value)->count());
        $this->assertSame(0, bccomp($this->ledger->balance($id), '60', 4));
    }

    private function assertRefused(callable $call, string $field): void
    {
        try {
            $call();
            $this->fail("[$field] থামার কথা ছিল।");
        } catch (ValidationException $e) {
            $this->assertArrayHasKey($field, $e->errors());
        }
    }
}
