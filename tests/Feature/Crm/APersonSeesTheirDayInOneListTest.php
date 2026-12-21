<?php

declare(strict_types=1);

namespace Tests\Feature\Crm;

use App\Core\Support\CompanyContext;
use App\Models\Company;
use App\Models\User;
use App\Modules\Crm\Models\CustomerHealthRow;
use App\Modules\Crm\Services\Activities;
use App\Modules\Customer\Models\Customer;
use Carbon\CarbonImmutable;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;
use Tests\Concerns\HasBranchCustomers;
use Tests\TestCase;

/**
 * ⭐ CRM পঞ্চম ফাঁক ৩১ — আজকের কাজ ([[TodayList]], [[TodayController]])।
 *
 * ⛔ যা ধরে: দেরি আর আজকের কাজ কারণসহ, কালকের কাজ আর অন্যের কাজ নয়; কর্মী অন্যের দিন খুলতে পারেন না; ঝুঁকিতে থাকা নিজের
 *   গ্রাহক একবার আসেন, আর তাঁর জন্য খোলা কাজ বসালে তালিকা থেকে সরে যান; চাবি ছাড়া পাতা নয়।
 */
final class APersonSeesTheirDayInOneListTest extends TestCase
{
    use RefreshDatabase;
    use HasBranchCustomers;

    private Company $company;

    private int $branch;

    private Customer $customer;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DemoSeeder::class);
        $this->company = Company::query()->where('code', 'TDEPOT')->firstOrFail();
        $this->branch = (int) $this->company->defaultBranch()?->id;
        CompanyContext::set($this->company->id, $this->branch);
        $this->homeTheDemoCustomers($this->company->id, $this->branch);
        $this->customer = Customer::query()->withoutGlobalScopes()->where('company_id', $this->company->id)
            ->where('branch_id', $this->branch)->orderBy('id')->firstOrFail();
    }

    private function person(array $keys): User
    {
        $user = User::factory()->create(['is_active' => true, 'current_company_id' => $this->company->id, 'current_branch_id' => $this->branch]);
        $user->companies()->attach($this->company->id, ['is_active' => true]);
        foreach ($keys as $key) {
            Permission::findOrCreate($key, 'web');
        }
        $user->givePermissionTo($keys);
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        return $user->fresh();
    }

    private function task(User $owner, string $subject, CarbonImmutable $due): void
    {
        app(Activities::class)->schedule(['kind' => 'todo', 'subject' => $subject, 'owner_user_id' => $owner->id,
            'due_at' => $due, 'customer_id' => $this->customer->id], $owner->id);
    }

    public function test_late_and_today_work_shows_with_its_reason_and_nothing_else(): void
    {
        $seller = $this->person(['crm.today.view', 'crm.activity.view']);
        $other = $this->person(['crm.today.view', 'crm.activity.view']);
        $now = CarbonImmutable::now();
        $this->task($seller, 'Late call to Karim', $now->subDays(3)->setTime(10, 0));
        $this->task($seller, 'Visit today', $now->endOfDay()->subMinute());
        $this->task($seller, 'Tomorrow visit', $now->addDay()->setTime(10, 0));
        $this->task($other, 'Someone elses work', $now->subDay());

        $this->actingAs($seller)->get(route('crm.today.index'))->assertOk()
            ->assertSee('Late call to Karim')->assertSee('Visit today')
            ->assertSee(__('crm::today.why_late', ['n' => 3]))
            ->assertDontSee('Tomorrow visit')->assertDontSee('Someone elses work')
            ->assertSee('data-today-totals', false);

        /* ⓘ দলের দিন বাছার চাবি (crm.activity.manage) নেই — অন্যের নাম চাইলেও নিজের দিনই */
        $this->actingAs($seller)->get(route('crm.today.index', ['who' => $other->id]))->assertOk()
            ->assertSee('Late call to Karim')->assertDontSee('Someone elses work');
    }

    public function test_a_manager_opens_a_team_members_day(): void
    {
        $seller = $this->person(['crm.today.view', 'crm.activity.view']);
        $manager = $this->person(['crm.today.view', 'crm.activity.view', 'crm.activity.manage']);
        $this->task($seller, 'Seller late task', CarbonImmutable::now()->subDays(2));

        $this->actingAs($manager)->get(route('crm.today.index', ['who' => $seller->id]))->assertOk()->assertSee('Seller late task');
        $this->actingAs($manager)->get(route('crm.today.index'))->assertOk()->assertDontSee('Seller late task');
    }

    public function test_a_quiet_customer_of_mine_shows_until_a_task_is_open_for_them(): void
    {
        $owner = User::query()->where('email', 'owner@abos.test')->firstOrFail();
        $this->actingAs($owner);
        $done = app(Activities::class)->schedule(['kind' => 'todo', 'subject' => 'Old talk', 'owner_user_id' => $owner->id,
            'due_at' => now()->subDays(40), 'customer_id' => $this->customer->id], $owner->id);
        app(Activities::class)->complete($done, 'Talked');
        CustomerHealthRow::query()->create(['company_id' => $this->company->id, 'branch_id' => $this->branch, 'customer_id' => $this->customer->id,
            'score' => 30, 'band' => 'at_risk', 'previous_band' => 'watch', 'reasons' => [['code' => 'quiet_120', 'points' => -40]],
            'band_changed_at' => now()->subDay(), 'computed_at' => now()]);

        $page = $this->get(route('crm.today.index'))->assertOk();
        $page->assertSee($this->customer->nameWithPoint())
            ->assertSee(__('crm::today.why_newly_at_risk', ['n' => 30]))
            ->assertSee(__('crm::health.reasons.quiet_120'));
        $this->assertSame(1, substr_count((string) $page->getContent(), 'data-today-row="customer"'));

        $this->task($owner, 'Call them back', CarbonImmutable::now()->addDay());
        $after = $this->get(route('crm.today.index'))->assertOk();
        $this->assertSame(0, substr_count((string) $after->getContent(), 'data-today-row="customer"'), 'a customer with an open task is already in hand');
    }

    /** ⭐ abos-64-এর পর্যালোচনা: এক শাখা দেখা ম্যানেজার অন্য শাখার কাজ দেখেন না */
    public function test_a_manager_viewing_one_branch_does_not_see_another_branchs_work(): void
    {
        $other = (int) (\App\Models\Branch::query()->withoutGlobalScopes()->where('company_id', $this->company->id)->where('id', '!=', $this->branch)->value('id')
            ?? \App\Models\Branch::query()->create(['company_id' => $this->company->id, 'code' => 'B-TODAY', 'name_en' => 'Other branch', 'type' => 'branch'])->id);
        $seller = $this->person(['crm.today.view', 'crm.activity.view']);
        $manager = $this->person(['crm.today.view', 'crm.activity.view', 'crm.activity.manage']);
        $manager->forceFill(['view_all_branches' => false, 'current_branch_id' => $this->branch])->save();
        $this->task($seller, 'Here task', CarbonImmutable::now()->subDay());
        $there = app(Activities::class)->schedule(['kind' => 'todo', 'subject' => 'There task', 'owner_user_id' => $seller->id,
            'due_at' => CarbonImmutable::now()->subDay(), 'customer_id' => $this->customer->id], $seller->id);
        \App\Modules\Crm\Models\Activity::query()->withoutGlobalScopes()->whereKey($there->id)->update(['branch_id' => $other]);

        $this->actingAs($manager->fresh())->get(route('crm.today.index', ['who' => $seller->id]))->assertOk()
            ->assertSee('Here task')->assertDontSee('There task');
    }

    public function test_the_page_needs_its_key(): void
    {
        $this->actingAs($this->person(['crm.activity.view']))->get(route('crm.today.index'))->assertForbidden();
    }
}
