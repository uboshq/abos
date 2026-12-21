<?php

declare(strict_types=1);

namespace Tests\Feature\Speed;

use App\Core\Support\CompanyContext;
use App\Models\Company;
use App\Models\User;
use App\Models\UserPermissionOverride;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Route;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

/**
 * ⭐ পড়ার পাতায় চাবির উত্তর এক সেট থেকে — আর উত্তর হুবহু আগের মতো ([[GateMemo::holds()]]; গভীর অডিট, ২১ ডিসেম্বর ২০২৬)।
 *
 * ⓘ মাপ: লাইভে মেনু আঁকতে ~২৭০টা আলাদা চাবি, প্রতিটায় spatie পুরো তালিকা ঘুরত — প্রতি পাতায় ~১১০ মিলিসেকেন্ড।
 * দাবি: প্রতিটা চাবির (আর প্ল্যাটফর্মের দরজার) উত্তর GET-এ (সেট) আর POST-এ (আগের পথ, সেট নেই) একই — মালিক, রোলের মানুষ,
 *   সরাসরি চাবির মানুষ, ব্যতিক্রমে কেড়ে নেওয়া আর ব্যতিক্রমে দেওয়া চাবির মানুষ, আর চাবিহীন; অচেনা নামও "না"।
 */
final class EveryKeyAnswersFromOneSetAsTheGateDidTest extends TestCase
{
    use RefreshDatabase;

    private Company $company;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DemoSeeder::class);
        $this->company = Company::query()->where('code', 'TDEPOT')->firstOrFail();
        CompanyContext::set($this->company->id, $this->company->defaultBranch()?->id);

        Route::middleware(['web', 'auth'])->match(['get', 'post'], '/claim-every-key', function () {
            $user = auth()->user();
            $names = Permission::query()->where('guard_name', 'web')->orderBy('name')->pluck('name')->all();
            $names = array_merge($names, ['platform.view', 'no.such.key', 'viewAny']);
            $out = [];
            foreach ($names as $name) {
                $out[$name] = $user->can($name);
            }

            return $out;
        });
    }

    public function test_every_key_answers_the_same_with_and_without_the_set(): void
    {
        $owner = User::query()->where('email', 'owner@abos.test')->firstOrFail();
        $roleMan = $this->person('Claim role', ['inventory.product.view', 'sales.pos.use', 'crm.visit.create']);
        $direct = $this->person('Claim direct', []);
        $direct->givePermissionTo(Permission::findOrCreate('accounts.voucher.view', 'web'));
        $taken = $this->person('Claim taken', ['inventory.product.view', 'inventory.product.update']);
        UserPermissionOverride::query()->create(['company_id' => $this->company->id, 'user_id' => $taken->id, 'permission' => 'inventory.product.update', 'granted' => false, 'reason' => 'claim']);
        UserPermissionOverride::query()->create(['company_id' => $this->company->id, 'user_id' => $taken->id, 'permission' => 'sales.pos.use', 'granted' => true, 'reason' => 'claim']);
        $nobody = $this->person('Claim nobody', []);
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        foreach (['owner' => $owner, 'role' => $roleMan, 'direct' => $direct, 'taken' => $taken, 'nobody' => $nobody] as $who => $user) {
            $read = $this->as($user)->get('/claim-every-key')->assertOk()->json();
            $write = $this->as($user)->post('/claim-every-key')->assertOk()->json();

            $this->assertGreaterThan(50, count($read), 'প্রস্তুতিটাই ভুল।');
            $this->assertSame($write, $read, "⛔ {$who}: সেটের উত্তর আগের পথের সমান নয়।");
            $this->assertFalse($read['no.such.key'], $who);
        }

        $taken = $this->as($taken)->get('/claim-every-key')->json();
        $this->assertFalse($taken['inventory.product.update'], '⛔ ব্যতিক্রমে কেড়ে নেওয়া চাবি সেটে ফিরল।');
        $this->assertTrue($taken['sales.pos.use'], '⛔ ব্যতিক্রমে দেওয়া চাবি হারাল।');
        $role = $this->as($roleMan)->get('/claim-every-key')->json();
        $this->assertTrue($role['crm.visit.create']);
        $this->assertFalse($role['accounts.voucher.view']);
    }

    private function as(User $user): self
    {
        $this->app['auth']->forgetGuards();
        CompanyContext::set($this->company->id, $this->company->defaultBranch()?->id);

        return $this->actingAs(User::query()->findOrFail($user->id));
    }

    /** @param  list<string>  $keys */
    private function person(string $name, array $keys): User
    {
        CompanyContext::set($this->company->id, $this->company->defaultBranch()?->id);
        $user = User::factory()->create(['name' => $name, 'is_active' => true, 'current_company_id' => $this->company->id, 'current_branch_id' => $this->company->defaultBranch()?->id]);
        $user->companies()->attach($this->company->id, ['is_active' => true]);
        $role = Role::query()->create(['name' => 'claim-'.$user->id, 'guard_name' => 'web', 'company_id' => $this->company->id]);
        $role->syncPermissions(array_map(fn (string $k) => Permission::findOrCreate($k, 'web'), $keys));
        $user->assignRole($role);
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        return $user;
    }
}
