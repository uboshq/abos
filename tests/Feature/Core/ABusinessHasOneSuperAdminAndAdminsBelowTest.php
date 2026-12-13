<?php

declare(strict_types=1);

namespace Tests\Feature\Core;

use App\Core\Services\CompanyProvisioner;
use App\Core\Services\PermissionSyncer;
use App\Core\Support\CompanyContext;
use App\Core\Support\RoleLabel;
use App\Models\Company;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

/**
 * ⭐ মালিক, ১৪ ডিসেম্বর ২০২৬: *"সুপার অ্যাডমিন হচ্ছে যাকে ব্যবসা খুলে দেওয়া হবে ওইটার ব্যবসার মালিক। এবং সুপার অ্যাডমিনের নিচে
 *   অ্যাডমিন থাকবে তার ব্যবসা সামলানোর জন্য, যাকে যাকে মন চায় এই অ্যাডমিনের পাওয়ার দিতে পারবে। আর সুপার অ্যাডমিন একজনই হবে"*।
 *
 * ⛔ পাহারা: প্রতিটা ব্যবসায় "অ্যাডমিন" রোল নিজে থেকেই থাকে, মালিকের কেন্দ্র ছাড়া সব অনুমতিসহ; কেবল সুপার অ্যাডমিন সেটা দেন;
 *   অ্যাডমিন কাউকে অ্যাডমিন বা সুপার অ্যাডমিন বানাতে পারেন না, সাবস্ক্রিপশন বদলের অনুরোধও পাঠাতে পারেন না।
 */
final class ABusinessHasOneSuperAdminAndAdminsBelowTest extends TestCase
{
    use RefreshDatabase;

    private Company $company;

    private User $super;

    protected function setUp(): void
    {
        parent::setUp();

        $this->company = app(CompanyProvisioner::class)->create(
            ['code' => 'SHP', 'name_en' => 'A Shop'],
            ['code' => 'SHPHQ', 'name_en' => 'Head Office', 'is_default' => true],
            CompanyProvisioner::currentBangladeshiYear(),
        );
        $this->super = User::factory()->create(['is_active' => true]);
        app(CompanyProvisioner::class)->grantAccess($this->company, $this->super);
        $this->super->forceFill(['current_company_id' => $this->company->id])->save();
    }

    private function role(string $name): Role
    {
        return Role::query()->where('name', $name)->where('company_id', $this->company->id)->firstOrFail();
    }

    private function member(): User
    {
        $user = User::factory()->create(['is_active' => true]);
        $user->companies()->attach($this->company->id, ['is_active' => true]);
        $user->forceFill(['current_company_id' => $this->company->id])->save();

        return $user;
    }

    public function test_every_business_has_the_admin_role_with_everything_but_the_owners_centre(): void
    {
        CompanyContext::forCompany($this->company->id, function (): void {
            $admin = $this->role(PermissionSyncer::ADMIN_ROLE);
            $held = $admin->permissions->pluck('name')->all();
            $all = Permission::query()->where('guard_name', 'web')->pluck('name')->all();

            $this->assertSame([], array_values(array_intersect($held, PermissionSyncer::SUPER_ADMIN_GRANTS)), 'মালিকের কেন্দ্র কেবল সুপার অ্যাডমিনের');
            $this->assertSame([], array_values(array_diff(array_diff($all, PermissionSyncer::SUPER_ADMIN_GRANTS), $held)), 'বাকি সব অনুমতি অ্যাডমিনের');
        });

        $this->assertSame('অ্যাডমিন', RoleLabel::for(PermissionSyncer::ADMIN_ROLE));
        $this->assertSame('সুপার অ্যাডমিন', RoleLabel::for(PermissionSyncer::SUPER_ADMIN_ROLE));
    }

    public function test_only_the_super_admin_hands_out_the_admin_role(): void
    {
        $manager = $this->member();
        $other = $this->member();

        CompanyContext::forCompany($this->company->id, function () use ($manager, $other): void {
            $adminRole = $this->role(PermissionSyncer::ADMIN_ROLE);
            $superRole = $this->role(PermissionSyncer::SUPER_ADMIN_ROLE);

            $this->assertTrue($this->super->can('grantRole', [$manager, $adminRole]), 'সুপার অ্যাডমিন যাকে খুশি অ্যাডমিন বানান');
            $manager->assignRole($adminRole);

            $this->assertFalse($manager->fresh()->can('grantRole', [$other, $adminRole]), 'অ্যাডমিন আরেকজনকে অ্যাডমিন বানান না');
            $this->assertFalse($manager->fresh()->can('grantRole', [$other, $superRole]), 'অ্যাডমিন কাউকে সুপার অ্যাডমিন বানান না');
        });
    }

    public function test_an_admin_cannot_ask_to_change_the_subscription(): void
    {
        config(['abos.platform.enabled' => true]);
        $manager = $this->member();
        CompanyContext::forCompany($this->company->id, fn () => $manager->assignRole($this->role(PermissionSyncer::ADMIN_ROLE)));

        $this->actingAs($manager->fresh())->post(route('platform.subscription.raise.store'), ['note' => 'বড় প্ল্যান'])->assertForbidden();
        $this->assertDatabaseMissing('platform_requests', ['note' => 'বড় প্ল্যান']);
    }
}
