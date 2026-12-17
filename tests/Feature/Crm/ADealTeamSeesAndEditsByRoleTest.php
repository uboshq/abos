<?php

declare(strict_types=1);

namespace Tests\Feature\Crm;

use App\Core\Support\CompanyContext;
use App\Models\Company;
use App\Models\Notification;
use App\Models\User;
use App\Modules\Crm\Models\TeamMember;
use App\Modules\Customer\Models\Customer;
use App\Modules\Sales\Models\Opportunity;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

/**
 * ⭐ CRM দ্বিতীয় ফাঁক ১০ — সুযোগ আর গ্রাহকের দল ([[Teams]], [[DealTeams]], [[OpportunityService::mayEdit()]])।
 *
 * ⓘ যা ধরে: দলের বাইরের বিক্রয়কর্মী অন্যের সুযোগ দেখেন না; "দেখা" ভূমিকায় দেখেন কিন্তু বদলের পাতা ৪০৩;
 *   "লেখা" ভূমিকায় বদলাতে পারেন; গ্রাহকের দলে থাকলে সেই গ্রাহকের সব সুযোগ, পরে খোলাটাও; বিক্রয়কর্মী নিজের সুযোগের দল সাজান,
 *   অন্যেরটা নয়; দলে নেওয়া মানুষ খবর পান; বাদ দিলে দেখাও বন্ধ।
 */
final class ADealTeamSeesAndEditsByRoleTest extends TestCase
{
    use RefreshDatabase;

    private Company $company;

    private User $seller;

    private User $mate;

    private int $stage;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DemoSeeder::class);
        $this->company = Company::query()->where('code', 'TDEPOT')->firstOrFail();
        CompanyContext::set($this->company->id, $this->company->defaultBranch()?->id);
        $this->seller = $this->person('Seller Sohel', ['sales.opportunity.view', 'crm.team.manage']);
        $this->mate = $this->person('Mate Mitu', ['sales.opportunity.view']);
        $this->stage = (int) DB::table('sal_opportunity_stages')->insertGetId([
            'company_id' => $this->company->id, 'code' => 'TEAM-OPEN', 'name_en' => 'Team open', 'probability' => 40,
            'is_won' => false, 'is_lost' => false, 'is_active' => true, 'sort_order' => 90, 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    /** @param  list<string>  $keys */
    private function person(string $name, array $keys): User
    {
        $user = User::factory()->create(['name' => $name, 'is_active' => true, 'current_company_id' => $this->company->id,
            'current_branch_id' => $this->company->defaultBranch()?->id]);
        $user->companies()->attach($this->company->id, ['is_active' => true]);
        foreach ($keys as $key) {
            Permission::findOrCreate($key, 'web');
        }
        $user->givePermissionTo($keys);
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        return $user->fresh();
    }

    private function deal(int $salesperson, ?int $customerId = null): int
    {
        return (int) DB::table('sal_opportunities')->insertGetId([
            'public_id' => (string) Str::uuid7(), 'company_id' => $this->company->id,
            'document_no' => 'OP-'.Str::random(6), 'title' => 'Team deal', 'stage_id' => $this->stage, 'estimated_value' => '1000', 'probability' => 40,
            'expected_close_date' => now()->addDays(10)->toDateString(), 'salesperson_user_id' => $salesperson, 'customer_id' => $customerId,
            'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    public function test_read_sees_and_edit_changes_and_removal_shuts(): void
    {
        $deal = $this->deal($this->seller->id);
        $this->actingAs($this->mate)->get(route('sales.opportunity.show', $deal))->assertNotFound();

        $this->actingAs($this->seller)->post(route('crm.team.add'), ['type' => 'opportunity', 'id' => $deal, 'user_id' => $this->mate->id, 'role' => 'sales_engineer', 'access' => 'read'])
            ->assertSessionHasNoErrors();
        $this->assertSame(1, Notification::query()->where('user_id', $this->mate->id)->where('type', 'crm.team_added')->count());

        $this->actingAs($this->mate)->get(route('sales.opportunity.show', $deal))->assertOk()->assertDontSee(route('sales.opportunity.edit', $deal), false);
        $this->get(route('sales.opportunity.edit', $deal))->assertForbidden();
        $this->put(route('sales.opportunity.update', $deal), ['title' => 'Changed'])->assertForbidden();

        $this->actingAs($this->seller)->post(route('crm.team.add'), ['type' => 'opportunity', 'id' => $deal, 'user_id' => $this->mate->id, 'role' => 'sales_engineer', 'access' => 'edit'])
            ->assertSessionHasNoErrors();
        $this->assertSame(1, TeamMember::query()->count());
        $this->assertSame(1, Notification::query()->where('user_id', $this->mate->id)->where('type', 'crm.team_added')->count());
        $this->actingAs($this->mate)->get(route('sales.opportunity.edit', $deal))->assertOk();

        $row = TeamMember::query()->firstOrFail();
        $this->actingAs($this->seller)->post(route('crm.team.remove', $row->id))->assertSessionHasNoErrors();
        $this->actingAs($this->mate)->get(route('sales.opportunity.show', $deal))->assertNotFound();
    }

    public function test_a_seller_arranges_only_their_own_deals_team(): void
    {
        $theirs = $this->deal($this->mate->id);
        $this->actingAs($this->seller)->post(route('crm.team.add'), ['type' => 'opportunity', 'id' => $theirs, 'user_id' => $this->seller->id, 'role' => 'other', 'access' => 'edit'])
            ->assertNotFound();

        $mine = $this->deal($this->seller->id);
        $this->actingAs($this->mate)->post(route('crm.team.add'), ['type' => 'opportunity', 'id' => $mine, 'user_id' => $this->mate->id, 'role' => 'other', 'access' => 'edit'])
            ->assertForbidden();
        $this->assertSame(0, TeamMember::query()->count());
    }

    public function test_a_customer_team_sees_every_deal_of_that_customer_even_a_new_one(): void
    {
        $boss = User::query()->where('email', 'owner@abos.test')->firstOrFail();
        Permission::findOrCreate('crm.team.manage', 'web');
        $boss->givePermissionTo('crm.team.manage');
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        $customer = Customer::query()->inViewedBranch()->firstOrFail();
        $first = $this->deal($this->seller->id, $customer->id);

        $this->actingAs($boss->fresh())->post(route('crm.team.add'), ['type' => 'customer', 'id' => $customer->id, 'user_id' => $this->mate->id, 'role' => 'support', 'access' => 'read'])
            ->assertSessionHasNoErrors();
        $later = $this->deal($this->seller->id, $customer->id);
        $other = $this->deal($this->seller->id);

        $seen = Opportunity::query()->visibleTo($this->mate)->pluck('id')->map(fn ($v) => (int) $v)->all();
        $this->assertContains($first, $seen);
        $this->assertContains($later, $seen);
        $this->assertNotContains($other, $seen);
        $this->actingAs($this->mate)->get(route('sales.opportunity.edit', $later))->assertForbidden();
    }

    /** ⛔ দলের সদস্য বাড়তি কিছু দেখেন না: তালিকা আর তার মোট কেবল ভাগ করা সুযোগের, পূর্বাভাসে তাঁর ভাগ শূন্য */
    public function test_a_member_sees_no_more_than_the_shared_deal_in_lists_totals_and_forecast(): void
    {
        $shared = $this->deal($this->seller->id);
        $hidden = $this->deal($this->seller->id);
        DB::table('sal_opportunities')->where('id', $hidden)->update(['title' => 'Hidden deal', 'estimated_value' => '7777']);
        $this->actingAs($this->seller)->post(route('crm.team.add'), ['type' => 'opportunity', 'id' => $shared, 'user_id' => $this->mate->id, 'role' => 'support', 'access' => 'read'])
            ->assertSessionHasNoErrors();

        $this->actingAs($this->mate)->get(route('sales.opportunity.index'))->assertOk()
            ->assertSee('Team deal')->assertDontSee('Hidden deal')->assertDontSee('7,777');
        $this->assertSame([$shared], Opportunity::query()->visibleTo($this->mate)->where('stage_id', $this->stage)->pluck('id')->map(fn ($v) => (int) $v)->all());
        $this->assertSame([], app(\App\Modules\Crm\Services\Forecasts::class)->byProduct($this->company->id, \Carbon\CarbonImmutable::now(), $this->mate->id));
    }
}
