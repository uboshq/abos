<?php

declare(strict_types=1);

namespace Tests\Feature\Modules\Pos;

use App\Core\Support\CompanyContext;
use App\Models\Company;
use App\Modules\Sales\Services\CounterOverride;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

/**
 * ⛔ লাইভের পুরনো ভূমিকা ছাঁচ থেকে নতুন চাবি পায় না — ডিপ্লয়ের পরে কাউন্টারের অনুমোদন হঠাৎ কেবল মালিকে আটকাত। মাইগ্রেশন পুরনো
 *   ম্যানেজার ভূমিকা (নামে, বা `sales.refund.approve` থাকায়) চাবিটা দেয়; কাউন্টার-কর্মীর ভূমিকা নয় (২৩ ডিসেম্বর ২০২৬)।
 */
final class TheOldManagerRoleKeepsTheCounterOverrideTest extends TestCase
{
    use RefreshDatabase;

    private const MIGRATION = 'app/Modules/Pos/Database/Migrations/2028_03_18_200000_any_colleague_could_approve_a_counter_override.php';

    private function holds(Role $role): bool
    {
        $key = DB::table('permissions')->where('name', CounterOverride::PERMISSION)->where('guard_name', 'web')->value('id');

        return $key !== null && DB::table('role_has_permissions')->where('role_id', $role->id)->where('permission_id', $key)->exists();
    }

    public function test_an_old_manager_role_gets_the_key_and_a_clerk_role_does_not(): void
    {
        $this->seed(DemoSeeder::class);
        $company = Company::query()->where('code', 'TDEPOT')->firstOrFail();

        [$manager, $refunder, $clerk] = CompanyContext::forCompany((int) $company->id, function () {
            $manager = Role::findOrCreate('Manager', 'web');
            $refunder = Role::findOrCreate('Floor Lead', 'web');
            $refunder->givePermissionTo(Permission::findOrCreate('sales.refund.approve', 'web'));
            $clerk = Role::findOrCreate('Counter', 'web');
            $clerk->givePermissionTo(Permission::findOrCreate('sales.pos', 'web'));

            return [$manager, $refunder, $clerk];
        });

        // ⓘ লাইভের অবস্থা — ছাঁচ চলার আগের পুরনো ভূমিকা, নতুন চাবি নেই
        DB::table('role_has_permissions')->whereIn('permission_id', DB::table('permissions')->where('name', CounterOverride::PERMISSION)->pluck('id'))->delete();
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        $this->assertFalse($this->holds($manager));

        (require base_path(self::MIGRATION))->up();
        (require base_path(self::MIGRATION))->up(); // ⓘ দ্বিতীয়বার — কিছুই বদলায় না, দুই সারিও নয়

        $this->assertTrue($this->holds($manager), '⛔ পুরনো Manager ভূমিকা চাবি পায়নি');
        $this->assertTrue($this->holds($refunder), '⛔ ফেরত-ছাড়ার চাবিধারী ভূমিকা চাবি পায়নি');
        $this->assertFalse($this->holds($clerk), '⛔ কাউন্টার-কর্মীর ভূমিকা অনুমোদনের চাবি পেল');
        $key = DB::table('permissions')->where('name', CounterOverride::PERMISSION)->value('id');
        $this->assertSame(1, DB::table('role_has_permissions')->where('role_id', $manager->id)->where('permission_id', $key)->count());
    }
}
