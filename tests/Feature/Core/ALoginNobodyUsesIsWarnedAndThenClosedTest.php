<?php

declare(strict_types=1);

namespace Tests\Feature\Core;

use App\Core\Security\IdleLogins;
use App\Core\Services\SettingsService;
use App\Core\Support\CompanyContext;
use App\Models\AuditTrail;
use App\Models\Company;
use App\Models\Notification;
use App\Models\User;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * ⭐ অচল লগইন — আগে খবর, তারপর বন্ধ ([[IdleLogins]]; মালিকের হ্যাঁ, ২ জানুয়ারি ২০২৭)।
 *
 * ⓘ দাবিগুলো দুই দিকেই: যাঁর বন্ধ হওয়ার কথা তাঁর হয়, আর যাঁর নয় — ফোনে কাজ করেন, মালিক, আজ ফেরত আসা — তাঁর হয় না।
 */
final class ALoginNobodyUsesIsWarnedAndThenClosedTest extends TestCase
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
    }

    public function test_the_rule_is_off_until_the_company_turns_it_on(): void
    {
        $gone = $this->member(madeDaysAgo: 400, workedDaysAgo: 300);

        $this->assertSame(['warned' => 0, 'closed' => 0], app(IdleLogins::class)->sweep());
        $this->assertTrue($gone->fresh()->is_active);
    }

    public function test_a_long_gone_person_is_told_first_and_closed_only_after_the_days_of_grace(): void
    {
        $this->on();
        $gone = $this->member(madeDaysAgo: 400, workedDaysAgo: 300);
        $gone->createToken('phone');

        app(IdleLogins::class)->sweep();
        $this->assertTrue($gone->fresh()->is_active, '⛔ খবরের আগেই লগইন বন্ধ।');
        $this->assertTold($gone, 1);
        $this->assertTold($this->owner, 1);

        // ⓘ রোজ চলে — একই খবর আবার নয়, সময়ের আগে বন্ধও নয়
        $this->travel(IdleLogins::GRACE - 1)->days();
        app(IdleLogins::class)->sweep();
        $this->assertTrue($gone->fresh()->is_active);
        $this->assertTold($gone, 1);

        $this->travel(1)->days();
        app(IdleLogins::class)->sweep();
        $this->assertFalse($gone->fresh()->is_active, '⛔ সময় পেরিয়েও লগইন খোলা।');
        $this->assertFalse((bool) $this->pivot($gone)->is_active);
        $this->assertSame(0, $gone->tokens()->count(), '⛔ ফোনের চাবি রয়ে গেছে।');
        $this->assertNotNull(User::query()->find($gone->id), '⛔ মানুষটা মুছে গেছে।');
        $this->assertTrue(AuditTrail::query()->where('auditable_id', $gone->id)->where('action', 'idle_login_closed')->exists());
        $this->assertTold($this->owner, 2);
    }

    public function test_the_days_are_counted_as_the_settings_say(): void
    {
        $this->on();
        $fresh = $this->member(madeDaysAgo: 400, workedDaysAgo: 59);
        $quiet = $this->member(madeDaysAgo: 400, workedDaysAgo: 60);
        $new = $this->member(madeDaysAgo: 22);
        $never = $this->member(madeDaysAgo: 23);

        app(IdleLogins::class)->sweep();

        $this->assertNull($this->pivot($fresh)->idle_warned_on, '⛔ ৫৯ দিনেই খবর।');
        $this->assertNotNull($this->pivot($quiet)->idle_warned_on, '⛔ ৬০ দিনে খবর যায়নি।');
        $this->assertNull($this->pivot($new)->idle_warned_on);
        $this->assertNotNull($this->pivot($never)->idle_warned_on, '⛔ একবারও না ঢোকা মানুষের খবর যায়নি।');

        $this->travel(7)->days();
        app(IdleLogins::class)->sweep();
        $this->assertFalse($never->fresh()->is_active, '⛔ ৩০ দিনেও না ঢোকা লগইন খোলা।');
        $this->assertTrue($quiet->fresh()->is_active, '⛔ ৯০ দিনের আগেই বন্ধ।');
    }

    public function test_work_on_the_phone_or_an_old_open_browser_keeps_the_login(): void
    {
        $this->on();
        $phone = $this->member(madeDaysAgo: 400, workedDaysAgo: 300);
        $token = $phone->createToken('phone');
        DB::table('personal_access_tokens')->where('id', $token->accessToken->id)->update(['last_used_at' => now()->subDay()]);

        $browser = $this->member(madeDaysAgo: 400, workedDaysAgo: 300);
        $this->actingAs($browser)->get(route('dashboard'));
        $this->assertSame(now()->toDateString(), $browser->fresh()->last_seen_on?->toDateString(), '⛔ আজ এসেছেন, লেখা হয়নি।');

        app(IdleLogins::class)->sweep();

        $this->assertNull($this->pivot($phone)->idle_warned_on, '⛔ ফোনে কাজ করা মানুষকে অচল ধরা হয়েছে।');
        $this->assertNull($this->pivot($browser)->idle_warned_on, '⛔ খোলা ব্রাউজারে কাজ করা মানুষকে অচল ধরা হয়েছে।');
    }

    public function test_coming_back_after_the_notice_starts_the_count_again(): void
    {
        $this->on();
        $back = $this->member(madeDaysAgo: 400, workedDaysAgo: 300);
        app(IdleLogins::class)->sweep();

        $this->travel(2)->days();
        IdleLogins::seen($back->fresh());
        $this->travel(61)->days();
        app(IdleLogins::class)->sweep();

        $this->assertTrue($back->fresh()->is_active, '⛔ ফিরে আসা মানুষ পুরনো খবরের জোরে বন্ধ।');
        $this->assertTold($back, 2);
    }

    public function test_an_owner_is_never_closed(): void
    {
        $this->on();
        User::query()->whereKey($this->owner->id)->update(['last_login_at' => now()->subYears(2), 'last_seen_on' => null, 'created_at' => now()->subYears(3)]);
        DB::table('company_user')->where('user_id', $this->owner->id)->update(['updated_at' => now()->subYears(2)]);

        app(IdleLogins::class)->sweep();
        $this->travel(30)->days();
        app(IdleLogins::class)->sweep();
        $this->artisan('abos:idle-logins', ['--company' => 'TDEPOT', '--close' => [$this->owner->id]])->assertSuccessful();

        $this->assertTrue($this->owner->fresh()->is_active, '⛔ মালিকের লগইন বন্ধ হয়েছে।');
    }

    public function test_only_this_company_closes_when_the_person_works_in_another_too(): void
    {
        $this->on();
        $other = Company::query()->where('id', '<>', $this->company->id)->firstOrFail();
        $both = $this->member(madeDaysAgo: 400, workedDaysAgo: 300);
        $both->companies()->attach($other->id, ['is_active' => true]);

        app(IdleLogins::class)->sweep();
        $this->travel(7)->days();
        app(IdleLogins::class)->sweep();

        $this->assertFalse((bool) $this->pivot($both)->is_active);
        $this->assertTrue($both->fresh()->is_active, '⛔ অন্য কোম্পানির কাজও বন্ধ।');
    }

    public function test_the_command_closes_the_named_ones_and_an_administrator_can_open_them_again(): void
    {
        $named = $this->member(madeDaysAgo: 100);
        $this->artisan('abos:idle-logins', ['--close' => [$named->id]])->assertFailed();
        $this->artisan('abos:idle-logins', ['--company' => 'TDEPOT', '--close' => [$named->id]])->assertSuccessful();
        $this->assertFalse($named->fresh()->is_active);

        CompanyContext::set($this->company->id, $this->company->defaultBranch()?->id);
        $this->actingAs($this->owner)->get(route('system_admin.user.index', ['status' => 'inactive']))->assertOk()->assertSee($named->name)
            // ⓘ আবার খোলার পথ সারিতেই — আগে "অন্য কোম্পানিতে যান" লেখা আসত
            ->assertSee('href="'.route('system_admin.user.edit', $named).'"', false)->assertDontSee('data-user-elsewhere', false);
        $this->get(route('system_admin.user.edit', $named))->assertOk();
        $this->put(route('system_admin.user.update', $named), [
            'name' => $named->name, 'email' => $named->email, 'login_id' => $named->login_id, 'locale' => 'bn', 'is_active' => '1',
            'companies' => [$this->company->id], 'roles' => ['Warehouse'],
        ])->assertRedirect()->assertSessionHasNoErrors();

        $this->assertTrue($named->fresh()->is_active);
        $this->assertTrue((bool) $this->pivot($named)->is_active);

        $this->on();
        app(IdleLogins::class)->sweep();
        $this->assertNull($this->pivot($named)->idle_warned_on, '⛔ আজ খোলা লগইন আজই আবার অচল।');
    }

    /** ⓘ লাইভে একজন ছিলেন: কোনো কোম্পানিতেই নেই, অথচ লগইন খোলা — কমান্ড "not closed" বলত (২ জানুয়ারি ২০২৭) */
    public function test_a_login_that_belongs_to_no_company_can_be_closed_but_not_another_companys(): void
    {
        $nowhere = $this->member(madeDaysAgo: 100);
        $nowhere->companies()->detach();
        $elsewhere = $this->member(madeDaysAgo: 100);
        $elsewhere->companies()->sync([Company::query()->where('id', '<>', $this->company->id)->firstOrFail()->id => ['is_active' => true]]);

        $this->artisan('abos:idle-logins', ['--company' => 'TDEPOT', '--close' => [$nowhere->id, $elsewhere->id]])->assertSuccessful();

        $this->assertFalse($nowhere->fresh()->is_active);
        $this->assertTrue($elsewhere->fresh()->is_active, '⛔ অন্য কোম্পানির লোকের লগইন এখান থেকে বন্ধ।');
    }

    public function test_the_sign_in_page_says_whether_the_rule_is_on(): void
    {
        $this->actingAs($this->owner)->get(route('system_admin.login-ways'))->assertOk()
            ->assertSee(__('system_admin::security.ways_idle_login'));
        $this->on();
        $this->get(route('system_admin.login-ways'))->assertOk()
            ->assertSee(__('system_admin::security.idle_login_state', ['warn' => 60, 'close' => 90, 'never' => 30]));
    }

    private function on(): void
    {
        app(SettingsService::class)->set(IdleLogins::ON, true);
    }

    private function member(int $madeDaysAgo, ?int $workedDaysAgo = null): User
    {
        $user = User::factory()->create(['is_active' => true, 'current_company_id' => $this->company->id]);
        $user->companies()->attach($this->company->id, ['is_active' => true]);
        $made = Carbon::now()->subDays($madeDaysAgo);
        User::query()->whereKey($user->id)->update([
            'created_at' => $made, 'last_login_at' => $workedDaysAgo === null ? null : Carbon::now()->subDays($workedDaysAgo)]);
        DB::table('company_user')->where('user_id', $user->id)->update(['updated_at' => $made]);

        return $user->fresh();
    }

    private function pivot(User $user): object
    {
        return DB::table('company_user')->where('company_id', $this->company->id)->where('user_id', $user->id)->first();
    }

    private function assertTold(User $user, int $times): void
    {
        $this->assertSame($times, Notification::query()->withoutGlobalScopes()->where('user_id', $user->id)->where('type', IdleLogins::NOTICE)->count());
    }
}
