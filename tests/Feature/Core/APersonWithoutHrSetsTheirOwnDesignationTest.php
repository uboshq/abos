<?php

declare(strict_types=1);

namespace Tests\Feature\Core;

use App\Core\Support\CompanyContext;
use App\Core\Support\RoleLabel;
use App\Core\Support\UserDesignation;
use App\Models\Branch;
use App\Models\Company;
use App\Models\User;
use App\Modules\Hr\Models\Employee;
use App\Modules\MasterData\Models\Designation;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

/**
 * ⭐ মালিক, ১৩ ডিসেম্বর ২০২৬ (Managio-তে ঢুকে): *"প্রোফাইলের মধ্যে পদবিটা বসানো যাচ্ছে না … টেম্পোরারি পদবি বসানোর ব্যবস্থা …
 *   যাদের এইচআর থাকবে তাদেরটা এইচআরে কানেক্ট হবে, যাদের এইচআর থাকবে না … এইখান থেকেই পদবিটা বসায় নেবে"*; *"না দিতে পারলে
 *   … কী রুলে আছে … নামের নিচে"*।
 *
 * ⛔ পাহারা: HR-এ সারি নেই → প্রোফাইলে দুই ঘর, জমা দিলে বসে, নামের নিচে দেখায়; কিছু না বসালে রোল; HR-এ সারি থাকলে ঘর শুধু-পড়া
 *   আর হাতে-বানানো অনুরোধেও বদলায় না ([[UserDesignation]], [[ProfileController::update()]])।
 */
final class APersonWithoutHrSetsTheirOwnDesignationTest extends TestCase
{
    use RefreshDatabase;

    private Company $company;

    private Branch $branch;

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();

        app()->setLocale('bn');
        $this->company = Company::create(['code' => 'DSG', 'name_en' => 'Designation Co']);
        $this->branch = Branch::query()->create(['company_id' => $this->company->id, 'code' => 'DSGB', 'name_en' => 'Main', 'is_active' => true]);
        CompanyContext::set($this->company->id, $this->branch->id);

        $this->user = User::factory()->create(['name' => 'Rahim', 'login_id' => 'rahim', 'email' => 'rahim@dsg.test']);
        $this->user->companies()->attach($this->company, ['is_active' => true]);
        $this->user->forceFill(['current_company_id' => $this->company->id])->save();

        $role = Role::query()->create(['name' => 'storekeeper', 'guard_name' => 'web', 'company_id' => $this->company->id]);
        CompanyContext::forCompany($this->company->id, fn () => $this->user->assignRole($role));
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    public function test_with_nothing_set_the_role_shows_under_the_name(): void
    {
        $this->assertSame(RoleLabel::for('storekeeper'), UserDesignation::of($this->user->fresh()), '⛔ পদবি না থাকলে রোলও দেখায়নি।');
    }

    public function test_without_hr_the_profile_offers_two_fields_and_keeps_what_is_typed(): void
    {
        $page = $this->actingAs($this->user)->get(route('profile'))->assertOk();
        $page->assertSee('name="designation_bn"', false)->assertSee('name="designation"', false);

        $this->actingAs($this->user)->put(route('profile.update'), [
            'name' => 'Rahim', 'login_id' => 'rahim',
            'designation_bn' => '  স্টোর ইনচার্জ ', 'designation' => 'Store In-charge',
        ])->assertSessionHasNoErrors()->assertRedirect();

        $fresh = $this->user->fresh();
        $this->assertSame('স্টোর ইনচার্জ', $fresh->designation_bn);
        $this->assertSame('Store In-charge', $fresh->designation);
        $this->assertSame('স্টোর ইনচার্জ', UserDesignation::of($fresh));

        app()->setLocale('en');
        $this->assertSame('Store In-charge', UserDesignation::of($fresh));

        // ⓘ ফাঁকা করে দিলে আবার রোল
        $this->actingAs($this->user)->put(route('profile.update'), [
            'name' => 'Rahim', 'login_id' => 'rahim', 'designation_bn' => '', 'designation' => '',
        ])->assertSessionHasNoErrors();

        $this->assertNull($this->user->fresh()->designation_bn);
        $this->assertSame(RoleLabel::for('storekeeper'), UserDesignation::of($this->user->fresh()));
    }

    public function test_with_an_hr_record_the_hr_designation_wins_and_cannot_be_overwritten(): void
    {
        $row = Designation::query()->create(['company_id' => $this->company->id, 'code' => 'DSG-AM', 'name_en' => 'Area Manager', 'name_bn' => 'এরিয়া ম্যানেজার', 'is_active' => true]);
        Employee::query()->create([
            'company_id' => $this->company->id, 'branch_id' => $this->branch->id, 'code' => 'DSG-1', 'name_en' => 'Rahim',
            'joining_date' => '2024-01-01', 'designation_id' => $row->id, 'user_id' => $this->user->id,
        ]);

        $this->assertSame('hr', UserDesignation::lockedBy($this->user));

        $page = $this->actingAs($this->user)->get(route('profile'))->assertOk();
        $page->assertDontSee('name="designation_bn"', false)->assertDontSee('name="designation"', false);

        // ⛔ হাতে-বানানো অনুরোধ — পর্দায় ঘর নেই, তবু পাঠালে
        $this->actingAs($this->user)->put(route('profile.update'), [
            'name' => 'Rahim', 'login_id' => 'rahim', 'designation_bn' => 'ব্যবস্থাপনা পরিচালক', 'designation' => 'Managing Director',
        ])->assertSessionHasNoErrors();

        $this->assertNull($this->user->fresh()->designation_bn, '⛔ HR-এ সারি আছে, তবু নিজের পদবি বসে গেল।');
        $this->assertNotSame('ব্যবস্থাপনা পরিচালক', UserDesignation::of($this->user->fresh()));
    }

    public function test_a_designation_longer_than_the_column_is_refused_in_words(): void
    {
        $this->actingAs($this->user)->put(route('profile.update'), [
            'name' => 'Rahim', 'login_id' => 'rahim', 'designation' => str_repeat('x', 101),
        ])->assertSessionHasErrors('designation');
    }
}
