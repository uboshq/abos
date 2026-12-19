<?php

declare(strict_types=1);

namespace Tests\Feature\Beauty;

use App\Core\Support\CompanyContext;
use App\Models\Branch;
use App\Models\Company;
use App\Models\LedgerEntry;
use App\Models\User;
use App\Modules\Accounts\Models\Voucher;
use App\Modules\Accounts\Services\StandardChart;
use App\Modules\Beauty\Models\Franchise\CrossRedemption;
use App\Modules\Beauty\Models\Franchise\FranchiseAgreement;
use App\Modules\Beauty\Models\Franchise\Inspection;
use App\Modules\Beauty\Models\Franchise\InspectionChecklist;
use App\Modules\Beauty\Models\Franchise\RoyaltyRun;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * ⭐ বিউটি ফ্র্যাঞ্চাইজের পর্দা ([[FranchiseOpsController]]):
 *   ক্রস-রিডেম্পশন — চুক্তির হারে পাওনা, মাসের বিবরণী একবারই, ছাপায় দুই কোম্পানির সই; নিজের কোম্পানিতে রিডেম্পশন না;
 *   পরিদর্শন — ভার ধরে স্কোর, সব প্রশ্নের উত্তর লাগে, ফ্র্যাঞ্চাইজির শাখাও বাছা যায়;
 *   রয়্যালটির বিবরণী ছাপা, অন্য চুক্তির রানে 404; অনুমোদিত মাস দুই খাতায় চালান — একবারই, ভ্যাট আর কাটা করসহ।
 */
final class ARedemptionElsewhereEndsInASignedStatementTest extends TestCase
{
    use RefreshDatabase;

    private Company $other;

    private FranchiseAgreement $agreement;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DemoSeeder::class);
        $company = Company::query()->where('code', 'TDEPOT')->firstOrFail();
        CompanyContext::set($company->id, $company->defaultBranch()?->id);
        app(\App\Core\Services\SettingsService::class)->set('beauty.enabled', true);
        $this->actingAs(User::query()->where('email', 'owner@abos.test')->firstOrFail());
        $this->other = Company::query()->whereKeyNot($company->id)->where('is_active', true)->orderBy('id')->firstOrFail();
        $this->agreement = FranchiseAgreement::query()->create(['franchisee_company_id' => $this->other->id, 'document_no' => 'FA-T-1', 'type' => 'unit',
            'royalty' => ['mode' => 'percent', 'percent' => '6', 'redemption_percent' => '80'], 'starts_on' => now()->subYear()->toDateString(), 'state' => 'active']);
    }

    public function test_a_redemption_at_the_partner_shop_is_owed_at_the_agreed_rate_and_settles_into_one_printed_statement(): void
    {
        $period = now()->format('Y-m');
        $this->get(route('beauty.franchise.redemptions'))->assertOk()->assertSee('data-redeem-form', false);

        $this->post(route('beauty.franchise.redemptions.store'), ['to_company_id' => $this->other->id, 'kind' => 'package', 'reference' => 'PKG-7',
            'value' => '1500', 'redeemed_on' => today()->toDateString()])->assertRedirect(route('beauty.franchise.redemptions'));
        $this->post(route('beauty.franchise.redemptions.store'), ['to_company_id' => $this->other->id, 'kind' => 'gift',
            'value' => '500', 'redeemed_on' => today()->toDateString()])->assertSessionHasNoErrors();
        $this->assertSame('1200.0000', (string) CrossRedemption::query()->where('reference', 'PKG-7')->value('payable'));

        // ⓘ নিজের কোম্পানি তালিকায় নেই — বেছে নেওয়া যায় না
        $this->post(route('beauty.franchise.redemptions.store'), ['to_company_id' => CompanyContext::id(), 'kind' => 'gift', 'value' => '10',
            'redeemed_on' => today()->toDateString()])->assertSessionHasErrors('to_company_id');

        $settled = $this->post(route('beauty.franchise.redemptions.settle'), ['to_company_id' => $this->other->id, 'period' => $period]);
        $no = (string) CrossRedemption::query()->value('statement_no');
        $this->assertNotSame('', $no);
        $settled->assertRedirect(route('beauty.franchise.redemptions.statement', ['statement' => $no]));
        $this->assertSame(0, CrossRedemption::query()->whereNull('settled_at')->count());

        $this->post(route('beauty.franchise.redemptions.settle'), ['to_company_id' => $this->other->id, 'period' => $period])->assertSessionHasErrors('period');

        $this->get(route('beauty.franchise.redemptions.statement', ['statement' => $no]))->assertOk()->assertSee('data-redemption-statement', false);
        $this->get(route('beauty.franchise.redemptions.statement', ['statement' => $no, 'print' => 1]))->assertOk()
            ->assertSee('data-redemption-signatures', false)->assertSee(\App\Core\Support\Money::format('1600'), false);
    }

    public function test_an_inspection_is_scored_by_weight_and_every_question_must_be_answered(): void
    {
        $this->post(route('beauty.franchise.checklists.store'), ['name' => 'Shop floor', 'items' => "Floor clean | 3\nTools sterilised\n\nPrices shown"])
            ->assertRedirect(route('beauty.franchise.inspections'));
        $list = InspectionChecklist::query()->where('name', 'Shop floor')->firstOrFail();
        $this->assertCount(3, (array) $list->items);
        $this->assertSame(['3.00', '1', '1'], array_column((array) $list->items, 'weight'));

        $branch = Branch::acrossAllCompanies()->where('company_id', $this->other->id)->value('id') ?? CompanyContext::branchId();
        $this->get(route('beauty.franchise.inspections.create', ['checklist' => $list->id]))->assertOk()->assertSee('data-inspection-form', false);

        $this->post(route('beauty.franchise.inspections.store'), ['checklist_id' => $list->id, 'branch_id' => $branch, 'answers' => [0 => '1', 1 => '0']])
            ->assertSessionHasErrors('answers');

        $this->post(route('beauty.franchise.inspections.store'), ['checklist_id' => $list->id, 'branch_id' => $branch, 'agreement_id' => $this->agreement->id,
            'answers' => [0 => '1', 1 => '0', 2 => '1'], 'note' => 'Prices on the wall'])->assertSessionHasNoErrors();
        $done = Inspection::query()->latest('id')->firstOrFail();
        $this->assertSame('80.00', (string) $done->score); // (৩ + ১) ÷ ৫

        $this->get(route('beauty.franchise.inspection', ['inspection' => $done->id]))->assertOk()->assertSee('data-inspection-score', false);
        $this->get(route('beauty.franchise.inspections'))->assertOk()->assertSee('data-inspection-average', false);

        $this->post(route('beauty.franchise.checklists.toggle', ['checklist' => $list->id]))->assertRedirect();
        $this->get(route('beauty.franchise.inspections.create', ['checklist' => $list->id]))->assertNotFound();
    }

    /** ⭐ পরিদর্শনে শাখার দেয়াল (CO, ১৯ ডিসেম্বর): এক শাখার মানুষ অন্য শাখার পরিদর্শন দেখেন না, লেখেন না; ফ্র্যাঞ্চাইজের মালিক সব দেখেন */
    public function test_an_inspection_of_another_branch_is_hidden_from_a_one_branch_person_but_not_from_the_franchise_owner(): void
    {
        $company = (int) CompanyContext::id();
        $home = (int) CompanyContext::branchId();
        $away = (int) Branch::query()->withoutGlobalScopes()->where('company_id', $company)->whereKeyNot($home)->orderBy('id')->value('id');
        $this->assertGreaterThan(0, $away, 'ডেমোতে দ্বিতীয় শাখা নেই।');
        $list = InspectionChecklist::query()->create(['name' => 'Wall list', 'items' => [['text' => 'Clean', 'weight' => '1']], 'active' => true]);
        $there = Inspection::query()->forceCreate(['company_id' => $company, 'checklist_id' => $list->id, 'branch_id' => $away, 'answers' => [], 'score' => '50.00',
            'note' => 'AWAY-INSPECTION', 'inspected_at' => now()]);

        $clerk = User::factory()->create(['current_company_id' => $company]);
        $clerk->companies()->attach($company, ['is_active' => true]);
        \App\Models\UserDataScope::query()->create(['company_id' => $company, 'user_id' => $clerk->id, 'scope_type' => \App\Models\UserDataScope::BRANCH, 'scope_id' => $home]);
        app(\App\Core\Services\DataScope::class)->forget();
        foreach (['beauty.view', 'beauty.franchise.view', 'beauty.inspection.manage', 'beauty.franchise.manage'] as $key) {
            \Spatie\Permission\Models\Permission::findOrCreate($key, 'web');
        }
        $clerk->givePermissionTo(['beauty.view', 'beauty.franchise.view', 'beauty.inspection.manage']);
        $this->actingAs($clerk);

        $this->get(route('beauty.franchise.inspection', ['inspection' => $there->id]))->assertNotFound();
        $this->get(route('beauty.franchise.inspections'))->assertOk()->assertDontSee('AWAY-INSPECTION');
        $this->post(route('beauty.franchise.inspections.store'), ['checklist_id' => $list->id, 'branch_id' => $away, 'answers' => [0 => '1']])->assertNotFound();

        $clerk->givePermissionTo('beauty.franchise.manage');
        $this->get(route('beauty.franchise.inspection', ['inspection' => $there->id]))->assertOk();
        $this->get(route('beauty.franchise.inspections'))->assertOk()->assertSee('AWAY-INSPECTION');
    }

    public function test_the_royalty_statement_prints_with_both_signatures_and_only_for_its_own_agreement(): void
    {
        $run = RoyaltyRun::query()->create(['agreement_id' => $this->agreement->id, 'period' => now()->subMonth()->format('Y-m'), 'net_sales' => '100000',
            'royalty' => '6000', 'marketing' => '1000', 'vat' => '900', 'wht' => '600', 'total_due' => '7300', 'workings' => ['rate' => '6'], 'state' => 'draft']);
        $this->get(route('beauty.franchise.royalty.statement', ['agreement' => $this->agreement->id, 'run' => $run->id]))->assertOk()
            ->assertSee('data-royalty-signatures', false)->assertSee('data-royalty-draft', false)->assertSee(\App\Core\Support\Money::format('7300'), false);

        $second = FranchiseAgreement::query()->create(['franchisee_company_id' => $this->other->id, 'document_no' => 'FA-T-2', 'type' => 'unit',
            'royalty' => ['mode' => 'percent', 'percent' => '5'], 'starts_on' => now()->toDateString(), 'state' => 'draft']);
        $this->get(route('beauty.franchise.royalty.statement', ['agreement' => $second->id, 'run' => $run->id]))->assertNotFound();
    }

    public function test_an_approved_royalty_month_is_billed_once_into_both_books_with_vat_and_tax_withheld(): void
    {
        $run = RoyaltyRun::query()->create(['agreement_id' => $this->agreement->id, 'period' => now()->subMonth()->format('Y-m'), 'net_sales' => '100000',
            'royalty' => '6000', 'marketing' => '1000', 'vat' => '1050', 'wht' => '700', 'total_due' => '7350', 'workings' => [], 'state' => 'draft']);
        $invoice = fn () => $this->post(route('beauty.franchise.invoice', ['agreement' => $this->agreement->id, 'run' => $run->id]));

        $invoice()->assertSessionHasErrors('period'); // ⓘ খসড়া — আগে অনুমোদন
        $run->forceFill(['state' => 'approved'])->save();
        $invoice()->assertSessionHasNoErrors();
        $run->refresh();
        $this->assertSame('invoiced', $run->state);

        $sides = [[(int) CompanyContext::id(), (int) $run->franchisor_voucher_id, [
            StandardChart::INTER_COMPANY => '7350.0000', StandardChart::ADVANCE_INCOME_TAX => '700.0000', StandardChart::FRANCHISE_ROYALTY_INCOME => '-6000.0000',
            StandardChart::FRANCHISE_MARKETING_FUND => '-1000.0000', StandardChart::VAT_PAYABLE => '-1050.0000']],
            [(int) $this->other->id, (int) $run->franchisee_voucher_id, [
            StandardChart::FRANCHISE_ROYALTY_EXPENSE => '6000.0000', StandardChart::FRANCHISE_MARKETING_LEVY => '1000.0000', StandardChart::INPUT_VAT_RECOVERABLE => '1050.0000',
            StandardChart::INTER_COMPANY => '-7350.0000', StandardChart::TAX_DEDUCTED_AT_SOURCE => '-700.0000']]];
        foreach ($sides as [$company, $voucherId, $want]) {
            $voucher = Voucher::withoutGlobalScopes()->findOrFail($voucherId);
            $this->assertSame($company, (int) $voucher->company_id);
            $got = CompanyContext::forCompany($company, fn () => collect($want)->map(fn ($_, $code) => bcadd((string) LedgerEntry::withoutGlobalScopes()
                ->where('company_id', $company)->where('source_type', 'journal_voucher')->where('source_id', $voucherId)->where('account_id', StandardChart::accountFor((string) $code)->id)
                ->selectRaw('COALESCE(SUM(debit), 0) - COALESCE(SUM(credit), 0) as b')->value('b'), '0', 4))->all());
            $this->assertSame($want, $got);
        }

        $invoice()->assertSessionHasErrors('period'); // ⓘ একবারই
        $this->get(route('beauty.franchise.royalty.statement', ['agreement' => $this->agreement->id, 'run' => $run->id]))->assertOk()->assertSee('data-royalty-vouchers', false);
    }
}
