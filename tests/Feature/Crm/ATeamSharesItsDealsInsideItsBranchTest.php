<?php

declare(strict_types=1);

namespace Tests\Feature\Crm;

use App\Core\Contracts\DealTeams;
use App\Core\Support\CompanyContext;
use App\Models\Branch;
use App\Models\Company;
use App\Models\User;
use App\Modules\Crm\Models\SharingRule;
use App\Modules\Crm\Models\Territory;
use App\Modules\Crm\Models\TerritoryMember;
use App\Modules\Crm\Services\SharingRules;
use App\Modules\Customer\Models\Customer;
use App\Modules\MasterData\Models\Location;
use App\Modules\Sales\Models\Opportunity;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

/**
 * ⭐ CRM পঞ্চম ফাঁক ৩৮ — শেয়ারিং নিয়ম ([[SharingRules]], [[Teams::widen()]])।
 *
 * ⛔ যা ধরে: খ দল ক দলের ডিল দেখে নিয়মের শাখায়, অন্য শাখার গ্রাহকের ডিল নয় (শাখার দেয়াল); "দেখা" নিয়মে বদলানো নয়, "বদলানো" নিয়মে
 *   হ্যাঁ; নিয়ম বন্ধ হলে কিছুই নয়; নিয়মের শাখা নাগালের বাইরে হলে নিয়ম ঘুমায়; পাতা চাবি ছাড়া নয়; দল নিজের সাথে ভাগ করে না।
 */
final class ATeamSharesItsDealsInsideItsBranchTest extends TestCase
{
    use RefreshDatabase;

    private Company $company;

    private int $branch;

    private int $other;

    private User $seller;

    private User $viewer;

    private Territory $teamA;

    private Territory $teamB;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DemoSeeder::class);
        $this->company = Company::query()->where('code', 'TDEPOT')->firstOrFail();
        $this->branch = (int) $this->company->defaultBranch()?->id;
        $this->other = (int) (Branch::query()->withoutGlobalScopes()->where('company_id', $this->company->id)->where('id', '!=', $this->branch)->value('id')
            ?? Branch::query()->create(['company_id' => $this->company->id, 'code' => 'B-SHARE', 'name_en' => 'Other branch', 'type' => 'branch'])->id);
        CompanyContext::set($this->company->id, $this->branch);
        $this->actingAs(User::query()->where('email', 'owner@abos.test')->firstOrFail());

        $this->seller = $this->person('seller@share.test');
        $this->viewer = $this->person('viewer@share.test');
        foreach (['A' => $this->seller, 'B' => $this->viewer] as $n => $member) {
            $place = Location::query()->create(['company_id' => $this->company->id, 'branch_id' => $this->branch, 'code' => 'SH-'.$n,
                'name_en' => 'Area '.$n, 'level' => Location::AREA, 'is_active' => true]);
            $team = Territory::query()->create(['company_id' => $this->company->id, 'name' => 'Team '.$n, 'location_id' => $place->id, 'is_active' => true]);
            TerritoryMember::query()->create(['company_id' => $this->company->id, 'territory_id' => $team->id, 'user_id' => $member->id]);
            $n === 'A' ? $this->teamA = $team : $this->teamB = $team;
        }
    }

    private function person(string $email): User
    {
        $user = User::factory()->create(['email' => $email, 'is_active' => true, 'current_company_id' => $this->company->id,
            'current_branch_id' => $this->branch, 'view_all_branches' => true]);
        $user->companies()->attach($this->company->id, ['is_active' => true]);
        Permission::findOrCreate('sales.opportunity.view', 'web');
        $user->givePermissionTo('sales.opportunity.view');
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        return $user->fresh();
    }

    private function deal(string $no, int $branchId): Opportunity
    {
        app(\App\Modules\Sales\Services\OpportunityService::class)->ensureStages(); // ⓘ ধাপগুলো অলসভাবে বসে — ডেমো বীজে নেই (rt21v2)
        $customer = Customer::query()->withoutGlobalScopes()->where('company_id', $this->company->id)->where('branch_id', $branchId)->orderBy('id')->first()
            ?? tap(Customer::query()->withoutGlobalScopes()->where('company_id', $this->company->id)->orderBy('id')->firstOrFail()
                ->replicate(['public_id'])->forceFill(['branch_id' => $branchId, 'code' => 'SH-'.$branchId]))->save();

        return Opportunity::query()->create(['document_no' => $no, 'title' => 'Deal '.$no, 'customer_id' => $customer->id,
            'salesperson_user_id' => $this->seller->id, 'stage_id' => DB::table('sal_opportunity_stages')->where('company_id', $this->company->id)->value('id')]);
    }

    /** @return list<string> */
    private function seenBy(User $user): array
    {
        $this->actingAs($user);
        app()->forgetInstance(SharingRules::class);

        return Opportunity::query()->visibleTo($user)->whereIn('document_no', ['SH-1', 'SH-2'])->orderBy('document_no')->pluck('document_no')->all();
    }

    public function test_the_other_team_sees_the_deals_in_the_rules_branch_only(): void
    {
        $here = $this->deal('SH-1', $this->branch);
        $this->deal('SH-2', $this->other);
        $this->assertSame([], $this->seenBy($this->viewer), 'no rule, no sharing');

        $rule = app(SharingRules::class)->save($this->company->id, $this->branch, $this->teamA->id, $this->teamB->id, 'view');
        $this->assertSame(['SH-1'], $this->seenBy($this->viewer), 'the other branch stays behind its wall');
        $this->assertFalse(app(DealTeams::class)->mayEdit($this->viewer, $here->id, (int) $here->customer_id), 'see is not change');

        app(SharingRules::class)->save($this->company->id, $this->branch, $this->teamA->id, $this->teamB->id, 'edit');
        $this->actingAs($this->viewer);
        $this->assertTrue(app(DealTeams::class)->mayEdit($this->viewer, $here->id, (int) $here->customer_id));

        app(SharingRules::class)->toggle($rule->fresh());
        $this->assertSame([], $this->seenBy($this->viewer), 'a rule turned off shares nothing');
    }

    public function test_a_rule_in_a_branch_out_of_reach_sleeps(): void
    {
        $this->deal('SH-1', $this->branch);
        app(SharingRules::class)->save($this->company->id, $this->branch, $this->teamA->id, $this->teamB->id, 'view');
        $this->viewer->forceFill(['view_all_branches' => false, 'current_branch_id' => $this->other])->save();
        // ⓘ অনুরোধে প্রসঙ্গের শাখা মানুষের বাছা শাখাই — DataScope প্রসঙ্গটা আগে পড়ে (crmr3: প্রসঙ্গ আগের শাখায় থেকে নিয়মটা জাগিয়ে রাখছিল)
        CompanyContext::set($this->company->id, $this->other);

        $this->assertSame([], $this->seenBy($this->viewer->fresh()));
    }

    public function test_the_page_needs_its_key_and_a_team_does_not_share_with_itself(): void
    {
        $this->actingAs($this->viewer)->get(route('crm.sharing.index'))->assertForbidden();

        $this->actingAs(User::query()->where('email', 'owner@abos.test')->firstOrFail());
        $this->get(route('crm.sharing.index'))->assertOk()->assertSee('data-sharing-totals', false);
        $this->post(route('crm.sharing.store'), ['from_territory_id' => $this->teamA->id, 'to_territory_id' => $this->teamA->id, 'access' => 'view'])
            ->assertSessionHasErrors('to_territory_id');
        $this->post(route('crm.sharing.store'), ['from_territory_id' => $this->teamA->id, 'to_territory_id' => $this->teamB->id, 'access' => 'edit'])
            ->assertSessionHasNoErrors();
        $this->assertSame('edit', SharingRule::query()->withoutGlobalScopes()->value('access'));
    }
}
