<?php

declare(strict_types=1);

namespace Tests\Feature\Crm;

use App\Core\Contracts\CustomerSalesFilters;
use App\Core\Services\NoCustomerSalesFilters;
use App\Core\Support\CompanyContext;
use App\Models\Branch;
use App\Models\Company;
use App\Models\User;
use App\Modules\Crm\Models\Activity;
use App\Modules\Crm\Models\RepurchaseReminder;
use App\Modules\Crm\Services\Repurchase;
use App\Modules\Customer\Models\Customer;
use App\Modules\MasterData\Models\ProductCategory;
use Carbon\CarbonImmutable;
use Database\Seeders\DemoSeeder;
use Illuminate\Contracts\Database\Query\Builder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;
use Tests\Concerns\HasBranchCustomers;
use Tests\TestCase;

/**
 * ⭐ CRM পঞ্চম ফাঁক ৩২ — আবার কেনার কথা মনে করানো ([[Repurchase]])।
 *
 * ⛔ যা ধরে: শেষ কেনার "দিন" পেরোলে মালিকের নামে একটাই ফোনের কাজ (দ্বিতীয় রাতে আবার নয়); অন্য শাখার গ্রাহক নিয়মে আসেন না;
 *   সময় না হলে কাজ নয়; Sales বন্ধ থাকলে কিছুই হয় না; চাবি ছাড়া পাতা নয়; কোনো SMS যায় না।
 */
final class ACustomerIsRemindedToBuyAgainTest extends TestCase
{
    use RefreshDatabase;
    use HasBranchCustomers;

    private Company $company;

    private int $branch;

    private int $other;

    private User $owner;

    private int $category;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DemoSeeder::class);
        $this->company = Company::query()->where('code', 'TDEPOT')->firstOrFail();
        $this->branch = (int) $this->company->defaultBranch()?->id;
        $this->other = (int) (Branch::query()->withoutGlobalScopes()->where('company_id', $this->company->id)->where('id', '!=', $this->branch)->value('id')
            ?? Branch::query()->create(['company_id' => $this->company->id, 'code' => 'B-REBUY', 'name_en' => 'Other branch', 'type' => 'branch'])->id);
        CompanyContext::set($this->company->id, $this->branch);
        $this->homeTheDemoCustomers($this->company->id, $this->branch);
        $this->owner = User::query()->where('email', 'owner@abos.test')->firstOrFail();
        $this->category = (int) ProductCategory::query()->create(['company_id' => $this->company->id, 'code' => 'RB-OIL',
            'name_en' => 'Engine oil', 'is_active' => true])->id;
    }

    /** @param list<array{customer_id: int, last_on: string}> $rows */
    private function fakeSales(array $rows): void
    {
        $this->app->instance(CustomerSalesFilters::class, new class($rows) implements CustomerSalesFilters
        {
            /** @param list<array{customer_id: int, last_on: string}> $rows */
            public function __construct(private readonly array $rows) {}

            public function salesTotal(string $from, string $to): ?Builder { return null; }

            public function boughtBetween(Builder $customers, string $from, string $to): Builder { return $customers; }

            public function noOverdueBill(Builder $customers): Builder { return $customers; }

            public function billsBetween(string $from, string $to): ?array { return null; }

            public function topBuyers(string $from, string $to, int $limit): ?array { return null; }

            public function overdueByCustomer(string $today, ?array $customerIds = null): ?array { return null; }

            public function categoriesBought(string $from, string $to, array $customerIds = []): ?array { return null; }

            public function lastBoughtInCategory(int $categoryId, string $from, string $to): ?array
            {
                return array_values(array_filter($this->rows, fn (array $r): bool => $r['last_on'] >= $from && $r['last_on'] <= $to));
            }

            public function lastBought(string $from, string $to, array $customerIds = []): ?array { return null; }

            public function monthsBought(string $from, string $to): ?array { return null; }
        });
    }

    private function customerIn(int $branchId): Customer
    {
        return Customer::query()->withoutGlobalScopes()->where('company_id', $this->company->id)->where('branch_id', $branchId)
            ->where('is_active', true)->orderBy('id')->first()
            ?? Customer::query()->withoutGlobalScopes()->where('company_id', $this->company->id)->orderBy('id')->firstOrFail()
                ->replicate(['public_id'])->forceFill(['branch_id' => $branchId, 'code' => 'RB-'.$branchId]);
    }

    public function test_a_due_customer_gets_one_call_task_and_only_once(): void
    {
        $now = CarbonImmutable::parse('2027-03-10 02:00');
        $due = $this->customerIn($this->branch);
        $due->save();
        $early = Customer::query()->withoutGlobalScopes()->where('company_id', $this->company->id)->where('branch_id', $this->branch)
            ->where('is_active', true)->whereKeyNot($due->id)->orderBy('id')->firstOrFail();
        $this->fakeSales([
            ['customer_id' => (int) $due->id, 'last_on' => '2027-02-07'],   // ৩১ দিন আগে — ৩০ দিনের নিয়মে সময় হয়েছে
            ['customer_id' => (int) $early->id, 'last_on' => '2027-03-01'], // ৯ দিন আগে — এখনও সময় হয়নি
        ]);
        $rebuy = app(Repurchase::class);
        $rebuy->save($this->company->id, $this->branch, $this->category, 30, (int) $this->owner->id, (int) $this->owner->id);

        $this->assertSame(1, $rebuy->run($this->company->id, $now));
        $task = Activity::query()->withoutGlobalScopes()->where('customer_id', $due->id)->where('status', 'open')->firstOrFail();
        $this->assertSame('call', $task->kind);
        $this->assertSame((int) $this->owner->id, (int) $task->owner_user_id);
        $this->assertSame(0, Activity::query()->withoutGlobalScopes()->where('customer_id', $early->id)
            ->where('subject', __('crm::repurchase.task_subject', ['category' => 'Engine oil']))->count());

        /* ⓘ পরের রাতে একই কেনার জন্য আবার নয় */
        $this->assertSame(0, $rebuy->run($this->company->id, $now->addDay()));
        $this->assertSame(1, RepurchaseReminder::query()->withoutGlobalScopes()->where('customer_id', $due->id)->count());
    }

    public function test_another_branchs_customer_is_not_reminded_by_this_branchs_rule(): void
    {
        $there = $this->customerIn($this->other);
        $there->save();
        $this->fakeSales([['customer_id' => (int) $there->id, 'last_on' => '2027-02-07']]);
        $rebuy = app(Repurchase::class);
        $rebuy->save($this->company->id, $this->branch, $this->category, 30, (int) $this->owner->id);

        $this->assertSame(0, $rebuy->run($this->company->id, CarbonImmutable::parse('2027-03-10 02:00')));
        $this->assertSame(0, RepurchaseReminder::query()->withoutGlobalScopes()->count());
    }

    public function test_with_sales_off_nothing_is_made(): void
    {
        $this->app->instance(CustomerSalesFilters::class, new NoCustomerSalesFilters);
        $rebuy = app(Repurchase::class);
        $rebuy->save($this->company->id, $this->branch, $this->category, 30, (int) $this->owner->id);

        $this->assertSame(0, $rebuy->run($this->company->id, CarbonImmutable::parse('2027-03-10 02:00')));
    }

    public function test_the_page_needs_its_key_and_opens_with_it(): void
    {
        $user = User::factory()->create(['is_active' => true, 'current_company_id' => $this->company->id, 'current_branch_id' => $this->branch]);
        $user->companies()->attach($this->company->id, ['is_active' => true]);
        Permission::findOrCreate('crm.repurchase.manage', 'web');
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        $this->actingAs($user)->get(route('crm.repurchase.index'))->assertForbidden();
        $this->actingAs($this->owner)->get(route('crm.repurchase.index'))->assertOk();
    }
}
