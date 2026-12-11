<?php

declare(strict_types=1);

namespace Tests\Feature\Core;

use App\Core\Security\LoginWays;
use App\Core\Services\SettingsService;
use App\Core\Support\CompanyContext;
use App\Models\Company;
use App\Models\User;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * ⭐ লগইনের উপায় — প্রতিটা কোম্পানি নিজে ঠিক করে (মালিকের অনুমোদিত লগইনের নমুনা, ৭ ডিসেম্বর ২০২৬, পর্দা ২৮; ধাপ ঙ)।
 *
 *   আঙুল/মুখ — কোম্পানি ধরে চালু-বন্ধ; বন্ধ হলে প্রস্তাব, নতুন চাবি আর "যোগ করুন" নেই
 *   "মনে রাখুন" শুরু থেকে টিক — গোটা ব্যবস্থার, কেবল সব কোম্পানির মালিকের
 *   ফোনে QR — কোম্পানি ধরে চালু-বন্ধ (ধাপ চ)
 *   Google, Microsoft, অফিসের SSO — কোম্পানির নিজের অ্যাপ, অবস্থা সারিতে, চাবি নিচের ঘরে; অ্যাপের PIN — সত্যিকারের সুইচ
 *   (মালিকের আদেশ ৮ ডিসেম্বর ২০২৬; আগের "শীঘ্রই আসছে" আর নেই)
 *   পাসওয়ার্ড — সবসময় খোলা, তালাবদ্ধ
 */
final class EachCompanyChoosesItsWaysToSignInTest extends TestCase
{
    use RefreshDatabase;

    private Company $company;

    private User $owner;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(DemoSeeder::class);
        $this->company = Company::query()->where('code', 'TDEPOT')->firstOrFail();
        $this->owner = User::query()->where('email', 'owner@abos.test')->firstOrFail();
        CompanyContext::set($this->company->id, $this->company->defaultBranch()?->id);
        $this->actingAs($this->owner);
    }

    public function test_the_page_has_every_row_of_the_sample_and_only_built_ways_can_be_switched(): void
    {
        $html = $this->get(route('system_admin.login-ways'))->assertOk()->getContent();

        foreach (['passkey', 'qr', 'authenticator', 'google', 'microsoft', 'oidc', 'app_pin', 'remember_default', 'lock', 'idle', 'password'] as $row) {
            $this->assertStringContainsString('data-way="'.$row.'"', $html, "সারি নেই: {$row}");
        }

        // ⭐ Google · Microsoft · অফিসের SSO — অবস্থা সারিতে ("চাবি বসানো নেই"), চাবি নিচের নিজের ঘরে; ⛔ "শীঘ্রই আসছে" আর কোথাও নেই
        foreach (['google', 'microsoft', 'oidc'] as $row) {
            $this->assertMatchesRegularExpression('/data-way="'.$row.'" data-way-kind="sso"/', $html);
            $this->assertStringNotContainsString('name="ways['.$row.']"', $html);
            $this->assertStringContainsString('id="sso-'.$row.'"', $html);
            $this->assertStringContainsString(route('system_admin.login-ways.sso', $row), $html);
        }
        $this->assertSame(3, substr_count($html, __('system_admin::security.sso_not_set')));
        // ⭐ অফিসের ঘরে SAML 2.0-ও (সমন্বয়কের আদেশ, ৯ ডিসেম্বর ২০২৬; AnOfficeSignsInWithSamlTest) — ভাষা বাছাই আর IdP-তে বসানোর দুই ঠিকানা
        $this->assertStringContainsString('name="oidc[protocol]"', $html);
        $this->assertStringContainsString(e(__('system_admin::security.sso_protocol_saml')), $html);
        $this->assertStringContainsString(route('login.saml.acs', $this->company->public_id), $html);
        $this->assertStringContainsString(route('login.sso.back'), $html);

        // ⭐ অ্যাপের PIN — সত্যিকারের সুইচ, শুরুতে চালু
        $this->assertMatchesRegularExpression('/data-way="app_pin" data-way-kind="switch"/', $html);
        $this->assertStringContainsString('name="ways[app_pin]"', $html);

        // ⓘ পাসওয়ার্ড তালাবদ্ধ, সবসময় চালু
        $this->assertMatchesRegularExpression('/data-way="password" data-way-kind="fixed"/', $html);
        $this->assertStringNotContainsString('name="ways[password]"', $html);

        $this->assertStringContainsString('name="ways[passkey]"', $html);
        // ⭐ ধাপ চ — QR এখন বানানো, তাই সত্যিকারের সুইচ
        $this->assertMatchesRegularExpression('/data-way="qr" data-way-kind="switch"/', $html);
        $this->assertStringContainsString('name="ways[qr]"', $html);
    }

    /**
     * ⭐ সারির "বসান/বদলান" লিংক নিচের SSO ঘরে লাফায় — ঘরের মাথা যেন sticky মাথার বার আর মডিউল বারের নিচে না ঢাকে।
     * নীল চেহারা ৭৬৮-এ দুটো মিলে 98px (samlfinal ১১ ডিসেম্বর ২০২৬, axe target-size "#sso-oidc > summary"); scroll-mt-28 = 112px।
     */
    public function test_the_sso_box_a_row_link_jumps_to_lands_below_the_sticky_bars(): void
    {
        $html = $this->get(route('system_admin.login-ways'))->assertOk()->getContent();

        foreach (\App\Models\SsoApp::PROVIDERS as $p) {
            $this->assertStringContainsString('href="#sso-'.$p.'"', $html, "লিংক নেই: {$p}");
            $this->assertMatchesRegularExpression('/<details id="sso-'.$p.'" class="[^"]*\bscroll-mt-28\b/', $html, "ঘর sticky বারের নিচে ঢাকা পড়বে: {$p}");
        }
    }

    public function test_turning_passkeys_off_is_this_companys_choice_only(): void
    {
        $other = Company::query()->whereKeyNot($this->company->id)->firstOrFail();

        $this->put(route('system_admin.login-ways.update'), ['ways' => ['passkey' => '0']])
            ->assertRedirect(route('system_admin.login-ways'));

        $this->assertFalse((bool) app(SettingsService::class)->get(LoginWays::PASSKEY));
        $this->assertTrue((bool) CompanyContext::forCompany($other->id, fn () => app(SettingsService::class)->get(LoginWays::PASSKEY)));

        // ⓘ এই কোম্পানিতে — প্রস্তাব নেই, নতুন চাবি নয়, "যোগ করুন" নেই
        $this->get(route('passkey.offer'))->assertRedirect();
        $this->postJson(route('passkey.options'))->assertForbidden();
        $this->get(route('me.devices'))->assertOk()->assertDontSee('data-passkey-add', false);

        // ⓘ আবার চালু
        $this->put(route('system_admin.login-ways.update'), ['ways' => ['passkey' => '1']])->assertRedirect();
        $this->assertTrue((bool) app(SettingsService::class)->get(LoginWays::PASSKEY));
        $this->get(route('me.devices'))->assertSee('data-passkey-add', false);
    }

    public function test_the_door_reads_the_policy_of_the_company_the_person_lands_in(): void
    {
        $ways = app(LoginWays::class);
        $this->assertTrue($ways->passkeyFor($this->owner->fresh()));

        app(SettingsService::class)->set(LoginWays::PASSKEY, false);
        $other = $this->owner->companies()->whereKeyNot($this->company->id)->firstOrFail();
        CompanyContext::clear();

        $this->owner->forceFill(['current_company_id' => $this->company->id])->save();
        $this->assertFalse($ways->passkeyFor($this->owner->fresh()), 'নামবেন বন্ধ রাখা কোম্পানিতে');

        $this->owner->forceFill(['current_company_id' => $other->id])->save();
        $this->assertTrue($ways->passkeyFor($this->owner->fresh()), 'নামবেন অন্য কোম্পানিতে — তার নীতি');
    }

    public function test_remember_ticked_from_the_start_is_off_by_default_and_the_owner_can_turn_it_on(): void
    {
        $this->assertFalse(app(LoginWays::class)->rememberByDefault());

        $this->put(route('system_admin.login-ways.update'), ['ways' => ['passkey' => '1', 'remember_default' => '1']])->assertRedirect();
        $this->assertTrue(app(LoginWays::class)->rememberByDefault());

        auth()->logout();
        $this->flushSession();
        $this->assertMatchesRegularExpression('/name="remember" value="1"\s+checked/', $this->get(route('login'))->getContent());
    }

    /** ⛔ demo, ৮ ডিসেম্বর ২০২৬: "সব শাখা" দেখায় নিজের লগইনের দরজাগুলো ৪০৯ পেত — "আছি" না গেলে কাজের মাঝেই লগআউট */
    public function test_ones_own_sign_in_doors_stay_open_in_the_all_branches_view(): void
    {
        foreach (['idle.alive', 'passkey.options', 'passkey.store', 'passkey.later', 'passkey.never', 'mfa.codes',
            'me.passkeys.forget', 'me.devices.sign_out', 'me.computers.forget', 'system_admin.login-ways.update'] as $route) {
            $this->assertTrue(\App\Core\Services\AllBranchesView::opens($route), $route);
        }
    }

    /** ⛔ demo, ৮ ডিসেম্বর ২০২৬: কোম্পানিতে থাকা মানুষের "যোগ করুন" শাখার ছাপের পাহারায় ৪০৯ পেত — নিজের চাবি কোনো শাখার কাগজ নয় */
    public function test_adding_a_passkey_inside_a_company_is_not_stopped_by_the_branch_stamp(): void
    {
        $this->postJson(route('passkey.options'))->assertOk();

        // ⓘ ভুয়া উত্তর — পাহারা পেরোলে লাইব্রেরি ফেরায় (৪২২), শাখার ছাপ নয় (৪০৯)
        $this->postJson(route('passkey.store', ['from' => 'devices']), ['id' => 'x', 'rawId' => 'x', 'type' => 'public-key', 'response' => []])
            ->assertStatus(422);
    }

    public function test_only_people_who_manage_settings_open_the_page(): void
    {
        $clerk = User::factory()->create(['is_active' => true]);
        $clerk->companies()->attach($this->company->id);

        $this->actingAs($clerk)->get(route('system_admin.login-ways'))->assertForbidden();
        $this->actingAs($clerk)->put(route('system_admin.login-ways.update'), ['ways' => ['passkey' => '0']])->assertForbidden();
        $this->assertTrue((bool) app(SettingsService::class)->get(LoginWays::PASSKEY));
    }
}
