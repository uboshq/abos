<?php

declare(strict_types=1);

namespace Tests\Feature\Modules\Finance;

use App\Core\Services\SettingsService;
use App\Core\Support\CompanyContext;
use App\Core\Support\DocumentStatus;
use App\Models\Company;
use App\Models\LedgerEntry;
use App\Models\User;
use App\Modules\Accounts\Models\Account;
use App\Modules\Accounts\Services\CashTillService;
use App\Modules\Accounts\Services\FinancialStatements;
use App\Modules\Accounts\Services\StandardChart;
use App\Modules\Accounts\Services\VoucherService;
use App\Modules\Finance\Models\Lease;
use App\Modules\Finance\Models\LeaseMonth;
use App\Modules\Finance\Models\RentalAccrual;
use App\Modules\Finance\Models\RentalContract;
use App\Modules\Finance\Services\LeaseService;
use App\Modules\Finance\Services\RentalAccrualService;
use App\Modules\Finance\Services\RentalContractService;
use App\Modules\Finance\Support\LeaseMath;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Validation\ValidationException;
use Tests\Concerns\PutsMoneyInTheTill;
use Tests\TestCase;

/**
 * A long rental shown as a right-of-use asset and a lease liability (IFRS 16; [[LeaseService]], 2 Jan 2027).
 *
 * Claims: off by default and the rent stays an expense; the figures are the standard's (10,000 a month, 24 months, 12% a year,
 * paid at the start = 214,558.21); a month moves rent out of expense once, in order, and only when that rent is in the books;
 * a changed rent is measured again; an early end leaves nothing behind; a voucher is not cancelled behind the lease's back;
 * the cash paid moves to financing and the cash flow still agrees.
 */
final class ALongRentalIsShownAsALeaseTest extends TestCase
{
    use PutsMoneyInTheTill;
    use RefreshDatabase;

    private Company $company;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DemoSeeder::class);
        $this->company = Company::query()->where('code', 'TDEPOT')->firstOrFail();
        CompanyContext::set($this->company->id, $this->company->defaultBranch()?->id);
        $this->actingAs(User::query()->where('email', 'owner@abos.test')->firstOrFail());
        app(StandardChart::class)->install();
        app(CashTillService::class)->ensurePrimaryTill();
        Carbon::setTestNow(now()->startOfMonth()->addDays(9));
        $this->putMoneyIn($this->cash(), '1000000', $this->month(-3)->toDateString());
        app(SettingsService::class)->set(LeaseService::SWITCH, true);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    public function test_the_figures_are_the_standards_and_close_to_zero(): void
    {
        $rents = array_fill(0, 24, '10000');
        $this->assertSame('214558.21', LeaseMath::presentValue($rents, '12', LeaseMath::START));
        $this->assertSame('212433.87', LeaseMath::presentValue($rents, '12', LeaseMath::END));
        $this->assertSame('240000.00', LeaseMath::presentValue($rents, '0', LeaseMath::END));

        foreach (LeaseMath::PAYS_AT as $paysAt) {
            $asset = LeaseMath::presentValue($rents, '12', $paysAt);
            $rows = LeaseMath::months($rents, '12', $paysAt, $asset);
            $this->assertCount(24, $rows);
            $this->assertSame('0.00', $rows[23]['closing']);
            $this->assertSame($asset, array_reduce($rows, fn ($s, $r) => bcadd($s, $r['depreciation'], 2), '0'));
            $this->assertSame(bcsub('240000', $asset, 2), array_reduce($rows, fn ($s, $r) => bcadd($s, $r['interest'], 2), '0'), 'rent = asset + interest');
            $this->assertLessThan(0.1, abs((float) $rows[23]['interest'] - ($paysAt === LeaseMath::END ? 99.01 : 0)), 'rounding stays within paisas');
        }
    }

    public function test_it_is_off_by_default_and_a_short_contract_stays_an_expense(): void
    {
        $settings = (require app_path('Modules/Finance/module.php'))['settings'];
        $this->assertFalse(collect($settings)->firstWhere('key', LeaseService::SWITCH)['default']);

        $contract = $this->open();
        $short = $this->open('Short Landlord', 12);
        $this->get(route('finance.rental.show', $contract))->assertOk()->assertSee('data-lease-link', false);
        $this->post(route('finance.lease.recognise', $short), $this->ask())->assertSessionHasErrors('lease_from');

        app(SettingsService::class)->set(LeaseService::SWITCH, false);
        $this->get(route('finance.rental.show', $contract))->assertOk()->assertDontSee('data-lease-link', false);
        $this->get(route('finance.lease.show', $contract))->assertOk()->assertSee('data-lease-off', false)->assertDontSee('data-lease-look', false);
        $this->post(route('finance.lease.recognise', $contract), $this->ask())->assertSessionHasErrors('lease_from');
        $this->assertSame(0, Lease::query()->count());
    }

    public function test_it_is_looked_at_first_then_put_in_the_books_once(): void
    {
        $contract = $this->open();
        $this->get(route('finance.lease.show', [$contract, ...$this->ask()]))->assertOk()->assertSee('data-lease-start', false)->assertSee('2,14,558.21');
        $this->assertSame(0, Lease::query()->count(), 'looking writes nothing');

        $this->post(route('finance.lease.recognise', $contract), $this->ask())->assertSessionHasNoErrors();
        $this->post(route('finance.lease.recognise', $contract), $this->ask())->assertSessionHasErrors('lease_from');
        $this->assertSame(24, LeaseMonth::query()->count());
        $this->assertMoney('214558.21', $this->net(StandardChart::RIGHT_OF_USE_ASSET));
        $this->assertMoney('-214558.21', $this->net(StandardChart::LEASE_LIABILITY));
        $this->get(route('finance.lease.index'))->assertOk()->assertSee('Long Landlord');
        $this->get(route('finance.lease.show', $contract))->assertOk()->assertSee('data-lease-end', false);
    }

    public function test_a_month_waits_for_its_rent_then_moves_it_out_of_expense_once(): void
    {
        $contract = $this->open();
        $lease = $this->recognise($contract);

        $waiting = app(LeaseService::class)->run($this->month(-1));
        $this->assertSame(0, $waiting['booked']);
        $this->assertCount(1, $waiting['failed'], 'the rent is not in the expenses yet');

        $this->accrue(-2);
        $this->accrue(-1);
        $this->assertSame(['booked' => 2, 'failed' => []], app(LeaseService::class)->run($this->month(-1)));
        $this->assertSame(['booked' => 0, 'failed' => []], app(LeaseService::class)->run($this->month(-1)));
        $this->assertMoney('0', $this->netOf((int) $contract->expense_account_id), 'no rent left in the expenses');

        // month 1: (214,558.21 - 10,000) x 1% = 2,045.58; month 2: (206,603.79 - 10,000) x 1% = 1,966.04
        $this->assertMoney('4011.62', $this->net(StandardChart::INTEREST_EXPENSE));
        $this->assertMoney('-198569.83', $this->net(StandardChart::LEASE_LIABILITY));
        $this->assertMoney('-17879.86', $this->net(StandardChart::RIGHT_OF_USE_DEPRECIATION));
        $fresh = Lease::query()->findOrFail($lease->id);
        $this->assertSame('198569.83', $fresh->liabilityNow());
        $this->assertSame('196678.35', $fresh->assetNow());

        try {
            app(LeaseService::class)->run($this->month(0));
            $this->fail('a month that is not over was booked');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('month', $e->errors());
        }
    }

    public function test_a_changed_rent_stops_the_month_until_the_lease_is_measured_again(): void
    {
        $contract = $this->open();
        $lease = $this->recognise($contract);
        $this->accrue(-2);
        app(LeaseService::class)->run($this->month(-2));
        app(RentalContractService::class)->reviseTerms($contract->fresh(), ['monthly_rent' => '12000', 'effective_from' => $this->month(-1)->format('Y-m')]);
        $this->accrue(-1);
        $this->assertCount(1, app(LeaseService::class)->run($this->month(-1))['failed'], 'the books say 12,000, the lease 10,000');

        $this->post(route('finance.lease.remeasure', $contract), ['from' => $this->month(0)->format('Y-m'), 'annual_rate' => '12'])->assertSessionHasErrors('from');
        $this->post(route('finance.lease.remeasure', $contract), ['from' => $this->month(-1)->format('Y-m'), 'annual_rate' => '12'])->assertSessionHasNoErrors();

        $expected = LeaseMath::presentValue(array_fill(0, 23, '12000'), '12', LeaseMath::START);
        $this->assertMoney('-'.$expected, $this->net(StandardChart::LEASE_LIABILITY));
        $this->assertSame(['booked' => 1, 'failed' => []], app(LeaseService::class)->run($this->month(-1)));
        $fresh = Lease::query()->findOrFail($lease->id);
        $this->assertBooksAgree($fresh);
        $left = $fresh->months->reject(fn (LeaseMonth $m) => $m->isBooked())->reduce(fn ($s, $m) => bcadd($s, $m->depreciation, 2), '0');
        $this->assertSame($fresh->assetNow(), $left, 'the asset wears to zero');

        // a smaller rent lowers both sides
        app(RentalContractService::class)->reviseTerms($contract->fresh(), ['monthly_rent' => '5000', 'effective_from' => $this->month(0)->format('Y-m')]);
        $this->post(route('finance.lease.remeasure', $contract), ['from' => $this->month(0)->format('Y-m'), 'annual_rate' => '10'])->assertSessionHasNoErrors();
        $this->assertBooksAgree(Lease::query()->findOrFail($lease->id));
    }

    public function test_an_early_end_leaves_nothing_and_the_contract_waits_for_it(): void
    {
        $contract = $this->open();
        $this->recognise($contract);
        $this->accrue(-2);
        $this->accrue(-1);
        app(LeaseService::class)->run($this->month(-2));

        $this->post(route('finance.lease.end', $contract), ['ended_on' => now()->toDateString()])->assertSessionHasErrors('ended_on');
        app(LeaseService::class)->run($this->month(-1));

        try {
            app(RentalContractService::class)->close($contract->fresh(), ['closed_on' => now()->toDateString()]);
            $this->fail('the contract closed while its lease stayed in the books');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('closed_on', $e->errors());
        }

        $this->post(route('finance.lease.end', $contract), ['ended_on' => now()->toDateString()])->assertSessionHasNoErrors();
        foreach ([StandardChart::RIGHT_OF_USE_ASSET, StandardChart::RIGHT_OF_USE_DEPRECIATION, StandardChart::LEASE_LIABILITY] as $code) {
            $this->assertMoney('0', $this->net($code));
        }
        $this->assertMoney('-1891.48', $this->net(StandardChart::ASSET_DISPOSAL_GAIN), 'the liability was larger than the asset: a gain');
        $this->assertSame(Lease::ENDED, Lease::query()->sole()->status);
    }

    public function test_the_last_month_ends_the_lease_by_itself(): void
    {
        $contract = $this->open('Ending Landlord', 24, -24);
        $lease = app(LeaseService::class)->recognise($contract, ['from' => $this->month(-2), 'annual_rate' => '12', 'pays_at' => LeaseMath::START]);
        $this->assertCount(2, $lease->months);
        $this->accrue(-2);
        $this->accrue(-1);
        $this->assertSame(2, app(LeaseService::class)->run($this->month(-1))['booked']);
        $this->assertSame(Lease::ENDED, $lease->fresh()?->status);
        foreach ([StandardChart::RIGHT_OF_USE_ASSET, StandardChart::RIGHT_OF_USE_DEPRECIATION, StandardChart::LEASE_LIABILITY] as $code) {
            $this->assertMoney('0', $this->net($code));
        }
    }

    public function test_a_voucher_is_not_cancelled_behind_the_leases_back(): void
    {
        $contract = $this->open();
        $lease = $this->recognise($contract);
        $this->accrue(-2);
        $this->accrue(-1);
        app(LeaseService::class)->run($this->month(-1));
        $months = LeaseMonth::query()->whereNotNull('voucher_id')->orderBy('for_month')->with('voucher')->get();
        $rent = RentalAccrual::query()->orderByDesc('for_month')->firstOrFail()->voucher;

        foreach (['the lease itself' => $lease->voucher, 'an older month' => $months[0]->voucher, 'the rent of a booked month' => $rent] as $what => $voucher) {
            try {
                app(VoucherService::class)->cancel($voucher, 'by mistake');
                $this->fail('cancelled alone: '.$what);
            } catch (ValidationException $e) {
                $this->assertArrayHasKey('cancel_reason', $e->errors(), $what);
            }
        }

        app(VoucherService::class)->cancel($months[1]->voucher, 'by mistake');
        $this->assertNull($months[1]->fresh()?->voucher_id);
        $this->assertSame(['booked' => 1, 'failed' => []], app(LeaseService::class)->run($this->month(-1)), 'the last month can be booked again');
        $this->assertBooksAgree(Lease::query()->findOrFail($lease->id));
    }

    public function test_the_rent_paid_moves_to_financing_and_the_cash_flow_still_agrees(): void
    {
        $contract = $this->open();
        $this->recognise($contract);
        $this->accrue(-2);
        app(RentalContractService::class)->adjustMonth($contract->fresh(), ['for_month' => $this->month(-2)->toDateString(), 'paid_on' => now()->toDateString(), 'money_account_id' => $this->cash()->id]);
        $statements = app(FinancialStatements::class);
        $before = $statements->cashFlow($this->month(-3)->toDateString(), now()->toDateString(), null);
        app(LeaseService::class)->run($this->month(-2));
        $after = $statements->cashFlow($this->month(-3)->toDateString(), now()->toDateString(), null);

        $this->assertSame(0, bccomp(bcadd($before['operating'], '10000', 2), $after['operating'], 2), 'out of operating');
        $this->assertSame(0, bccomp(bcsub($before['financing_total'], '10000', 2), $after['financing_total'], 2), 'into financing');
        $this->assertSame(0, bccomp($before['change'], $after['change'], 2));
        $this->assertSame(0, bccomp($after['gap'], '0', 2));
        $this->assertTrue($after['direct_agrees']);
    }

    /** @return array<string, string> */
    private function ask(): array
    {
        return ['lease_from' => $this->month(-2)->format('Y-m'), 'annual_rate' => '12', 'pays_at' => 'start'];
    }

    private function recognise(RentalContract $contract): Lease
    {
        return app(LeaseService::class)->recognise($contract, ['from' => $this->month(-2), 'annual_rate' => '12', 'pays_at' => LeaseMath::START]);
    }

    private function accrue(int $month): void
    {
        $done = app(RentalAccrualService::class)->run($this->month($month));
        $this->assertSame([], $done['failed']);
    }

    private function open(string $who = 'Long Landlord', int $months = 24, int $from = -2): RentalContract
    {
        return app(RentalContractService::class)->open([
            'counterparty' => $who, 'deposit_amount' => '0', 'monthly_rent' => '10000', 'monthly_adjustment' => '0',
            'term_months' => $months, 'starts_on' => $this->month($from)->toDateString(), 'money_account_id' => $this->cash()->id,
        ])->fresh();
    }

    private function assertBooksAgree(Lease $lease): void
    {
        $this->assertMoney(bcmul($lease->liabilityNow(), '-1', 2), $this->net(StandardChart::LEASE_LIABILITY), 'liability: page and books');
        $this->assertMoney($lease->assetNow(), bcadd($this->net(StandardChart::RIGHT_OF_USE_ASSET), $this->net(StandardChart::RIGHT_OF_USE_DEPRECIATION), 4), 'asset: page and books');
    }

    private function month(int $offset): Carbon
    {
        return now()->copy()->startOfMonth()->addMonthsNoOverflow($offset);
    }

    private function cash(): Account
    {
        return Account::query()->where('money_kind', Account::CASH)->where('is_group', false)->where('status', DocumentStatus::CONFIRMED)->orderBy('code')->firstOrFail();
    }

    private function net(string $code): string
    {
        return $this->netOf((int) StandardChart::accountFor($code)->id);
    }

    private function netOf(int $account): string
    {
        return (string) LedgerEntry::query()->where('account_id', $account)->selectRaw('COALESCE(SUM(debit - credit), 0) as n')->value('n');
    }

    private function assertMoney(string $expected, string $actual, string $why = ''): void
    {
        $this->assertSame(0, bccomp($expected, $actual, 2), trim($why.' expected '.$expected.', got '.$actual));
    }
}
