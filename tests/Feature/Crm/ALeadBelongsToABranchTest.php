<?php

declare(strict_types=1);

namespace Tests\Feature\Crm;

use App\Core\Support\CompanyContext;
use App\Models\Branch;
use App\Models\Company;
use App\Models\User;
use App\Modules\Crm\Services\CustomObjects;
use App\Modules\Sales\Models\Lead;
use App\Modules\Sales\Services\LeadService;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

/**
 * ⭐ লিড একটা শাখার (CO-র সিদ্ধান্ত, ১৯ ডিসেম্বর ২০২৬) — হেডারের শাখা লিডও ছাঁকে, পুরনো লিড শাখা পায়,
 * custom object-এর লিড-জোড়া একই শাখার, একই মানুষ শাখাপিছু আলাদা লিড।
 */
final class ALeadBelongsToABranchTest extends TestCase
{
    use RefreshDatabase;

    private Company $company;

    private int $main;

    private int $other;

    private User $owner;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DemoSeeder::class);
        $this->company = Company::query()->where('code', 'TDEPOT')->firstOrFail();
        $this->main = (int) $this->company->defaultBranch()?->id;
        $this->other = (int) (Branch::query()->where('company_id', $this->company->id)->where('id', '!=', $this->main)->value('id')
            ?? Branch::query()->create(['company_id' => $this->company->id, 'code' => 'B-OTHER', 'name_en' => 'Other branch', 'type' => 'branch'])->id);
        CompanyContext::set($this->company->id, $this->main);
        $this->owner = User::query()->where('email', 'owner@abos.test')->firstOrFail();
        $this->actingAs($this->owner);
    }

    /** @param list<string> $keys */
    private function person(array $keys, int $branch): User
    {
        $user = User::factory()->create(['is_active' => true, 'current_company_id' => $this->company->id,
            'current_branch_id' => $branch, 'view_all_branches' => false]);
        $user->companies()->attach($this->company->id, ['is_active' => true]);
        foreach ($keys as $key) {
            Permission::findOrCreate($key, 'web');
        }
        $user->givePermissionTo($keys);
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        return $user->fresh();
    }

    public function test_a_new_lead_sits_in_the_header_branch_and_another_branchs_lead_is_not_seen(): void
    {
        $here = app(LeadService::class)->create(['name' => 'Here Store', 'phone' => '01711000001', 'source' => 'other'], $this->owner);
        $this->assertSame($this->main, (int) $here->branch_id);

        $there = CompanyContext::inBranch($this->other, fn () => app(LeadService::class)
            ->create(['name' => 'There Store', 'phone' => '01711000002', 'source' => 'other'], $this->owner));
        $this->assertSame($this->other, (int) $there->branch_id);

        $rep = $this->person(['sales.lead.view', 'sales.lead.manage'], $this->main);
        $this->actingAs($rep);
        $seen = Lead::query()->pluck('id')->map(fn ($id) => (int) $id)->all();
        $this->assertContains((int) $here->id, $seen);
        $this->assertNotContains((int) $there->id, $seen);

        $this->get(route('sales.lead.show', $there->id))->assertNotFound();
        $this->get(route('sales.lead.show', $here->id))->assertOk();
    }

    public function test_one_cannot_write_a_lead_into_a_branch_out_of_reach_nor_with_a_place_of_another_branch(): void
    {
        $rep = $this->person(['sales.lead.view', 'sales.lead.manage'], $this->main);
        \App\Models\UserDataScope::query()->create(['company_id' => $this->company->id, 'user_id' => $rep->id,
            'scope_type' => \App\Models\UserDataScope::BRANCH, 'scope_id' => $this->main, 'created_by' => $this->owner->id]);
        app(\App\Core\Services\DataScope::class)->forget();

        try {
            CompanyContext::inBranch($this->other, fn () => app(LeadService::class)->create(['name' => 'Far', 'source' => 'other'], $rep));
            $this->fail('a lead went into a branch out of reach');
        } catch (ValidationException) {
            $this->addToAssertionCount(1);
        }

        $place = DB::table('mdm_locations')->insertGetId(['company_id' => $this->company->id, 'branch_id' => $this->other, 'code' => 'FAR-ST',
            'name_en' => 'Far street', 'level' => 'area', 'is_active' => true, 'created_at' => now(), 'updated_at' => now()]);
        $this->expectException(ValidationException::class);
        app(LeadService::class)->create(['name' => 'Wrong place', 'source' => 'other', 'location_id' => $place], $this->owner);
    }

    public function test_old_leads_get_the_branch_of_their_place_else_the_main_branch(): void
    {
        $place = DB::table('mdm_locations')->insertGetId(['company_id' => $this->company->id, 'branch_id' => $this->other, 'code' => 'OLD-ST',
            'name_en' => 'Old street', 'level' => 'area', 'is_active' => true, 'created_at' => now(), 'updated_at' => now()]);
        $byPlace = CompanyContext::inBranch($this->other, fn () => app(LeadService::class)
            ->create(['name' => 'Old by place', 'source' => 'other', 'location_id' => $place], $this->owner));
        $bare = app(LeadService::class)->create(['name' => 'Old bare', 'source' => 'other'], $this->owner);
        DB::table('sal_leads')->whereIn('id', [$byPlace->id, $bare->id])->update(['branch_id' => null]);

        $step = require base_path('app/Modules/Sales/Database/Migrations/2027_12_19_110000_a_lead_belongs_to_a_branch.php');
        $step->up();

        $this->assertSame($this->other, (int) DB::table('sal_leads')->where('id', $byPlace->id)->value('branch_id'));
        $this->assertSame($this->main, (int) DB::table('sal_leads')->where('id', $bare->id)->value('branch_id'));
    }

    public function test_a_custom_record_links_only_a_lead_of_its_own_branch(): void
    {
        $kind = app(CustomObjects::class)->define($this->company->id, ['name_en' => 'Site visit', 'links_to' => 'lead'], $this->owner->id);
        $there = CompanyContext::inBranch($this->other, fn () => app(LeadService::class)
            ->create(['name' => 'There Store', 'phone' => '01711000009', 'source' => 'other'], $this->owner));

        $record = app(CustomObjects::class)->write($kind, $this->other, ['title' => 'Visit one', 'lead_id' => $there->id], [], (int) $this->owner->id);
        $this->assertSame((int) $there->id, (int) $record->lead_id);

        $this->expectException(InvalidArgumentException::class);
        app(CustomObjects::class)->write($kind, $this->main, ['title' => 'Visit two', 'lead_id' => $there->id], [], (int) $this->owner->id);
    }

    public function test_the_same_phone_in_two_branches_makes_two_leads_from_the_web_form(): void
    {
        $forms = app(\App\Modules\Crm\Services\WebForms::class);
        $here = app(LeadService::class)->create(['name' => 'Same Phone', 'phone' => '01711000077', 'source' => 'other'], $this->owner);

        $this->assertSame((int) $here->id, (int) $forms->openLeadFor($this->company->id, '01711000077', null, null, $this->main)?->id);
        $this->assertNull($forms->openLeadFor($this->company->id, '01711000077', null, null, $this->other));
    }
    public function test_moving_a_lead_to_a_place_of_another_branch_is_refused(): void
    {
        $lead = app(LeadService::class)->create(['name' => 'Moves', 'phone' => '01711000031', 'source' => 'other'], $this->owner);
        $far = DB::table('mdm_locations')->insertGetId(['company_id' => $this->company->id, 'branch_id' => $this->other, 'code' => 'MOVE-FAR',
            'name_en' => 'Far', 'level' => 'area', 'is_active' => true, 'created_at' => now(), 'updated_at' => now()]);
        $near = DB::table('mdm_locations')->insertGetId(['company_id' => $this->company->id, 'branch_id' => $this->main, 'code' => 'MOVE-NEAR',
            'name_en' => 'Near', 'level' => 'area', 'is_active' => true, 'created_at' => now(), 'updated_at' => now()]);

        $moved = app(LeadService::class)->update($lead, ['name' => 'Moves', 'source' => 'other', 'location_id' => $near], $this->owner);
        $this->assertSame($near, (int) $moved->location_id);

        try {
            app(LeadService::class)->update($moved, ['name' => 'Moves', 'source' => 'other', 'location_id' => $far], $this->owner);
            $this->fail('a lead moved to a place of another branch');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('location_id', $e->errors());
        }
        $this->assertSame($near, (int) $lead->fresh()->location_id);
    }

    public function test_with_all_branches_in_the_header_the_form_must_name_a_branch_in_reach(): void
    {
        $this->owner->forceFill(['current_branch_id' => null])->save();
        $before = Lead::query()->withoutGlobalScopes()->count();

        $this->actingAs($this->owner)->post(route('sales.lead.store'), ['name' => 'No Branch', 'source' => 'other'])
            ->assertSessionHasErrors('branch_id');
        $this->assertSame($before, Lead::query()->withoutGlobalScopes()->count());

        $this->actingAs($this->owner)->post(route('sales.lead.store'), ['name' => 'Named Branch', 'source' => 'other', 'branch_id' => $this->other])
            ->assertRedirect()->assertSessionHasNoErrors();
        $this->assertSame($this->other, (int) Lead::query()->withoutGlobalScopes()->where('name', 'Named Branch')->value('branch_id'));

        CompanyContext::set($this->company->id, null);
        $this->expectException(ValidationException::class);
        app(LeadService::class)->create(['name' => 'Service With No Branch', 'source' => 'other'], $this->owner);
    }

    public function test_a_given_branch_out_of_reach_is_refused_too(): void
    {
        $rep = $this->person(['sales.lead.view', 'sales.lead.manage'], $this->main);
        \App\Models\UserDataScope::query()->create(['company_id' => $this->company->id, 'user_id' => $rep->id,
            'scope_type' => \App\Models\UserDataScope::BRANCH, 'scope_id' => $this->main, 'created_by' => $this->owner->id]);
        app(\App\Core\Services\DataScope::class)->forget();

        $this->expectException(ValidationException::class);
        app(LeadService::class)->create(['name' => 'Given Far', 'source' => 'other', 'branch_id' => $this->other], $rep);
    }

    public function test_an_import_with_all_branches_open_needs_a_branch_code_per_row(): void
    {
        $code = (string) Branch::query()->whereKey($this->other)->value('code');
        CompanyContext::set($this->company->id, null);
        $importer = app(\App\Modules\Crm\Imports\LeadImporter::class);
        $row = ['name' => 'Imported', 'contact_person' => '', 'phone' => '01811000444', 'email' => '', 'address' => '',
            'source' => 'referral', 'owner_email' => '', 'notes' => ''];

        $this->assertContains('branch_code: give a branch code of yours (or open one branch first)', $importer->check($row));
        $this->assertSame([], $importer->check($row + ['branch_code' => $code]));

        $importer->import($row + ['branch_code' => $code]);
        $this->assertSame($this->other, (int) Lead::query()->withoutGlobalScopes()->where('phone', '01811000444')->value('branch_id'));

        CompanyContext::set($this->company->id, $this->main);
        $this->assertNotSame([], $importer->check($row + ['branch_code' => $code]), 'another branch\'s code while one branch is open');
    }

    public function test_a_converted_lead_makes_its_customer_in_the_leads_branch(): void
    {
        $lead = CompanyContext::inBranch($this->other, fn () => app(LeadService::class)
            ->create(['name' => 'Converts', 'phone' => '01711000055', 'source' => 'other'], $this->owner));

        $customer = app(LeadService::class)->convert($lead, ['name_en' => 'Converts'], $this->owner);

        $this->assertSame($this->other, (int) $customer->branch_id);
        $this->assertSame((int) $customer->id, (int) $lead->fresh()->customer_id);
    }
}
