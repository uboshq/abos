<?php

declare(strict_types=1);

namespace Tests\Feature\Crm;

use App\Core\Contracts\CustomerSalesFilters;
use App\Core\Services\NoCustomerSalesFilters;
use App\Core\Support\CompanyContext;
use App\Models\Branch;
use App\Models\Company;
use App\Models\User;
use App\Modules\Crm\Models\Ticket;
use App\Modules\Crm\Services\Activities;
use App\Modules\Crm\Services\MorningPage;
use App\Modules\Customer\Models\Customer;
use App\Modules\Sales\Models\Lead;
use Carbon\CarbonImmutable;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;
use Tests\Concerns\HasBranchCustomers;
use Tests\TestCase;

/**
 * ⭐ CRM পঞ্চম ফাঁক ৩৫ — মালিকের সকালের পাতা ([[MorningPage]])।
 *
 * ⛔ যা ধরে: কালকের নতুন লিড গোনা হয়, আজকেরটা নয়; মালিকহীন লিড আর দেরি হওয়া কাজ "সমস্যা"-য় কারণসহ; অন্য শাখার লিড
 *   এক শাখা দেখা মানুষের পাতায় নয়; পাতা খুললে কোনো বার্তা যায় না; Sales বন্ধ হলে "বিক্রয় বন্ধ"; চাবি ছাড়া পাতা নয়;
 *   ভবিষ্যতের দিন চাইলে গতকাল।
 */
final class TheOwnerReadsYesterdayOnOnePageTest extends TestCase
{
    use RefreshDatabase;
    use HasBranchCustomers;

    private Company $company;

    private int $branch;

    private User $owner;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DemoSeeder::class);
        $this->company = Company::query()->where('code', 'TDEPOT')->firstOrFail();
        $this->branch = (int) $this->company->defaultBranch()?->id;
        CompanyContext::set($this->company->id, $this->branch);
        $this->homeTheDemoCustomers($this->company->id, $this->branch);
        $this->owner = User::query()->where('email', 'owner@abos.test')->firstOrFail();
        $this->actingAs($this->owner);
    }

    private function lead(string $name, CarbonImmutable $at, ?int $branchId = null, ?int $owner = null): void
    {
        $lead = Lead::query()->withoutGlobalScopes()->create(['company_id' => $this->company->id, 'branch_id' => $branchId ?? $this->branch,
            'document_no' => 'LD-'.substr(md5($name), 0, 8), 'name' => $name, 'phone' => '01700000000', 'source' => 'walk_in',
            'owner_user_id' => $owner, 'status' => 'new']);
        Lead::query()->withoutGlobalScopes()->whereKey($lead->id)->update(['created_at' => $at]);
    }

    private function figures(MorningPage $page, ?User $as = null): array
    {
        return $page->for($as ?? $this->owner, CarbonImmutable::yesterday());
    }

    public function test_yesterdays_leads_and_problems_are_counted_with_reasons(): void
    {
        $yesterday = CarbonImmutable::yesterday()->setTime(11, 0);
        $this->lead('Karim', $yesterday);
        $this->lead('Rahim', $yesterday, null, (int) $this->owner->id);
        $this->lead('Today lead', CarbonImmutable::now());
        $customer = Customer::query()->withoutGlobalScopes()->where('company_id', $this->company->id)->where('branch_id', $this->branch)->orderBy('id')->firstOrFail();
        app(Activities::class)->schedule(['kind' => 'todo', 'subject' => 'Late one', 'owner_user_id' => $this->owner->id,
            'due_at' => CarbonImmutable::now()->subDays(3), 'customer_id' => $customer->id], $this->owner->id);

        $page = $this->figures(app(MorningPage::class));
        $this->assertSame(2, $page['leads']['new']);
        $codes = array_column($page['problems'], 'n', 'code');
        $this->assertSame(1, $codes['leads_unowned'] ?? null);
        $this->assertGreaterThanOrEqual(1, $codes['tasks_late'] ?? 0);
        $this->assertArrayNotHasKey('customers_at_risk', $codes, 'a zero problem is not listed');

        Notification::fake();
        $this->get(route('crm.morning.index'))->assertOk()
            ->assertSee(__('crm::morning.why.leads_unowned', ['n' => 1]))
            ->assertSee('data-morning-totals', false);
        Notification::assertNothingSent();
    }

    public function test_another_branchs_lead_stays_off_a_one_branch_page(): void
    {
        $other = (int) (Branch::query()->withoutGlobalScopes()->where('company_id', $this->company->id)->where('id', '!=', $this->branch)->value('id')
            ?? Branch::query()->create(['company_id' => $this->company->id, 'code' => 'B-MORN', 'name_en' => 'Other branch', 'type' => 'branch'])->id);
        $yesterday = CarbonImmutable::yesterday()->setTime(11, 0);
        $this->lead('Here', $yesterday);
        $this->lead('There', $yesterday, $other);

        $one = User::factory()->create(['is_active' => true, 'current_company_id' => $this->company->id, 'current_branch_id' => $this->branch,
            'view_all_branches' => false]);
        $one->companies()->attach($this->company->id, ['is_active' => true]);
        Permission::findOrCreate('crm.morning.view', 'web');
        $one->givePermissionTo('crm.morning.view');
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        $this->actingAs($one->fresh());

        $this->assertSame(1, $this->figures(app(MorningPage::class), $one->fresh())['leads']['new']);
    }

    public function test_with_sales_off_returns_say_so_and_a_future_day_falls_back(): void
    {
        $this->app->instance(CustomerSalesFilters::class, new NoCustomerSalesFilters);
        $this->assertNull($this->figures(app(MorningPage::class))['sales']);
        $this->get(route('crm.morning.index', ['day' => CarbonImmutable::tomorrow()->toDateString()]))->assertOk()
            ->assertSee(__('crm::morning.sales_off'))
            ->assertSee(__('crm::morning.title_note', ['date' => CarbonImmutable::yesterday()->toDateString()]));
    }

    public function test_the_page_needs_its_key(): void
    {
        $user = User::factory()->create(['is_active' => true, 'current_company_id' => $this->company->id, 'current_branch_id' => $this->branch]);
        $user->companies()->attach($this->company->id, ['is_active' => true]);
        $this->actingAs($user)->get(route('crm.morning.index'))->assertForbidden();
        $this->assertTrue(class_exists(Ticket::class));
    }
}
