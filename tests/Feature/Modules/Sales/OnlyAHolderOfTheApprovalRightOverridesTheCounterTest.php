<?php

declare(strict_types=1);

namespace Tests\Feature\Modules\Sales;

use App\Core\Support\CompanyContext;
use App\Models\Company;
use App\Models\User;
use App\Modules\Sales\Services\CounterOverride;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

/**
 * ⛔ ব্যবসার নিয়ম ভাঙার খোঁজ, ২৩ ডিসেম্বর ২০২৬ (CO-র সিদ্ধান্ত): গাইডের বেশি দামে পুরনো ফোন কেনা আর হাতে-লেখা কার্ড স্লিপ যেকোনো
 *   সহকর্মীর পিনে ছাড়া যেত — দুই ক্যাশিয়ার মিলে দোকানের টাকা বের করত। এখন কেবল [[CounterOverride::PERMISSION]] চাবিধারী,
 *   নিজে নন; চলে-যাওয়া কর্মী নন। ⓘ ড্রয়ারের সাক্ষী আগের মতোই যে কেউ।
 */
final class OnlyAHolderOfTheApprovalRightOverridesTheCounterTest extends TestCase
{
    use RefreshDatabase;

    private Company $company;

    private User $owner;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DemoSeeder::class);
        $this->company = Company::query()->where('code', 'TDEPOT')->firstOrFail();
        CompanyContext::set($this->company->id, $this->company->defaultBranch()?->id);
        $this->owner = User::query()->where('email', 'owner@abos.test')->firstOrFail();
        $this->actingAs($this->owner);
    }

    /** @param list<string> $keys */
    private function person(string $email, array $keys = []): User
    {
        $user = User::query()->create(['name' => $email, 'email' => $email, 'password' => 'Person-pass-2026', 'is_active' => true]);
        $user->companies()->attach($this->company->id, ['is_active' => true]);
        if ($keys !== []) {
            CompanyContext::forCompany((int) $this->company->id, fn () => $user->givePermissionTo(
                array_map(fn (string $k) => Permission::findOrCreate($k, 'web'), $keys)));
        }
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        return $user->fresh();
    }

    private function refused(int $approverId): void
    {
        try {
            app(CounterOverride::class)->assertMayApprove($approverId, 'approver_id', 'self');
            $this->fail('⛔ অনুমোদনের চাবি ছাড়া অনুমোদন হলো');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('approver_id', $e->errors());
        }
    }

    public function test_a_clerk_without_the_key_cannot_approve(): void
    {
        $clerk = $this->person('override-clerk@abos.test');

        $this->refused($clerk->id);
        $this->assertFalse(app(CounterOverride::class)->approversFor((int) $this->owner->id)->contains('id', $clerk->id), '⛔ চাবি ছাড়া মানুষ অনুমোদকের তালিকায়');
    }

    public function test_a_manager_with_the_key_can_approve_and_is_listed(): void
    {
        $manager = $this->person('override-manager@abos.test', [CounterOverride::PERMISSION]);

        app(CounterOverride::class)->assertMayApprove($manager->id, 'approver_id', 'self');
        $this->assertTrue(app(CounterOverride::class)->approversFor((int) $this->owner->id)->contains('id', $manager->id));
    }

    public function test_nobody_approves_their_own_and_a_leaver_with_the_key_is_out(): void
    {
        $manager = $this->person('override-leaver@abos.test', [CounterOverride::PERMISSION]);

        $this->actingAs($manager);
        try {
            app(CounterOverride::class)->assertMayApprove($manager->id, 'approver_id', 'self');
            $this->fail('⛔ নিজে নিজের অনুমোদন');
        } catch (ValidationException $e) {
            $this->assertSame('self', $e->errors()['approver_id'][0]);
        }

        $this->actingAs($this->owner);
        DB::table('company_user')->where('user_id', $manager->id)->where('company_id', $this->company->id)->update(['is_active' => false]);
        $this->refused($manager->id);
        $this->assertFalse(app(CounterOverride::class)->approversFor((int) $this->owner->id)->contains('id', $manager->id));
    }
}
