<?php

declare(strict_types=1);

namespace Tests\Feature\Modules\Accounts;

use App\Core\Engines\Posting\PostingEngine;
use App\Core\Services\SettingsService;
use App\Core\Support\CompanyContext;
use App\Core\Support\DocumentStatus;
use App\Models\Company;
use App\Models\FinancialYear;
use App\Models\LedgerEntry;
use App\Models\User;
use App\Modules\Accounts\Models\Account;
use App\Modules\Accounts\Models\AssetCategory;
use App\Modules\Accounts\Models\FixedAsset;
use App\Modules\Accounts\Models\Voucher;
use App\Modules\Accounts\Services\AssetCategoryService;
use App\Modules\Accounts\Services\AssetEventService;
use App\Modules\Accounts\Services\AssetTaxService;
use App\Modules\Accounts\Services\DeferredTaxService;
use App\Modules\Accounts\Services\FinancialStatements;
use App\Modules\Accounts\Services\FixedAssetService;
use App\Modules\Accounts\Services\StandardChart;
use App\Modules\Accounts\Services\VoucherService;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

/**
 * Deferred tax (IAS 12; [[DeferredTaxService]], 2 Jan 2027).
 *
 * The scene: a generator of 120,000, five years in the books (96,000 left after a year), 40% a year for tax (72,000 left).
 * The gap of 24,000 at a 25% rate is a deferred tax liability of 6,000.
 *
 * Claims: off until a rate is set; only the change is booked and only once; the liability, the asset and the expense sit on
 * their own lines of the statements; an asset is not booked unless the company turned it on; tax on a revaluation goes to
 * equity, not to profit; a running year is refused.
 */
final class TheBooksAndTheTaxManDisagreeForAWhileTest extends TestCase
{
    use RefreshDatabase;

    private const YEAR_END = '2027-06-30';

    private FixedAsset $generator;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DemoSeeder::class);
        $company = Company::query()->where('code', 'TDEPOT')->firstOrFail();
        CompanyContext::set($company->id, $company->defaultBranch()?->id);
        $this->actingAs(User::query()->where('email', 'owner@abos.test')->firstOrFail());
        app(StandardChart::class)->install();
        Carbon::setTestNow('2027-07-20 10:00:00');

        foreach (['2026-07-01' => self::YEAR_END, '2027-07-01' => '2028-06-30'] as $from => $to) {
            FinancialYear::forDate($to) ?? FinancialYear::query()->create([
                'company_id' => $company->id, 'name' => substr($from, 0, 4).'-'.substr($to, 0, 4), 'starts_on' => $from, 'ends_on' => $to]);
        }

        $assets = app(FixedAssetService::class);
        $this->generator = $assets->register([
            'category_id' => $this->category()->id, 'name' => 'Generator', 'acquired_on' => '2026-07-01', 'cost' => '120000', 'salvage' => '0',
            'method' => FixedAsset::STRAIGHT_LINE, 'life_months' => 60, 'funded_by' => FixedAssetService::FUNDED_ALREADY,
        ]);

        for ($month = Carbon::parse('2026-07-01'); $month->lte(self::YEAR_END); $month->addMonthNoOverflow()) {
            $assets->depreciate($this->generator->fresh(), $month->toDateString());
        }

        app(SettingsService::class)->set(DeferredTaxService::RATE, 25);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    public function test_nothing_is_booked_until_the_company_sets_its_rate(): void
    {
        app(SettingsService::class)->set(DeferredTaxService::RATE, 0);

        $this->get(route('accounts.asset.deferred_tax'))->assertOk()->assertSee('data-deferred-off', false)->assertDontSee('data-deferred-draft', false);
        $this->post(route('accounts.asset.deferred_tax.draft'), ['as_of' => self::YEAR_END])->assertSessionHasErrors('as_of');
        $this->assertSame(0, $this->journals());
    }

    public function test_the_gap_times_the_rate_is_booked_once_and_shows_on_its_own_lines(): void
    {
        $this->assertSame('96000.00', $this->row('assets')['book']);
        $this->assertSame('72000.00', $this->row('assets')['tax_base']);
        $this->get(route('accounts.asset.deferred_tax'))->assertOk()->assertSee('data-deferred-draft', false)->assertSee('6,000.00');

        $this->post(route('accounts.asset.deferred_tax.draft'), ['as_of' => '2027-01-15'])->assertSessionHasNoErrors()->assertRedirect();
        $voucher = $this->draftJournal();
        $this->assertSame(self::YEAR_END, $voucher->trx_date->toDateString(), 'any day of the year means its last day');
        $this->assertMoney('0', $this->net(StandardChart::DEFERRED_TAX_LIABILITY), 'a draft is not in the books');
        $this->post(route('accounts.asset.deferred_tax.draft'), ['as_of' => self::YEAR_END])->assertSessionHasErrors('as_of');

        app(VoucherService::class)->post($voucher);
        $this->assertMoney('-6000', $this->net(StandardChart::DEFERRED_TAX_LIABILITY));
        $this->assertMoney('6000', $this->net(StandardChart::DEFERRED_TAX_EXPENSE));
        $this->get(route('accounts.asset.deferred_tax'))->assertOk()->assertDontSee('data-deferred-draft', false);
        $this->post(route('accounts.asset.deferred_tax.draft'), ['as_of' => self::YEAR_END])->assertSessionHasErrors('as_of');
        $this->assertSame(1, $this->journals());

        $pl = app(FinancialStatements::class)->profitOrLoss('2026-07-01', self::YEAR_END);
        $this->assertMoney('-6000', $pl['totals']['income_tax']['now'], 'under profit before tax, not among operating costs');
        $sheet = app(FinancialStatements::class)->position(self::YEAR_END);
        $this->assertTrue($sheet['agrees']);
        $this->assertMoney('6000', collect($sheet['liabilities']['non_current'])->firstWhere('label', $this->accountName(StandardChart::DEFERRED_TAX_LIABILITY))['now']);
    }

    public function test_an_allowance_lowers_it_and_an_asset_waits_for_the_companys_own_yes(): void
    {
        $this->allow('10000');
        $this->assertSame('-10000.00', $this->row('loss_allowance')['difference']);
        $this->assertSame('3500.00', $this->position()['net']);

        $this->allow('30000');
        $position = $this->position();
        $this->assertSame('-4000.00', $position['net'], '(24,000 - 40,000) x 25%');
        $this->assertSame('4000.00', $position['not_taken']);
        $this->assertTrue($position['nothing_to_book']);
        $this->get(route('accounts.asset.deferred_tax'))->assertOk()->assertSee('data-deferred-not-taken', false);

        app(SettingsService::class)->set(DeferredTaxService::TAKE_ASSET, true);
        app(VoucherService::class)->post(app(DeferredTaxService::class)->draft(self::YEAR_END));
        $this->assertMoney('4000', $this->net(StandardChart::DEFERRED_TAX_ASSET));
        $this->assertMoney('-4000', $this->net(StandardChart::DEFERRED_TAX_EXPENSE));
        $sheet = app(FinancialStatements::class)->position(self::YEAR_END);
        $this->assertTrue($sheet['agrees']);
        $this->assertMoney('4000', collect($sheet['assets']['non_current'])->firstWhere('label', $this->accountName(StandardChart::DEFERRED_TAX_ASSET))['now'], 'never a current asset');
    }

    public function test_unused_losses_are_counted_as_written(): void
    {
        $this->assertSame('1000.00', app(DeferredTaxService::class)->position(self::YEAR_END, '20000')['net']);
        $this->get(route('accounts.asset.deferred_tax', ['tax_losses' => '-5']))->assertSessionHasErrors('tax_losses');
    }

    public function test_the_tax_on_a_revaluation_goes_to_equity(): void
    {
        app(SettingsService::class)->set(AssetEventService::REVALUATION, true);
        $surplus = $this->account('3410', 'Revaluation surplus', Account::EQUITY, Account::CREDIT);
        app(AssetEventService::class)->revalue($this->generator->fresh(), ['amount' => '130000', 'account_id' => $surplus, 'happened_on' => self::YEAR_END, 'reason' => 'Valuer']);

        app(VoucherService::class)->post(app(DeferredTaxService::class)->draft(self::YEAR_END));
        $this->assertMoney('-14500', $this->net(StandardChart::DEFERRED_TAX_LIABILITY), '(130,000 - 72,000) x 25%');
        $this->assertMoney('8500', $this->net(StandardChart::DEFERRED_TAX_ON_SURPLUS), '34,000 x 25%');
        $this->assertMoney('6000', $this->net(StandardChart::DEFERRED_TAX_EXPENSE), 'profit carries only its own part');
        $this->assertMoney('25500', app(FinancialStatements::class)->profitOrLoss('2026-07-01', self::YEAR_END)['totals']['oci']['now'], 'the surplus after tax');
    }

    public function test_a_year_still_running_is_refused_and_assets_without_a_rate_are_named(): void
    {
        try {
            app(DeferredTaxService::class)->position('2027-07-10');
            $this->fail('a running year was calculated');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('as_of', $e->errors());
        }

        AssetCategory::query()->where('code', 'GEN')->sole()->update(['tax_rate' => null]);
        $position = $this->position();
        $this->assertGreaterThanOrEqual(1, $position['without_rate']);
        $this->assertSame('0.00', $position['net']);
    }

    /** @return array<string, mixed> */
    private function position(): array
    {
        return app(DeferredTaxService::class)->position(self::YEAR_END);
    }

    /** @return array<string, string> */
    private function row(string $key): array
    {
        return collect($this->position()['rows'])->firstWhere('key', $key);
    }

    private function allow(string $amount): void
    {
        app(PostingEngine::class)->post(sourceType: 'journal_voucher', sourceId: 900000 + (int) $amount, trxDate: self::YEAR_END, lines: [
            ['account_id' => StandardChart::accountFor(StandardChart::IMPAIRMENT_LOSS)->id, 'debit' => $amount],
            ['account_id' => StandardChart::accountFor(StandardChart::LOSS_ALLOWANCE)->id, 'credit' => $amount],
        ]);
    }

    private function journals(): int
    {
        return Voucher::query()->whereHas('lines', fn ($q) => $q->where('account_id', StandardChart::accountFor(StandardChart::DEFERRED_TAX_EXPENSE)->id))->count();
    }

    private function draftJournal(): Voucher
    {
        return Voucher::query()->whereHas('lines', fn ($q) => $q->where('account_id', StandardChart::accountFor(StandardChart::DEFERRED_TAX_EXPENSE)->id))->sole();
    }

    private function category(): AssetCategory
    {
        return app(AssetCategoryService::class)->create([
            'code' => 'GEN', 'name_en' => 'Generators', 'name_bn' => 'জেনারেটর',
            'asset_account_id' => Account::query()->postable()->where('code', '1203')->value('id'),
            'accumulated_account_id' => StandardChart::accountFor(StandardChart::ACCUMULATED_DEPRECIATION)->id,
            'expense_account_id' => StandardChart::accountFor(StandardChart::DEPRECIATION_EXPENSE)->id,
            'gain_account_id' => StandardChart::accountFor(StandardChart::ASSET_DISPOSAL_GAIN)->id,
            'loss_account_id' => StandardChart::accountFor(StandardChart::ASSET_DISPOSAL_LOSS)->id,
            'method' => FixedAsset::STRAIGHT_LINE, 'life_months' => 60, 'residual_percent' => '0',
            'tax_method' => AssetTaxService::REDUCING, 'tax_rate' => '40',
        ]);
    }

    private function account(string $code, string $name, string $type, string $nature): int
    {
        return (int) Account::query()->create([
            'company_id' => CompanyContext::id(), 'code' => $code, 'name_en' => $name, 'name_bn' => $name,
            'parent_id' => null, 'type' => $type, 'nature' => $nature, 'is_group' => false,
            'is_active' => true, 'status' => DocumentStatus::CONFIRMED,
        ])->id;
    }

    private function accountName(string $code): string
    {
        return StandardChart::accountFor($code)->name();
    }

    private function net(string $code): string
    {
        return (string) LedgerEntry::query()->where('account_id', StandardChart::accountFor($code)->id)->selectRaw('COALESCE(SUM(debit - credit), 0) as n')->value('n');
    }

    private function assertMoney(string $expected, string $actual, string $why = ''): void
    {
        $this->assertSame(0, bccomp($expected, $actual, 2), trim($why.' expected '.$expected.', got '.$actual));
    }
}
