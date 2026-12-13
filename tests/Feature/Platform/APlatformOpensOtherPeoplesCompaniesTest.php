<?php

declare(strict_types=1);

namespace Tests\Feature\Platform;

use App\Core\Platform\Models\PlatformEvent;
use App\Core\Platform\Models\PlatformPlan;
use App\Core\Platform\Models\PlatformRequest;
use App\Core\Platform\PlatformRole;
use App\Core\Services\CompanyProvisioner;
use App\Http\Middleware\SuperAdminMustHaveTwoSteps;
use App\Models\Company;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * ⭐ প্ল্যাটফর্ম ব্যবস্থাপনা, ধাপ ক-এর প্রথম ভাগ — মালিক, ১৩ ডিসেম্বর ২০২৬: *"নতুন কোম্পানি শুধু আমি করব, গ্রাহক অনুরোধ করবে, নিজে
 *   নিবন্ধন করবে গ্রাহক, তিনটাই লাগবে"*; *"প্ল্যাটফর্মের কর্মী আমি ছাড়া আরও কয়েকজন"*; দাম ১,৫০০ / ১০,০০০ / ২০,০০০ / ৩০,০০০।
 *
 * ⛔ পাহারা: বন্ধ ইনস্টলে সব ৪০৪; কোম্পানির super_admin প্ল্যাটফর্মের কর্মী নন; তিন পথে কোম্পানি খোলে; ভূমিকা ধরে কাজ;
 *   প্ল্যাটফর্মের নিজের কোম্পানি স্থগিত হয় না; প্রতিটা বদল খাতায়।
 */
final class APlatformOpensOtherPeoplesCompaniesTest extends TestCase
{
    use RefreshDatabase;

    private Company $vendor;

    private User $owner;

    protected function setUp(): void
    {
        parent::setUp();

        config(['abos.platform.enabled' => true]);

        $this->vendor = app(CompanyProvisioner::class)->create(
            ['code' => 'MGO', 'name_en' => 'Managio'],
            ['code' => 'MGOHQ', 'name_en' => 'Head Office', 'is_default' => true],
            CompanyProvisioner::currentBangladeshiYear(),
        );

        $this->owner = User::factory()->create(['email' => 'boss@platform.test', 'is_active' => true]);
        app(CompanyProvisioner::class)->grantAccess($this->vendor, $this->owner);
        $this->owner->forceFill(['current_company_id' => $this->vendor->id, 'platform_role' => PlatformRole::ADMIN])->save();
        $this->vendor->forceFill(['platform_status' => 'vendor'])->save();
    }

    private function staff(string $role): User
    {
        $user = User::factory()->create(['is_active' => true]);
        $user->companies()->attach($this->vendor->id, ['is_active' => true]);
        $user->forceFill(['current_company_id' => $this->vendor->id, 'platform_role' => $role])->save();

        return $user;
    }

    public function test_the_owners_four_prices_are_rows(): void
    {
        $this->assertSame(['1500.00', '10000.00', '20000.00', '30000.00'],
            PlatformPlan::query()->orderBy('sort')->pluck('monthly_price')->map(fn ($p) => (string) $p)->all());
    }

    public function test_with_the_platform_off_every_door_is_404_and_nobody_is_staff(): void
    {
        config(['abos.platform.enabled' => false]);

        $this->actingAs($this->owner)->get(route('platform.index'))->assertNotFound();
        $this->get('/start')->assertNotFound();
        $this->assertFalse(PlatformRole::allows($this->owner, 'view'));
    }

    public function test_a_company_super_admin_without_a_platform_role_is_kept_out(): void
    {
        $this->owner->forceFill(['platform_role' => null])->save();

        $this->actingAs($this->owner)->get(route('platform.index'))->assertForbidden();
        $this->assertFalse($this->owner->can('platform.view'), '⛔ কোম্পানির super_admin প্ল্যাটফর্মে ঢুকে গেলেন।');
    }

    public function test_the_platform_opens_a_company_with_an_invitation_for_its_admin(): void
    {
        $this->actingAs($this->owner)->get(route('platform.index'))->assertOk()->assertSee('data-platform-companies', false);
        $this->get(route('platform.company.create'))->assertOk();

        $plan = PlatformPlan::query()->where('code', 'small')->firstOrFail();
        $response = $this->post(route('platform.company.store'), [
            'business_name' => 'Karim Store', 'business_type' => 'grocery', 'plan_id' => $plan->id, 'start' => 'trial',
            'admin_name' => 'Karim', 'email' => 'karim@store.test', 'mobile' => '01711000111',
        ])->assertSessionHasNoErrors();

        $company = Company::query()->where('name_en', 'Karim Store')->firstOrFail();
        $response->assertRedirect(route('platform.company.show', $company))->assertSessionHas('invite');

        $this->assertSame('trial', $company->platform_status);
        $this->assertSame($plan->id, $company->platform_plan_id);
        $this->assertNotNull($company->trial_ends_at);
        $this->assertSame('platform', $company->platform_origin);

        $admin = User::query()->where('email', 'karim@store.test')->firstOrFail();
        $this->assertTrue($admin->companies()->whereKey($company->id)->exists(), 'অ্যাডমিন নিজের কোম্পানিতে নেই।');
        $this->assertNull($admin->platform_role, '⛔ গ্রাহকের অ্যাডমিন প্ল্যাটফর্মের কর্মী হয়ে গেলেন।');
        $this->assertTrue(PlatformEvent::query()->where('company_id', $company->id)->where('action', 'opened')->exists());

        $this->get(route('platform.company.show', $company))->assertOk()->assertSee('data-platform-lifecycle', false);
    }

    public function test_a_customer_request_waits_then_approval_opens_it_and_a_return_needs_a_reason(): void
    {
        $this->post(route('platform.request.store'), [
            'business_name' => 'Seba Service Centre', 'business_type' => 'service_centre', 'contact_name' => 'Rumana',
            'mobile' => '01715998877', 'email' => 'rumana@seba.test',
        ])->assertSessionHasNoErrors()->assertSessionHas('requested');

        $request = PlatformRequest::query()->where('business_name', 'Seba Service Centre')->firstOrFail();
        $this->assertSame('pending', $request->status);
        $this->assertFalse(Company::query()->where('name_en', 'Seba Service Centre')->exists(), '⛔ অনুরোধেই কোম্পানি খুলে গেল।');

        $this->actingAs($this->owner)->get(route('platform.index'))->assertSee('Seba Service Centre');
        $this->post(route('platform.request.approve', $request), ['start' => 'active'])->assertSessionHasNoErrors()->assertSessionHas('invite');

        $company = Company::query()->where('name_en', 'Seba Service Centre')->firstOrFail();
        $this->assertSame('active', $company->platform_status);
        $this->assertSame('approved', $request->fresh()->status);

        $other = PlatformRequest::query()->create(['source' => 'request', 'status' => 'pending', 'business_name' => 'Spam Co', 'business_type' => 'other',
            'contact_name' => 'X', 'mobile' => '01700000000', 'email' => 'x@spam.test']);
        $this->post(route('platform.request.reject', $other), ['note' => ''])->assertSessionHasErrors('note');
        $this->post(route('platform.request.reject', $other), ['note' => 'ভুয়া'])->assertSessionHasNoErrors();
        $this->assertSame('rejected', $other->fresh()->status);
    }

    public function test_a_customer_signs_up_and_is_inside_a_trial_company_at_once(): void
    {
        $this->get('/start')->assertOk()->assertSee('data-platform-signup', false);

        $plan = PlatformPlan::query()->where('code', 'start')->firstOrFail();
        $this->post('/start', [
            'business_name' => 'Bismillah Mobile', 'business_type' => 'gadget_shop', 'plan_id' => $plan->id, 'contact_name' => 'Kamal',
            'mobile' => '01811223344', 'email' => 'kamal@bismillah.test', 'password' => 'Secret-pass-123',
            'password_confirmation' => 'Secret-pass-123', 'terms' => '1',
        ])->assertSessionHasNoErrors();

        $company = Company::query()->where('name_en', 'Bismillah Mobile')->firstOrFail();
        $this->assertSame('trial', $company->platform_status);
        $this->assertSame('signup', $company->platform_origin);
        $this->assertAuthenticatedAs(User::query()->where('email', 'kamal@bismillah.test')->firstOrFail());
    }

    public function test_a_filled_trap_field_opens_nothing(): void
    {
        $plan = PlatformPlan::query()->firstOrFail();
        $this->post('/start', ['website' => 'http://spam', 'business_name' => 'Bot Co', 'business_type' => 'other', 'plan_id' => $plan->id,
            'contact_name' => 'Bot', 'mobile' => '01811000000', 'email' => 'bot@bot.test', 'password' => 'Secret-pass-123',
            'password_confirmation' => 'Secret-pass-123', 'terms' => '1']);

        $this->assertFalse(Company::query()->where('name_en', 'Bot Co')->exists());
    }

    public function test_roles_decide_who_does_what(): void
    {
        $support = $this->staff(PlatformRole::SUPPORT);
        $billing = $this->staff(PlatformRole::BILLING);
        $viewer = $this->staff(PlatformRole::VIEWER);

        $this->actingAs($support)->post(route('platform.staff.store'), ['name' => 'X', 'email' => 'x@p.test', 'role' => 'viewer'])->assertForbidden();
        $this->actingAs($viewer)->post(route('platform.company.store'), [])->assertForbidden();

        $company = app(CompanyProvisioner::class)->create(['code' => 'TEN', 'name_en' => 'Tenant'], ['code' => 'TENHQ', 'name_en' => 'HQ', 'is_default' => true],
            CompanyProvisioner::currentBangladeshiYear());

        $this->actingAs($viewer)->post(route('platform.company.status', $company), ['to' => 'suspended', 'reason' => 'x'])->assertForbidden();
        $this->actingAs($billing)->post(route('platform.company.status', $company), ['to' => 'suspended', 'reason' => 'বকেয়া'])->assertSessionHasNoErrors();

        $company->refresh();
        $this->assertSame('suspended', $company->platform_status);
        $this->assertFalse((bool) $company->is_active, '⛔ স্থগিত কোম্পানিতে তবু ঢোকা যায়।');
        $this->assertTrue(PlatformEvent::query()->where('company_id', $company->id)->where('after', 'suspended')->where('reason', 'বকেয়া')->exists());
    }

    public function test_the_owner_adds_staff_and_cannot_change_their_own_role(): void
    {
        $this->actingAs($this->owner)->post(route('platform.staff.store'), ['name' => 'Rakib', 'email' => 'rakib@p.test', 'role' => 'support'])
            ->assertSessionHasNoErrors()->assertSessionHas('invite');

        $rakib = User::query()->where('email', 'rakib@p.test')->firstOrFail();
        $this->assertSame('support', $rakib->platform_role);
        $this->assertTrue($rakib->companies()->whereKey($this->vendor->id)->exists());

        $this->put(route('platform.staff.update', $this->owner), ['role' => 'viewer'])->assertStatus(409);
        $this->get(route('platform.staff.index'))->assertOk()->assertSee('rakib@p.test');
    }

    public function test_the_platforms_own_company_cannot_be_suspended(): void
    {
        $this->actingAs($this->owner)->post(route('platform.company.status', $this->vendor), ['to' => 'suspended', 'reason' => 'x'])->assertStatus(409);
        $this->assertSame('vendor', $this->vendor->fresh()->platform_status);
    }

    public function test_a_plan_price_change_is_written_down_and_a_viewer_cannot_make_it(): void
    {
        $plan = PlatformPlan::query()->where('code', 'start')->firstOrFail();
        $body = ['monthly_price' => '2000', 'max_users' => 3, 'max_branches' => 1, 'storage_mb' => 2048, 'trial_days' => 14];

        $this->actingAs($this->staff(PlatformRole::VIEWER))->put(route('platform.plan.update', $plan), $body)->assertForbidden();
        $this->actingAs($this->owner)->put(route('platform.plan.update', $plan), $body)->assertSessionHasNoErrors();

        $this->assertSame('2000.00', (string) $plan->fresh()->monthly_price);
        $this->assertTrue(PlatformEvent::query()->where('field', 'start.monthly_price')->where('before', '1500.00')->where('after', '2000')->exists());
    }

    public function test_platform_staff_must_have_two_steps_when_the_switch_is_on(): void
    {
        config(['abos.super_admin_two_step' => true]);

        $viewer = $this->staff(PlatformRole::VIEWER);
        $this->assertTrue(SuperAdminMustHaveTwoSteps::isRequiredFor($viewer));
        $this->actingAs($viewer)->get(route('platform.index'))->assertRedirect(route('mfa'));

        config(['abos.platform.enabled' => false]);
        $this->assertFalse(SuperAdminMustHaveTwoSteps::isRequiredFor($viewer->fresh()), 'প্ল্যাটফর্ম বন্ধ ইনস্টলে কর্মীর ভূমিকা কিছু নয়।');
    }
}
