<?php

declare(strict_types=1);

namespace Tests\Feature\Modules\Accounts;

use App\Core\Services\DataScope;
use App\Core\Support\CompanyContext;
use App\Models\Company;
use App\Models\User;
use App\Models\UserDataScope;
use App\Modules\Accounts\Services\GroupLedgerService;
use App\Modules\Customer\Models\Customer;
use App\Modules\Executive\Models\SisterLink;
use App\Modules\Inventory\Models\Product;
use App\Modules\Inventory\Models\Warehouse;
use App\Modules\Sales\Models\SalesInvoice;
use App\Modules\Sales\Services\DirectSaleService;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

/**
 * ⭐ দলের হিসাব থেকে নিজেদের কেনাবেচা বাদ — বিক্রি, পাওনা, আর যে মাল এখনো গুদামে তাতে ধরা লাভ (IFRS 10.B86; ২ জানুয়ারি ২০২৭)।
 */
final class WhatOurCompaniesSellEachOtherIsNotTheGroupsTest extends TestCase
{
    use RefreshDatabase;

    private const SUPPLIER = 987654;

    private User $owner;

    private Company $alpha;

    private Company $beta;

    private Customer $sister;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DemoSeeder::class);

        $this->owner = User::query()->where('email', 'owner@abos.test')->firstOrFail();
        $this->alpha = Company::query()->where('code', 'TDEPOT')->firstOrFail();
        $this->beta = Company::query()->where('code', 'FMART')->firstOrFail();
        $this->actingAs($this->owner);
        CompanyContext::set((int) $this->alpha->id, (int) $this->owner->current_branch_id);
        $this->sister = Customer::acrossDealers()->where('name_en', 'Alam Store')->firstOrFail();

        $this->sell('Alam Store', '3', '1500');
        $this->sell('Rahim Traders', '2', '1200');
    }

    public function test_without_a_link_nothing_is_guessed(): void
    {
        $group = $this->group();

        $this->assertNull($group['eliminated']);
        $this->assertSameMoney($this->rows($group, 'income'), $group['total']['income']);
        $this->get(route('accounts.group_report'))->assertOk()->assertSee(__('accounts::message.group_not_consolidated'));
    }

    public function test_the_sale_and_the_due_come_off_and_the_profit_stays_when_the_goods_are_gone(): void
    {
        $this->link($this->alpha, SisterLink::CUSTOMER, (int) $this->sister->id, $this->beta);
        $group = $this->group();

        // ⓘ ৩ × ১৫০০; রহিমের ২৪০০ সত্যিকারের বিক্রি, থেকে যায়
        $this->assertSameMoney('-4500', $group['eliminated']['income']);
        $this->assertSameMoney('-4500', $group['eliminated']['expense']);
        $this->assertSameMoney(bcmul($this->due(), '-1', 4), $group['eliminated']['asset']);
        $this->assertSameMoney('0', $group['eliminated']['liability']);
        $this->assertSameMoney($this->rows($group, 'profit'), $group['total']['profit']);
        $this->assertSameMoney(bcsub($this->rows($group, 'income'), '4500', 4), $group['total']['income']);

        $this->get(route('accounts.group_report'))->assertOk()
            ->assertSee(__('accounts::message.group_eliminated'))->assertSee(__('accounts::message.group_consolidated'));
    }

    public function test_profit_in_goods_still_on_the_sisters_shelf_is_not_yet_the_groups(): void
    {
        $this->link($this->alpha, SisterLink::CUSTOMER, (int) $this->sister->id, $this->beta);
        $this->link($this->beta, SisterLink::SUPPLIER, self::SUPPLIER, $this->alpha);
        $this->betaHolds(in: '3', out: '1', cost: '1500');

        $cost = (string) SalesInvoice::query()->where('customer_id', $this->sister->id)->sum('cost_of_goods');
        $this->assertSame(1, bccomp('4500', $cost, 4), 'প্রস্তুতিটাই ভুল — বিক্রিতে লাভ নেই।');
        // ⓘ বাকি ২ × ১৫০০ = ৩০০০; তার লাভের ভাগ = (৪৫০০ − খরচ) ÷ ৪৫০০
        $unsold = bcdiv(bcmul('3000', bcsub('4500', $cost, 4), 8), '4500', 4);
        $group = $this->group();

        $this->assertSameMoney(bcmul($unsold, '-1', 4), $group['eliminated']['profit']);
        $this->assertSameMoney(bcsub($unsold, '4500', 4), $group['eliminated']['expense']);
        $this->assertSameMoney(bcmul(bcadd($this->due(), $unsold, 4), '-1', 4), $group['eliminated']['asset']);
        $this->assertSameMoney(bcsub($this->rows($group, 'profit'), $unsold, 4), $group['total']['profit']);
        $this->assertSameMoney(bcsub($group['total']['income'], $group['total']['expense'], 4), $group['total']['profit']);
    }

    public function test_someone_who_sees_only_some_branches_gets_no_half_elimination(): void
    {
        $this->link($this->alpha, SisterLink::CUSTOMER, (int) $this->sister->id, $this->beta);
        $clerk = User::factory()->create(['current_company_id' => $this->alpha->id, 'current_branch_id' => null, 'is_active' => true]);

        foreach ([$this->alpha, $this->beta] as $company) {
            $clerk->companies()->attach($company->id, ['is_active' => true]);
            CompanyContext::forCompany((int) $company->id, fn () => $clerk->givePermissionTo(Permission::findOrCreate('accounts.report.group', 'web')));
        }

        app(PermissionRegistrar::class)->forgetCachedPermissions();
        $whole = $this->group($clerk->fresh());
        $this->assertCount(2, $whole['companies'], 'প্রস্তুতিটাই ভুল — দুই কোম্পানি দেখার কথা।');
        $this->assertNotNull($whole['eliminated']);

        UserDataScope::query()->withoutGlobalScopes()->create(['company_id' => $this->alpha->id, 'user_id' => $clerk->id,
            'scope_type' => UserDataScope::BRANCH, 'scope_id' => (int) $this->owner->current_branch_id]);
        app(DataScope::class)->forget();

        $this->assertNull($this->group($clerk->fresh())['eliminated']);
    }

    /** @return array<string, mixed> */
    private function group(?User $who = null): array
    {
        $today = now()->toDateString();

        return app(GroupLedgerService::class)->build($who ?? $this->owner, $today, $today);
    }

    private function due(): string
    {
        return (string) DB::table('ledger_entries')->where('company_id', $this->alpha->id)->where('party_type', 'customer')
            ->where('party_id', $this->sister->id)->where('trx_date', now()->toDateString())->sum(DB::raw('debit - credit'));
    }

    /** @param  array<string, mixed>  $group */
    private function rows(array $group, string $key): string
    {
        return array_reduce($group['companies'], fn (string $sum, array $row) => bcadd($sum, $row[$key], 4), '0');
    }

    private function link(Company $company, string $type, int $party, Company $sister): void
    {
        CompanyContext::forCompany((int) $company->id, fn () => SisterLink::query()->create([
            'company_id' => $company->id, 'party_type' => $type, 'party_id' => $party, 'sister_company_id' => $sister->id,
        ]));
    }

    private function betaHolds(string $in, string $out, string $cost): void
    {
        $product = (int) Product::query()->where('name_en', 'Cosmos Biscuit 40gm')->value('id');
        $row = ['company_id' => $this->beta->id, 'product_id' => $product, 'trx_date' => now()->toDateString(), 'unit_cost' => $cost,
            'source_type' => 'sister_test', 'source_id' => 1, 'created_at' => now(), 'updated_at' => now()];
        $layer = DB::table('inv_cost_layers')->insertGetId([...$row, 'qty_in' => $in, 'qty_remaining' => bcsub($in, $out, 4), 'supplier_id' => self::SUPPLIER]);
        DB::table('inv_cost_layer_uses')->insert([...$row, 'cost_layer_id' => $layer, 'qty' => $out, 'amount' => bcmul($out, $cost, 4)]);
    }

    private function sell(string $customer, string $qty, string $rate): void
    {
        $warehouse = Warehouse::query()->where('code', 'WH-MMS')->firstOrFail();
        CompanyContext::set((int) $this->alpha->id, (int) $warehouse->branch_id);
        app(DirectSaleService::class)->complete(
            ['customer_id' => Customer::acrossDealers()->where('name_en', $customer)->firstOrFail()->id,
                'warehouse_id' => $warehouse->id, 'own_transport' => '1', DirectSaleService::REPEAT_FIELD => '1'],
            [['product_id' => Product::query()->where('name_en', 'Cosmos Biscuit 40gm')->firstOrFail()->id,
                'qty' => $qty, 'rate' => $rate, 'free_qty' => '0']],
        );
    }

    private function assertSameMoney(string $expected, string $actual): void
    {
        $this->assertSame(0, bccomp($expected, $actual, 2), "expected {$expected}, got {$actual}");
    }
}
