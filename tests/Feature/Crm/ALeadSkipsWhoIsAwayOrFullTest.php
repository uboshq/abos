<?php

declare(strict_types=1);

namespace Tests\Feature\Crm;

use App\Core\Contracts\PeopleOnLeave;
use App\Core\Services\NoPeopleOnLeave;
use App\Core\Support\CompanyContext;
use App\Models\Company;
use App\Models\User;
use App\Modules\Crm\Models\AssignmentMember;
use App\Modules\Crm\Models\AssignmentRule;
use App\Modules\Hr\Models\Employee;
use App\Modules\Hr\Models\LeaveApplication;
use App\Modules\Hr\Models\LeaveType;
use App\Modules\Sales\Models\Lead;
use App\Modules\Sales\Services\LeadService;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * ⭐ CRM পঞ্চম ফাঁক ৩৭ — বণ্টনে ছুটি আর সীমা ([[LeadAssignment]], [[PeopleOnLeave]])।
 *
 * ⛔ যা ধরে: অনুমোদিত ছুটিতে থাকা সদস্য পালায় বাদ, পরের জন পান (অপেক্ষমাণ ছুটি ছুটি নয়); HR বন্ধ হলে কেউ ছুটিতে নেই, বণ্টন ভাঙে না;
 *   হাতে খোলা লিড সীমায় পৌঁছালে বাদ, সীমা খালি হলে আগের মতো; সবাই বাদ পড়লে লিড লেখকের হাতেই থাকে।
 */
final class ALeadSkipsWhoIsAwayOrFullTest extends TestCase
{
    use RefreshDatabase;

    private Company $company;

    private User $actor;

    /** @var list<User> */
    private array $team = [];

    private AssignmentRule $rule;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DemoSeeder::class);
        $this->company = Company::query()->where('code', 'TDEPOT')->firstOrFail();
        CompanyContext::set($this->company->id, $this->company->defaultBranch()?->id);
        $this->actor = User::query()->where('email', 'owner@abos.test')->firstOrFail();
        $this->actingAs($this->actor);
        foreach (['ana', 'bilu', 'chaya'] as $n) {
            $this->team[] = User::factory()->create(['email' => "{$n}@away.test", 'is_active' => true]);
        }
        $this->rule = AssignmentRule::query()->create(['name' => 'Referrals', 'source' => 'referral', 'method' => 'round_robin', 'sort_order' => 0]);
        foreach ($this->team as $i => $u) {
            AssignmentMember::query()->create(['rule_id' => $this->rule->id, 'user_id' => $u->id, 'sort_order' => $i]);
        }
    }

    private function lead(string $phone): Lead
    {
        return app(LeadService::class)->create(['name' => 'Rahman Store', 'phone' => $phone, 'source' => 'referral'], $this->actor)->fresh();
    }

    private function onLeave(User $user, string $status): void
    {
        $employee = Employee::query()->create(['company_id' => $this->company->id, 'branch_id' => $this->company->defaultBranch()?->id,
            'code' => 'EMP-'.$user->id, 'name_en' => $user->name, 'user_id' => $user->id, 'joining_date' => now()->subYear()->toDateString()]);
        LeaveApplication::query()->create(['company_id' => $this->company->id, 'employee_id' => $employee->id,
            'leave_type_id' => LeaveType::query()->orderBy('id')->value('id') ?? LeaveType::query()->create(['company_id' => $this->company->id, 'code' => 'CL', 'name_en' => 'Casual'])->id,
            'from_date' => now()->subDay()->toDateString(), 'to_date' => now()->addDay()->toDateString(), 'days' => 3,
            'reason' => 'Family', 'status' => $status]);
    }

    public function test_someone_on_approved_leave_is_passed_over_and_pending_leave_is_not_leave(): void
    {
        $this->onLeave($this->team[0], LeaveApplication::APPROVED);
        $this->onLeave($this->team[1], LeaveApplication::PENDING);

        $owners = [$this->lead('01811000701')->owner_user_id, $this->lead('01811000702')->owner_user_id, $this->lead('01811000703')->owner_user_id];
        $this->assertSame([$this->team[1]->id, $this->team[2]->id, $this->team[1]->id], array_map('intval', $owners));
    }

    public function test_with_hr_off_nobody_is_away_and_the_turn_goes_on(): void
    {
        $this->onLeave($this->team[0], LeaveApplication::APPROVED);
        $this->app->instance(PeopleOnLeave::class, new NoPeopleOnLeave);

        $this->assertSame($this->team[0]->id, (int) $this->lead('01811000711')->owner_user_id);
    }

    /** ⛔ CO: কোম্পানি-জোড়া নিয়ম লিডের শাখায় নাগাল নেই এমন সদস্যকে লিড দেয় না */
    public function test_a_member_who_cannot_reach_the_leads_branch_is_passed_over(): void
    {
        $home = (int) $this->company->defaultBranch()?->id;
        $other = (int) (\App\Models\Branch::query()->withoutGlobalScopes()->where('company_id', $this->company->id)->where('id', '!=', $home)->value('id')
            ?? \App\Models\Branch::query()->create(['company_id' => $this->company->id, 'code' => 'B-AWAY', 'name_en' => 'Other branch', 'type' => 'branch'])->id);
        $fence = fn (User $u) => \App\Models\UserDataScope::query()->create(['company_id' => $this->company->id, 'user_id' => $u->id,
            'scope_type' => \App\Models\UserDataScope::BRANCH, 'scope_id' => $other]);
        $fence($this->team[0]);
        app(\App\Core\Services\DataScope::class)->forget();

        $lead = $this->lead('01811000731');
        $this->assertSame($home, (int) $lead->branch_id);
        $this->assertSame($this->team[1]->id, (int) $lead->owner_user_id, 'Ana reaches only the other branch — the turn moves on');

        $fence($this->team[1]);
        $fence($this->team[2]);
        app(\App\Core\Services\DataScope::class)->forget();
        $assign = app(\App\Modules\Crm\Services\LeadAssignment::class);
        $stays = $this->lead('01811000732');
        $this->assertSame($this->actor->id, (int) $stays->owner_user_id, 'nobody reaches the branch — the lead stays with its writer');
        $this->assertNull($stays->assigned_by_rule_id);
        $this->assertFalse($assign->place($stays));
        $this->assertSame('no_member_reaches_branch', $assign->why);
    }

    public function test_a_full_hand_is_passed_over_and_when_all_are_full_the_lead_stays_with_its_writer(): void
    {
        AssignmentMember::query()->where('rule_id', $this->rule->id)->update(['max_open' => 1]);
        $first = $this->lead('01811000721');
        $second = $this->lead('01811000722');
        $third = $this->lead('01811000723');
        $this->assertSame([$this->team[0]->id, $this->team[1]->id, $this->team[2]->id],
            [(int) $first->owner_user_id, (int) $second->owner_user_id, (int) $third->owner_user_id]);

        $fourth = $this->lead('01811000724');
        $this->assertSame($this->actor->id, (int) $fourth->owner_user_id, 'everyone is full — no rule places it');
        $this->assertNull($fourth->assigned_by_rule_id);

        $first->forceFill(['status' => Lead::LOST])->save();
        $this->assertSame($this->team[0]->id, (int) $this->lead('01811000725')->owner_user_id, 'a freed hand takes the next one');
    }
}
