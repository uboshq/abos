<?php

declare(strict_types=1);

namespace Tests\Feature\Beauty;

use App\Core\Engines\Commission\CommissionEngine;
use App\Core\Support\CompanyContext;
use App\Models\Company;
use App\Models\LedgerEntry;
use App\Models\User;
use App\Modules\Accounts\Services\StandardChart;
use App\Modules\Accounts\Services\VoucherService;
use App\Modules\Beauty\Models\Commission\CommissionLine;
use App\Modules\Beauty\Models\Commission\PayTerm;
use App\Modules\Beauty\Models\Professional;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * ⭐ চেয়ার-ভাড়াটে ([[CommissionEngine::accrueRent()]], [[CommissionEngine::collectRent()]]): মাস বন্ধে ভাড়া খাতায় ওঠে
 *   (ডেবিট ১১২৫ ভাড়া প্রাপ্য / ক্রেডিট ৪৩২০ ভাড়া আয়) — আবার বন্ধ করলে দুবার নয়; আদায় ভাগে ভাগে, বাকির বেশি নয়;
 *   শেষ আদায়ে ১১২৫ শূন্যে; বিবরণীতে বাকি দেখায়; কর্মী বা ফ্রিল্যান্সারের কাছে ভাড়া চাওয়া যায় না।
 */
final class AChairRenterOwesRentUntilItIsCollectedTest extends TestCase
{
    use RefreshDatabase;

    private const PERIOD = '2026-07';

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DemoSeeder::class);
        $company = Company::query()->where('code', 'TDEPOT')->firstOrFail();
        CompanyContext::set($company->id, $company->defaultBranch()?->id);
        app(\App\Core\Services\SettingsService::class)->set('beauty.enabled', true);
        $this->actingAs(User::query()->where('email', 'owner@abos.test')->firstOrFail());
        app(StandardChart::class)->install();
    }

    private function balance(string $code): string
    {
        return bcadd((string) LedgerEntry::query()->where('account_id', StandardChart::accountFor($code)->id)
            ->selectRaw('COALESCE(SUM(debit), 0) - COALESCE(SUM(credit), 0) as b')->value('b'), '0', 4);
    }

    public function test_rent_is_charged_once_at_month_close_and_collected_in_parts_never_beyond_what_is_due(): void
    {
        $engine = app(CommissionEngine::class);
        $renter = Professional::query()->create(['display_name' => 'Shila (chair)', 'engagement' => 'chair_rental']);
        PayTerm::query()->create(['professional_id' => $renter->id, 'rent_amount' => '5000']);
        $cash = (int) app(VoucherService::class)->moneyAccounts()->first()->id;
        $receivable = $this->balance(StandardChart::RENT_RECEIVABLE);
        $income = $this->balance(StandardChart::RENT_INCOME);

        $engine->closePeriod(self::PERIOD);
        $engine->closePeriod(self::PERIOD); // ⓘ আবার — দুবার নয়
        $this->assertSame(1, CommissionLine::query()->where('professional_id', $renter->id)->where('source', 'rent')->count());
        $this->assertSame('5000.0000', bcsub($this->balance(StandardChart::RENT_RECEIVABLE), $receivable, 4));
        $this->assertSame('-5000.0000', bcsub($this->balance(StandardChart::RENT_INCOME), $income, 4));

        $statement = route('beauty.commission.statement', ['professional' => $renter->id, 'period' => self::PERIOD]);
        $this->get($statement)->assertOk()->assertSee('data-rent-form', false)->assertSee(\App\Core\Support\Money::format('5000'), false);

        $collect = fn (string $amount) => $this->post(route('beauty.commission.rent', ['professional' => $renter->id]), ['amount' => $amount, 'money_account_id' => $cash, 'period' => self::PERIOD]);
        $collect('2000')->assertSessionHasNoErrors();
        $collect('4000')->assertSessionHasErrors('period'); // ⓘ বাকি ৩০০০-এর বেশি
        $collect('3000')->assertSessionHasNoErrors();
        $collect('1')->assertSessionHasErrors('period'); // ⓘ কিছুই বাকি নেই

        $this->assertSame('0.0000', bcsub($this->balance(StandardChart::RENT_RECEIVABLE), $receivable, 4));
        $this->assertSame('0.0000', bcadd((string) CommissionLine::query()->where('professional_id', $renter->id)->where('source', 'rent')->sum('amount'), '0', 4));
        $this->get($statement)->assertOk()->assertDontSee('data-rent-form', false);

        // ⓘ কর্মীর কাছে ভাড়া নয়
        $staff = Professional::query()->create(['display_name' => 'Rumi (staff)', 'engagement' => 'staff']);
        PayTerm::query()->create(['professional_id' => $staff->id]);
        $this->post(route('beauty.commission.rent', ['professional' => $staff->id]), ['amount' => '10', 'money_account_id' => $cash])->assertSessionHasErrors('period');
    }
}
