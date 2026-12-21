<?php

declare(strict_types=1);

namespace Tests\Feature\Crm;

use App\Core\Contracts\CustomerSalesFilters;
use App\Core\Services\NoCustomerSalesFilters;
use App\Core\Support\CompanyContext;
use App\Models\Branch;
use App\Models\Company;
use App\Models\User;
use App\Modules\Crm\Services\Cohort;
use App\Modules\Customer\Models\Customer;
use Carbon\CarbonImmutable;
use Database\Seeders\DemoSeeder;
use Illuminate\Contracts\Database\Query\Builder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;
use Tests\Concerns\HasBranchCustomers;
use Tests\TestCase;

/**
 * ⭐ CRM পঞ্চম ফাঁক ৩৪ — কোহর্ট ([[Cohort]])।
 *
 * ⛔ যা ধরে: দল প্রথম বিলের মাসে (পুরনো ক্রেতা নতুন দলে নয়); "+১ মাস" ঘরে কেবল সেই মাসে ফিরে কেনা দলের লোক, শতাংশ পূর্ণসংখ্যায়;
 *   ভবিষ্যতের ঘর ফাঁকা; অন্য শাখার গ্রাহক দেখার শাখা ছাড়া আসে না; Sales বন্ধ হলে মিথ্যা শূন্য নয়; চাবি ছাড়া পাতা নয়।
 */
final class CustomersAreGroupedByTheirFirstMonthTest extends TestCase
{
    use RefreshDatabase;
    use HasBranchCustomers;

    private Company $company;

    private int $branch;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DemoSeeder::class);
        $this->company = Company::query()->where('code', 'TDEPOT')->firstOrFail();
        $this->branch = (int) $this->company->defaultBranch()?->id;
        CompanyContext::set($this->company->id, $this->branch);
        $this->homeTheDemoCustomers($this->company->id, $this->branch);
        $this->actingAs(User::query()->where('email', 'owner@abos.test')->firstOrFail());
    }

    /**
     * @param  list<array{customer_id: int, month: string}>  $months
     * @param  array<int, string>  $first
     */
    private function fakeSales(array $months, array $first): void
    {
        $this->app->instance(CustomerSalesFilters::class, new class($months, $first) implements CustomerSalesFilters
        {
            public function __construct(private readonly array $months, private readonly array $first) {}

            public function salesTotal(string $from, string $to): ?Builder { return null; }

            public function boughtBetween(Builder $customers, string $from, string $to): Builder { return $customers; }

            public function noOverdueBill(Builder $customers): Builder { return $customers; }

            public function billsBetween(string $from, string $to): ?array { return null; }

            public function topBuyers(string $from, string $to, int $limit): ?array { return null; }

            public function overdueByCustomer(string $today, ?array $customerIds = null): ?array { return null; }

            public function categoriesBought(string $from, string $to, array $customerIds = []): ?array { return null; }

            public function lastBoughtInCategory(int $categoryId, string $from, string $to): ?array { return null; }

            public function lastBought(string $from, string $to, array $customerIds = []): ?array { return null; }

            public function monthsBought(string $from, string $to): ?array { return ['months' => $this->months, 'first' => $this->first]; }
        });
    }

    /** @return list<int> */
    private function customers(int $n): array
    {
        $ids = Customer::query()->withoutGlobalScopes()->where('company_id', $this->company->id)->where('branch_id', $this->branch)
            ->orderBy('id')->limit($n)->pluck('id')->map(fn ($id) => (int) $id)->all();
        $this->assertCount($n, $ids);

        return $ids;
    }

    public function test_a_cohort_is_the_first_month_and_its_cells_count_who_came_back(): void
    {
        $today = CarbonImmutable::parse('2027-06-15');
        [$a, $b, $c, $old] = $this->customers(4);
        $this->fakeSales([
            ['customer_id' => $a, 'month' => '2027-04'], ['customer_id' => $a, 'month' => '2027-05'],
            ['customer_id' => $b, 'month' => '2027-04'], ['customer_id' => $b, 'month' => '2027-06'],
            ['customer_id' => $c, 'month' => '2027-04'],
            ['customer_id' => $old, 'month' => '2027-05'],   // প্রথম কিনেছেন ২০২৫-এ — নতুন দলে নন
        ], [$a => '2027-04-02', $b => '2027-04-10', $c => '2027-04-20', $old => '2025-01-05']);

        $report = app(Cohort::class)->build(6, $today);
        $this->assertTrue($report['on']);
        $this->assertSame(['2027-01', '2027-02', '2027-03', '2027-04', '2027-05', '2027-06'], $report['months']);
        $april = collect($report['rows'])->firstWhere('month', '2027-04');
        $this->assertSame(3, $april['size']);
        $this->assertSame(['n' => 3, 'pct' => 100], $april['cells'][0]);
        $this->assertSame(['n' => 1, 'pct' => 33], $april['cells'][1]);
        $this->assertSame(['n' => 1, 'pct' => 33], $april['cells'][2]);
        $this->assertNull($april['cells'][3], 'a month that has not come yet is empty, not zero');
        $this->assertSame(0, collect($report['rows'])->firstWhere('month', '2027-05')['size']);
        $this->assertSame(['customers' => 3, 'came_back' => 2, 'pct' => 66], $report['totals']);
        // ⓘ দলের সারি থেকে খোলা তালিকা (ba3): এপ্রিলের তিনজন, কে আবার কিনেছেন; পুরোনো ক্রেতা কোনো দলে নেই
        $this->assertSame([$a => true, $b => true, $c => false], $report['members']['2027-04']);
        $this->assertArrayNotHasKey('2027-05', $report['members']);
    }

    public function test_another_branchs_customer_stays_out_when_one_branch_is_viewed(): void
    {
        $other = (int) (Branch::query()->withoutGlobalScopes()->where('company_id', $this->company->id)->where('id', '!=', $this->branch)->value('id')
            ?? Branch::query()->create(['company_id' => $this->company->id, 'code' => 'B-COHORT', 'name_en' => 'Other branch', 'type' => 'branch'])->id);
        [$a, $b] = $this->customers(2);
        Customer::query()->withoutGlobalScopes()->whereKey($b)->update(['branch_id' => $other]);
        $this->fakeSales([['customer_id' => $a, 'month' => '2027-06'], ['customer_id' => $b, 'month' => '2027-06']],
            [$a => '2027-06-01', $b => '2027-06-02']);

        $user = User::factory()->create(['is_active' => true, 'current_company_id' => $this->company->id, 'current_branch_id' => $this->branch,
            'view_all_branches' => false]);
        $user->companies()->attach($this->company->id, ['is_active' => true]);
        foreach (['crm.cohort.view', 'customer.view'] as $key) {
            Permission::findOrCreate($key, 'web');
        }
        $user->givePermissionTo(['crm.cohort.view', 'customer.view']);
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        $this->actingAs($user->fresh());

        $this->assertSame(1, app(Cohort::class)->build(6, CarbonImmutable::parse('2027-06-15'))['totals']['customers']);
    }

    public function test_with_sales_off_the_page_says_so_and_needs_its_key(): void
    {
        $this->app->instance(CustomerSalesFilters::class, new NoCustomerSalesFilters);
        $this->get(route('crm.cohort.index'))->assertOk()->assertSee(__('crm::cohort.sales_off'));

        $user = User::factory()->create(['is_active' => true, 'current_company_id' => $this->company->id, 'current_branch_id' => $this->branch]);
        $user->companies()->attach($this->company->id, ['is_active' => true]);
        Permission::findOrCreate('customer.view', 'web');
        $user->givePermissionTo('customer.view');
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        $this->actingAs($user->fresh())->get(route('crm.cohort.index'))->assertForbidden();
    }
}
