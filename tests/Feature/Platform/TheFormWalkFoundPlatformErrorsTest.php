<?php

declare(strict_types=1);

namespace Tests\Feature\Platform;

use App\Core\Platform\Models\PlatformPlan;
use App\Core\Platform\PlatformRole;
use App\Core\Services\CompanyProvisioner;
use App\Core\Support\CompanyContext;
use App\Models\Company;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

/**
 * ⛔ mgo ডেমোর ফর্ম-হাঁটা, দ্বিতীয় পাস (২৩ ডিসেম্বর ২০২৬): প্ল্যাটফর্মের দুই ফর্মে ৫০০ — তার পাহারা।
 *   ১ · কোম্পানির সম্পাদনায় জেলা — কোম্পানির সারিতে ঘরটাই ছিল না (Unknown column 'district')।
 *   ২ · ব্যবসার ধরন বদল — পুরনো কোম্পানির "manager" (ছোট হাত) থাকলে "Manager" নেই ভেবে বানাতে গিয়ে RoleAlreadyExists।
 */
final class TheFormWalkFoundPlatformErrorsTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    protected function setUp(): void
    {
        parent::setUp();
        config(['abos.platform.enabled' => true]);
        $vendor = app(CompanyProvisioner::class)->create(['code' => 'MGO', 'name_en' => 'Managio'],
            ['code' => 'MGOHQ', 'name_en' => 'Head Office', 'is_default' => true], CompanyProvisioner::currentBangladeshiYear());
        $vendor->forceFill(['platform_status' => 'vendor'])->save();
        $this->owner = User::factory()->create(['is_active' => true]);
        app(CompanyProvisioner::class)->grantAccess($vendor, $this->owner);
        $this->owner->forceFill(['current_company_id' => $vendor->id, 'platform_role' => PlatformRole::ADMIN])->save();
    }

    public function test_a_company_keeps_the_district_its_edit_page_asks_for(): void
    {
        $company = $this->open('Walk District', 'grocery');

        $this->actingAs($this->owner)->put(route('platform.company.update', $company), [
            'name_en' => 'Walk District', 'district' => 'Sylhet', 'billing_cycle' => 'monthly',
        ])->assertRedirect(route('platform.company.show', $company))->assertSessionHasNoErrors();

        $this->assertSame('Sylhet', $company->fresh()->district, '⛔ জেলা জমা দিলে রইল না।');
    }

    public function test_a_kind_change_reads_an_old_lower_case_role_as_the_one_it_brings(): void
    {
        $company = $this->open('Walk Roles', 'grocery');
        // ⓘ পুরনো কোম্পানির মতো — রোলের নাম ছোট হাতে
        CompanyContext::forCompany((int) $company->id, function (): void {
            $old = Role::query()->where('company_id', CompanyContext::id())->where('name', 'Manager')->first();
            $old ? $old->forceFill(['name' => 'manager'])->save() : Role::create(['name' => 'manager', 'guard_name' => 'web']);
        });
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        $this->actingAs($this->owner)->put(route('platform.company.kind.update', $company), ['kind' => 'distributor'])
            ->assertRedirect(route('platform.company.show', $company))->assertSessionHas('saved');

        $this->assertSame('distributor', $company->fresh()->business_type);
        $managers = Role::query()->where('company_id', $company->id)->whereRaw('LOWER(name) = ?', ['manager'])->count();
        $this->assertSame(1, $managers, '⛔ "manager" থাকতেও আরেকটা "Manager" বানাল (বা হারাল)।');
    }

    private function open(string $name, string $type): Company
    {
        $this->actingAs($this->owner)->post(route('platform.company.store'), [
            'business_name' => $name, 'business_type' => $type, 'plan_id' => PlatformPlan::query()->value('id'), 'start' => 'trial',
            'admin_name' => 'Admin', 'email' => strtolower(str_replace(' ', '', $name)).'@shop.test',
        ])->assertSessionHasNoErrors();

        return Company::query()->where('name_en', $name)->firstOrFail();
    }
}
