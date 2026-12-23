<?php

declare(strict_types=1);

namespace Tests\Feature\Core;

use App\Core\Security\InviteLinks;
use App\Core\Services\DataScope;
use App\Core\Services\PermissionSyncer;
use App\Core\Support\CompanyContext;
use App\Models\Company;
use App\Models\User;
use App\Models\UserDataScope;
use App\Models\UserInvite;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;
use Tests\Concerns\TakesTheDealerWallOffTheDemoSalesman;
use Tests\TestCase;

/**
 * ⭐ লগইনের আমন্ত্রণ — অ্যাডমিনের দিক (নমুনা, ৯ ডিসেম্বর ২০২৬, পর্দা ১ক–১খ; [[UserController::makeInvite()]])।
 *
 * ⛔ পাহারা দুই ধাপের তালা খোলার সমান, কারণ লিংক দিয়ে পাসওয়ার্ড বসানো যায়: চাবি ছাড়া নয় · অন্য কোম্পানির মানুষ নয় (৪০৪) ·
 * সুপার অ্যাডমিনের কেবল আরেক সুপার অ্যাডমিন · নিজের নয় · বন্ধ অ্যাকাউন্টের নয়। লিংক একবারই পর্দায়, টেবিলে কেবল ছাপ।
 */
final class TheAdminMakesAnInvitationLinkTest extends TestCase
{
    use RefreshDatabase;
    use TakesTheDealerWallOffTheDemoSalesman;

    private Company $company;

    private User $owner;

    private User $userAdmin;

    private User $clerk;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DemoSeeder::class);
        $this->takeTheDealerWallOffTheDemoSalesman();

        $this->company = Company::query()->where('code', 'TDEPOT')->firstOrFail();
        CompanyContext::set($this->company->id, $this->company->defaultBranch()?->id);

        $this->owner = User::query()->where('email', 'owner@abos.test')->firstOrFail();
        $this->userAdmin = User::query()->where('email', 'sales@abos.test')->firstOrFail();
        CompanyContext::forCompany($this->company->id,
            fn () => $this->userAdmin->givePermissionTo(Permission::findOrCreate('system_admin.user.manage', 'web')));
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        $this->userAdmin = $this->userAdmin->fresh();

        $this->clerk = User::factory()->create(['name' => 'New Clerk', 'is_active' => true, 'current_company_id' => $this->company->id]);
        $this->clerk->companies()->attach($this->company->id, ['is_active' => true]);
        /*
         * ⓘ ডেমোর বিক্রয়কর্মী (এখানে ইউজার-অ্যাডমিন) এক ডিপোর সীমায় (DemoSeeder, ১২ নভেম্বর ২০২৬) — আর সীমায় বাঁধা অ্যাডমিন সীমাহীন
         *   সহকর্মীর খাতায় হাত দেন না ([[UserPolicy::seesNoLessThan()]], ⛔৩)। তাই নতুন কর্মী অ্যাডমিনের নিজের ডিপোতে — শাখার অ্যাডমিন
         *   শাখার নতুন কর্মীকে ডাকেন; সীমাহীনকে ডাকা কেবল মালিকের (নিচের সুপার অ্যাডমিনের পরীক্ষা)। (Mac run tsa2: ৪০৩ ছিল এটাই)
         */
        foreach (UserDataScope::query()->where('company_id', $this->company->id)->where('user_id', $this->userAdmin->id)
            ->where('scope_type', UserDataScope::BRANCH)->pluck('scope_id') as $branchId) {
            UserDataScope::query()->create(['company_id' => $this->company->id, 'user_id' => $this->clerk->id,
                'scope_type' => UserDataScope::BRANCH, 'scope_id' => (int) $branchId]);
        }
        app(DataScope::class)->forget();
    }

    public function test_the_admin_makes_a_link_sees_it_once_and_cancels_it(): void
    {
        $this->actingAs($this->userAdmin)
            ->post(route('system_admin.user.invite.make', $this->clerk))
            ->assertRedirect(route('system_admin.user.edit', $this->clerk).'?tab=security#user-invite');

        $invite = UserInvite::query()->where('company_id', $this->company->id)->where('user_id', $this->clerk->id)->firstOrFail();
        $link = (string) session('invite_link');
        $token = substr($link, strrpos($link, '/') + 1);
        $this->assertSame(route('invite.show', $token), $link);
        $this->assertSame(hash('sha256', $token), $invite->token_hash, 'টেবিলে কেবল ছাপ');
        $this->assertSame($this->userAdmin->id, (int) $invite->created_by);
        $this->assertDatabaseHas('audit_trails', ['auditable_id' => $this->clerk->id, 'action' => 'invite_made']);

        // ⓘ পরের পাতায় লিংক একবারই, তারপর কেবল "একটা লিংক খোলা"
        $this->get(route('system_admin.user.edit', $this->clerk).'?tab=security')->assertOk()
            ->assertSee($link)->assertSee(__('system_admin::message.invite_made'));
        $this->get(route('system_admin.user.edit', $this->clerk).'?tab=security')->assertOk()
            ->assertDontSee($link)
            ->assertSee(__('system_admin::message.invite_open', ['until' => $invite->expires_at->format('d-m-Y H:i')]))
            ->assertSee(__('system_admin::message.invite_revoke'));

        // ⓘ নতুন লিংক আগেরটা বাতিল করে
        $this->post(route('system_admin.user.invite.make', $this->clerk));
        $this->assertNotNull($invite->fresh()->revoked_at);
        $this->assertSame($this->userAdmin->id, (int) $invite->fresh()->revoked_by);

        $this->delete(route('system_admin.user.invite.revoke', $this->clerk))->assertSessionHas('status', __('system_admin::message.invite_revoked'));
        $this->assertSame(0, UserInvite::query()->where('company_id', $this->company->id)->whereNull('revoked_at')->count());
        $this->assertDatabaseHas('audit_trails', ['auditable_id' => $this->clerk->id, 'action' => 'invite_revoked']);
        $this->get(route('system_admin.user.edit', $this->clerk))->assertSee(__('system_admin::message.invite_last_revoked', [
            'date' => now()->format('d-m-Y'), 'how' => '',
        ]));
    }

    public function test_nobody_invites_without_the_key_or_a_person_of_another_company(): void
    {
        $plain = User::factory()->create(['is_active' => true, 'current_company_id' => $this->company->id]);
        $plain->companies()->attach($this->company->id, ['is_active' => true]);

        $this->actingAs($plain)->post(route('system_admin.user.invite.make', $this->clerk))->assertForbidden();

        $other = Company::query()->where('id', '!=', $this->company->id)->firstOrFail();
        $stranger = User::query()->create([
            'name' => 'Stranger', 'email' => 'stranger-'.Str::random(6).'@abos.test',
            'password' => bcrypt('secret-for-a-test-9'), 'locale' => 'bn', 'is_active' => true,
        ]);
        $stranger->companies()->attach($other->id);

        // ⛔ মালিক (সুপার অ্যাডমিন) হলেও — অন্য কোম্পানির ঠিকানায় ঐ মানুষের অস্তিত্বই নেই
        $this->actingAs($this->owner)->post(route('system_admin.user.invite.make', $stranger))->assertNotFound();
        $this->actingAs($this->owner)->delete(route('system_admin.user.invite.revoke', $stranger))->assertNotFound();

        $this->assertSame(0, UserInvite::query()->count());
    }

    public function test_a_user_admin_cannot_invite_into_the_owners_account_but_a_super_admin_can_invite_a_clerk(): void
    {
        $this->assertTrue($this->owner->hasRole(PermissionSyncer::SUPER_ADMIN_ROLE));

        $this->actingAs($this->userAdmin)->post(route('system_admin.user.invite.make', $this->owner))->assertForbidden();
        $this->assertSame(0, UserInvite::query()->count(), '⛔ User Admin মালিকের অ্যাকাউন্টে পাসওয়ার্ড বসানোর লিংক বানালেন');

        $this->actingAs($this->owner)->post(route('system_admin.user.invite.make', $this->clerk))->assertRedirect();
        $this->assertSame(1, UserInvite::query()->where('user_id', $this->clerk->id)->count());
    }

    public function test_not_for_oneself_and_not_for_a_switched_off_account(): void
    {
        $this->actingAs($this->owner)->from(route('system_admin.user.edit', $this->owner))
            ->post(route('system_admin.user.invite.make', $this->owner))
            ->assertSessionHasErrors(['invite' => __('system_admin::message.invite_not_self')]);

        $this->clerk->forceFill(['is_active' => false])->save();
        $this->actingAs($this->owner)->from(route('system_admin.user.edit', $this->clerk))
            ->post(route('system_admin.user.invite.make', $this->clerk))
            ->assertSessionHasErrors(['invite' => __('system_admin::message.invite_inactive')]);

        $this->assertSame(0, UserInvite::query()->count());

        // ⓘ নিজের পাতায় বাক্সটাই নেই
        $this->actingAs($this->owner)->get(route('system_admin.user.edit', $this->owner))->assertOk()
            ->assertDontSee(__('system_admin::message.invite_title'));
    }

    public function test_the_last_link_says_how_it_was_used(): void
    {
        $made = app(InviteLinks::class)->make($this->clerk, (int) $this->company->id, $this->owner);
        app(InviteLinks::class)->spend($made['invite'], 'google');

        $this->actingAs($this->owner)->get(route('system_admin.user.edit', $this->clerk))->assertOk()
            ->assertSee(__('system_admin::message.invite_last_used', ['date' => now()->format('d-m-Y'), 'how' => 'Google']))
            ->assertSee(__('system_admin::message.invite_make'));
    }
}
