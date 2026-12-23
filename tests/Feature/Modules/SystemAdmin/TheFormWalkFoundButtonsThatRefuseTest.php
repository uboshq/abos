<?php

declare(strict_types=1);

namespace Tests\Feature\Modules\SystemAdmin;

use App\Core\Services\CompanyProvisioner;
use App\Core\Services\PermissionSyncer;
use App\Core\Support\CompanyContext;
use App\Models\Company;
use App\Models\User;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

/**
 * ⛔ mgo ডেমোর ফর্ম-হাঁটা, দ্বিতীয় পাস (TCL, ২৩ ডিসেম্বর ২০২৬): পর্দায় বোতাম ছিল, চাপলে ৪০৩ — পর্দার মিথ্যা।
 *   ১ · নতুন কোম্পানি — পাতা খুলত, জমায় "কেবল গোটা ব্যবস্থার মালিক" (store-এর দরজা create-এ ছিল না)।
 *   ২ · ব্যবহারকারীর দুই ধাপ — মানুষটার অন্য কোম্পানিতে ভূমিকা আছে, যেখানে আমি মালিক নই: সার্ভার সেখানেও দেখে ([[UserPolicy::update()]])।
 */
final class TheFormWalkFoundButtonsThatRefuseTest extends TestCase
{
    use RefreshDatabase;

    private Company $company;

    private Company $other;

    private User $owner;

    private User $localOwner;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DemoSeeder::class);
        $this->company = Company::query()->where('code', 'TDEPOT')->firstOrFail();
        $this->owner = User::query()->where('email', 'owner@abos.test')->firstOrFail();
        $this->other = app(CompanyProvisioner::class)->create(['code' => 'WALKB', 'name_en' => 'Walk B'],
            ['code' => 'WALKBHQ', 'name_en' => 'Head Office', 'is_default' => true], CompanyProvisioner::currentBangladeshiYear());
        // ⓘ গোটা ব্যবস্থার মালিক নতুন কোম্পানিতেও মালিক
        app(CompanyProvisioner::class)->grantAccess($this->other, $this->owner);

        // ⓘ কেবল TDEPOT-এর মালিক
        $this->localOwner = User::factory()->create(['name' => 'Walk Local Owner', 'is_active' => true, 'current_company_id' => $this->company->id]);
        $this->localOwner->companies()->attach($this->company->id, ['is_active' => true]);
        CompanyContext::forCompany((int) $this->company->id,
            fn () => $this->localOwner->assignRole(Role::findOrCreate(PermissionSyncer::SUPER_ADMIN_ROLE, 'web')));
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        CompanyContext::set($this->company->id, $this->company->defaultBranch()?->id);
    }

    public function test_only_who_may_open_a_company_sees_the_button_or_the_page(): void
    {
        $this->actingAs($this->localOwner->fresh());
        $this->get(route('system_admin.company.index'))->assertOk()
            ->assertDontSee('href="'.route('system_admin.company.create').'"', false);
        $this->assertSame(403, $this->get(route('system_admin.company.create'))->status(), '⛔ যে জমা দিতে পারবেন না, তাঁর জন্য খোলার পাতা খুলল');

        $this->actingAs($this->owner->fresh());
        $this->get(route('system_admin.company.index'))->assertOk()
            ->assertSee('href="'.route('system_admin.company.create').'"', false);
        $this->get(route('system_admin.company.create'))->assertOk();
    }

    public function test_no_two_step_button_on_a_person_who_holds_a_role_in_a_company_i_do_not_own(): void
    {
        $both = User::factory()->create(['name' => 'Walk Both Companies', 'is_active' => true, 'current_company_id' => $this->company->id]);
        $both->companies()->attach($this->company->id, ['is_active' => true]);
        $both->companies()->attach($this->other->id, ['is_active' => true]);
        $twoStep = 'action="'.route('system_admin.user.two_step.set', $both).'"';

        // ⓘ অন্য কোম্পানিতে কোনো ক্ষমতা নেই — সার্ভার রাজি, তাই বোতামও আছে
        $this->actingAs($this->localOwner->fresh());
        $this->get(route('system_admin.user.index'))->assertOk()->assertSee('Walk Both Companies')->assertSee($twoStep, false);

        // ⓘ সেখানে একটা ভূমিকা — যেখানে আমি মালিক নই; সার্ভার না বলে, বোতামও নেই
        CompanyContext::forCompany((int) $this->other->id,
            fn () => $both->assignRole(Role::findOrCreate(PermissionSyncer::ADMIN_ROLE, 'web')));
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        CompanyContext::set($this->company->id, $this->company->defaultBranch()?->id);

        $this->actingAs($this->localOwner->fresh());
        $this->get(route('system_admin.user.index'))->assertOk()->assertSee('Walk Both Companies')->assertDontSee($twoStep, false);
        $this->assertSame(403, $this->put(route('system_admin.user.two_step.set', $both), ['required' => 1])->status(),
            'প্রস্তুতিটাই ভুল — সার্ভার এই বদলে রাজি, তাহলে বোতাম লুকানো ভুল হত।');

        // ⓘ দুই কোম্পানিরই মালিক — বোতাম আছে
        $this->actingAs($this->owner->fresh());
        $this->get(route('system_admin.user.index'))->assertOk()->assertSee($twoStep, false);
    }
}
