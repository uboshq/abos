<?php

declare(strict_types=1);

namespace Tests\Feature\Platform;

use App\Core\Platform\PlatformRole;
use App\Core\Services\CompanyProvisioner;
use App\Models\Company;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * ⭐ মালিক, ১৪ ডিসেম্বর ২০২৬: *"প্ল্যাটফর্ম অ্যাডমিন… সমস্ত ফুল পাওয়ার… প্ল্যাটফর্ম অ্যাডমিনও একজনই হবে… সহযোগী লাগে… তাদের জন্য
 *   আলাদা রুল ক্রিয়েট করতে পারবে"*; "Owner" নামে কোনো রোল নয়।
 *
 * ⛔ পাহারা: পর্দা থেকে কাউকে অ্যাডমিন বানানো যায় না, অ্যাডমিনকে নামানো যায় না; দ্বিতীয় অ্যাডমিন কমান্ডেও আটকায়, `--transfer`-এ
 *   হস্তান্তর; অনবোর্ডিং কোম্পানি খোলে কিন্তু দাম ছোঁয় না; অ্যাডমিনের বানানো ভূমিকা ঠিক টিক দেওয়া কাজগুলোই পারে, "কর্মী" কখনো নয়।
 */
final class OnePlatformAdminAndRolesTheAdminMakesTest extends TestCase
{
    use RefreshDatabase;

    private Company $vendor;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        config(['abos.platform.enabled' => true]);

        $this->vendor = app(CompanyProvisioner::class)->create(
            ['code' => 'MGO', 'name_en' => 'Managio'],
            ['code' => 'MGOHQ', 'name_en' => 'Head Office', 'is_default' => true],
            CompanyProvisioner::currentBangladeshiYear(),
        );

        $this->admin = User::factory()->create(['email' => 'boss@platform.test', 'is_active' => true]);
        app(CompanyProvisioner::class)->grantAccess($this->vendor, $this->admin);
        $this->admin->forceFill(['current_company_id' => $this->vendor->id, 'platform_role' => PlatformRole::ADMIN])->save();
        $this->vendor->forceFill(['platform_status' => 'vendor'])->save();
    }

    private function staff(string $role, string $email): User
    {
        $user = User::factory()->create(['email' => $email, 'is_active' => true]);
        $user->companies()->attach($this->vendor->id, ['is_active' => true]);
        $user->forceFill(['current_company_id' => $this->vendor->id, 'platform_role' => $role])->save();

        return $user;
    }

    public function test_no_role_is_called_owner_and_the_admin_can_do_everything(): void
    {
        $this->assertNotContains('owner', PlatformRole::ROLES);
        $this->assertSame('প্ল্যাটফর্ম অ্যাডমিন', PlatformRole::label(PlatformRole::ADMIN));
        $this->assertSame(array_keys(PlatformRole::ABILITIES), PlatformRole::abilitiesOf(PlatformRole::ADMIN), 'অ্যাডমিন সব কাজ পারেন');
        $this->assertArrayNotHasKey(PlatformRole::ADMIN, PlatformRole::assignable(), 'অ্যাডমিনের আসন কাউকে দেওয়ার তালিকায় নেই');
        $this->assertSame(['support', 'onboarding', 'billing', 'viewer'], array_keys(PlatformRole::assignable()));
    }

    public function test_the_screen_cannot_make_a_second_admin_or_demote_the_admin(): void
    {
        $this->actingAs($this->admin)
            ->post(route('platform.staff.store'), ['name' => 'X', 'email' => 'x@p.test', 'role' => PlatformRole::ADMIN])
            ->assertSessionHasErrors('role');
        $this->assertDatabaseMissing('users', ['email' => 'x@p.test']);

        $support = $this->staff(PlatformRole::SUPPORT, 'sup@p.test');
        $this->put(route('platform.staff.update', $support), ['role' => PlatformRole::ADMIN])->assertSessionHasErrors('role');
        $this->assertSame(PlatformRole::SUPPORT, $support->fresh()->platform_role);

        // ⛔ পুরনো লেখা "owner" আর কাউকে কিছু দেয় না
        $old = $this->staff('owner', 'old@p.test');
        $this->assertNull(PlatformRole::of($old));
        $this->assertSame(1, User::query()->where('platform_role', PlatformRole::ADMIN)->count());
    }

    public function test_the_command_keeps_one_admin_and_hands_the_seat_over_only_when_told(): void
    {
        $next = $this->staff(PlatformRole::SUPPORT, 'next@p.test');

        $this->artisan('platform:staff', ['email' => 'next@p.test'])->assertFailed();
        $this->assertSame(PlatformRole::ADMIN, $this->admin->fresh()->platform_role);

        $this->artisan('platform:staff', ['email' => 'next@p.test', '--transfer' => true])->assertSuccessful();
        $this->assertSame(PlatformRole::ADMIN, $next->fresh()->platform_role);
        $this->assertNull($this->admin->fresh()->platform_role, 'আগের অ্যাডমিন আসন ছাড়েন');
        $this->assertSame(1, User::query()->where('platform_role', PlatformRole::ADMIN)->count());
        $this->assertDatabaseHas('platform_events', ['action' => 'staff_role', 'before' => PlatformRole::ADMIN, 'after' => '—']);
    }

    public function test_onboarding_opens_companies_but_never_touches_prices_or_staff(): void
    {
        $onboarding = $this->staff(PlatformRole::ONBOARDING, 'onb@p.test');

        $this->assertTrue(PlatformRole::allows($onboarding, 'open'));
        $this->assertFalse(PlatformRole::allows($onboarding, 'plans'));
        $this->assertFalse(PlatformRole::allows($onboarding, 'lifecycle'));
        $this->assertFalse(PlatformRole::allows($onboarding, 'staff'));
    }

    public function test_the_admin_makes_a_role_and_its_holder_does_exactly_the_ticked_work(): void
    {
        $this->actingAs($this->admin)
            ->post(route('platform.staff.roles.save'), ['name' => 'সাপোর্ট + বিলিং', 'abilities' => ['view', 'plans', 'staff']])
            ->assertSessionHasErrors('abilities.2');

        $this->post(route('platform.staff.roles.save'), ['name' => 'সাপোর্ট + বিলিং', 'abilities' => ['view', 'plans']])->assertRedirect();
        $key = (string) DB::table('platform_roles')->value('key');
        $this->assertStringStartsWith('custom_', $key);
        $this->assertSame('সাপোর্ট + বিলিং', PlatformRole::assignable()[$key] ?? null);

        $this->post(route('platform.staff.store'), ['name' => 'Mitu', 'email' => 'mitu@p.test', 'role' => $key])->assertRedirect();
        $mitu = User::query()->where('email', 'mitu@p.test')->firstOrFail();
        $this->assertTrue(PlatformRole::allows($mitu, 'plans'));
        $this->assertFalse(PlatformRole::allows($mitu, 'open'));
        $this->assertFalse(PlatformRole::allows($mitu, 'staff'));

        $this->get(route('platform.staff.index'))->assertOk()->assertSee('সাপোর্ট + বিলিং')->assertSee('data-platform-role-form="'.$key.'"', false);

        // ⓘ টিক বদলালে সাথে সাথে কাজ বদলায়
        $this->post(route('platform.staff.roles.save'), ['key' => $key, 'name' => 'বিলিং-সহকারী', 'abilities' => ['view', 'open']])->assertRedirect();
        $this->assertTrue(PlatformRole::allows($mitu->fresh(), 'open'));
        $this->assertFalse(PlatformRole::allows($mitu->fresh(), 'plans'));
        $this->assertDatabaseHas('platform_events', ['action' => 'role_changed', 'field' => $key]);

        // ⛔ সহযোগী নিজে ভূমিকা বানাতে পারেন না
        $this->actingAs($mitu)->post(route('platform.staff.roles.save'), ['name' => 'সব', 'abilities' => ['view']])->assertForbidden();
    }
}
