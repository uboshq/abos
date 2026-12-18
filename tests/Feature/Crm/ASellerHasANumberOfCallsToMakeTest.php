<?php

declare(strict_types=1);

namespace Tests\Feature\Crm;

use App\Core\Support\CompanyContext;
use App\Models\Company;
use App\Models\User;
use App\Modules\Crm\Models\Activity;
use App\Modules\Crm\Models\ActivityGoal;
use App\Modules\Crm\Services\ActivityGoals;
use Carbon\CarbonImmutable;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

/**
 * ⭐ CRM তৃতীয় ফাঁক ১৩ — কাজের লক্ষ্য আর লিডারবোর্ড ([[ActivityGoals]], [[GoalController]])।
 *
 * ⓘ যা ধরে: শেষ করা কাজই গোনা (খোলা কল নয়); নিজের লক্ষ্য সবার লক্ষ্যের আগে; মোট % একশোতে আটকে, বেশি করলে ঢাকা যায় না;
 *   কেবল-দেখার মানুষ নিজের সারি আর স্থান দেখেন, অন্যের নাম নয়; পেরোনো মাসের লক্ষ্য বদলায় না; চাবি ছাড়া লক্ষ্য বসানো ৪০৩।
 */
final class ASellerHasANumberOfCallsToMakeTest extends TestCase
{
    use RefreshDatabase;

    private Company $company;

    private User $boss;

    private User $asha;

    private User $babu;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DemoSeeder::class);
        $this->company = Company::query()->where('code', 'TDEPOT')->firstOrFail();
        CompanyContext::set($this->company->id, $this->company->defaultBranch()?->id);
        foreach (['crm.goal.view', 'crm.goal.manage'] as $key) {
            Permission::findOrCreate($key, 'web');
        }
        $this->boss = User::query()->where('email', 'owner@abos.test')->firstOrFail();
        $this->boss->givePermissionTo(['crm.goal.view', 'crm.goal.manage']);
        $this->asha = $this->person('Asha Seller');
        $this->babu = $this->person('Babu Seller');
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    private function person(string $name): User
    {
        $user = User::factory()->create(['name' => $name, 'is_active' => true, 'current_company_id' => $this->company->id,
            'current_branch_id' => $this->company->defaultBranch()?->id]);
        $user->companies()->attach($this->company->id, ['is_active' => true]);
        $user->givePermissionTo('crm.goal.view');

        return $user->fresh();
    }

    private function logCall(User $by, string $status = 'done'): void
    {
        Activity::query()->create(['company_id' => $this->company->id, 'branch_id' => $this->company->defaultBranch()?->id, 'kind' => 'call',
            'subject' => 'Call', 'due_at' => now(), 'owner_user_id' => $by->id, 'status' => $status, 'done_at' => $status === 'done' ? now() : null]);
    }

    public function test_done_work_counts_own_goal_first_and_the_board_ranks(): void
    {
        foreach ([1, 2, 3] as $i) {
            $this->logCall($this->asha);
        }
        $this->logCall($this->asha, 'open');
        $this->logCall($this->babu);

        $this->actingAs($this->boss->fresh());
        $month = now()->format('Y-m');
        $this->post(route('crm.goal.set'), ['month' => $month, 'metric' => 'calls', 'target' => 4])->assertSessionHasNoErrors();
        $this->post(route('crm.goal.set'), ['month' => $month, 'user_id' => $this->babu->id, 'metric' => 'calls', 'target' => 1])->assertSessionHasNoErrors();
        $this->post(route('crm.goal.set'), ['month' => now()->subMonthNoOverflow()->format('Y-m'), 'metric' => 'calls', 'target' => 9])->assertSessionHasErrors('target');
        $this->assertSame(2, ActivityGoal::query()->count());

        $board = app(ActivityGoals::class)->board($this->company->id, CarbonImmutable::now(), [$this->asha->id => 'Asha Seller', $this->babu->id => 'Babu Seller']);
        $this->assertSame(['Babu Seller', 'Asha Seller'], array_column($board, 'name'));
        $this->assertSame(3, $board[1]['actual']['calls']);
        $this->assertSame(75, $board[1]['percent']);
        $this->assertSame(100, $board[0]['percent']);

        $this->get(route('crm.goal.index'))->assertOk()->assertSee('Asha Seller')->assertSee('Babu Seller');
        $this->actingAs($this->asha)->get(route('crm.goal.index'))->assertOk()->assertSee('Asha Seller')->assertDontSee('Babu Seller');
        $this->post(route('crm.goal.set'), ['month' => $month, 'metric' => 'calls', 'target' => 1])->assertForbidden();
    }
}
