<?php

declare(strict_types=1);

namespace Tests\Feature\Core;

use App\Core\Security\InviteLinks;
use App\Core\Security\SingleSignOn;
use App\Models\Company;
use App\Models\LoginAttempt;
use App\Models\SsoApp;
use App\Models\User;
use App\Models\UserInvite;
use App\Models\UserSsoLink;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Concerns\WorksInACompany;
use Tests\TestCase;

/**
 * ⭐ লগইনের আমন্ত্রণ — যাঁকে লিংক পাঠানো হলো (নমুনা, ৯ ডিসেম্বর ২০২৬, পর্দা ২–৫; [[InviteController]], [[InviteLinks]])।
 *
 * প্রতিটা নিয়ম: লিংক খোলে আর নিজের পাসওয়ার্ড বসে — কর্মীর দরজার সমান নিয়ম (নিয়মের ছক) · ⛔ ঢোকানো হয় না · একবারই ·
 * ৭২ ঘণ্টা · নতুন লিংক পুরনোটা বাতিল · বন্ধ অ্যাকাউন্ট বা কোম্পানির বাইরে গেলে লিংক মরে · মরা লিংকের একটাই কথা আর
 * খাতায় চাবির ছাপের টুকরো (চাবি নিজে নয়) · Google দিয়ে জোড়া — জোড়া আর খরচ একসাথে; অন্যের পরিচয় হলে লিংক অক্ষত;
 * অন্য ব্রাউজারে ফেরা বা মাঝপথে বাতিল হলে জোড়াও বসে না · দুই ট্যাবে একসাথে — একটাই জেতে · প্রতিটা খোঁজায় কোম্পানি।
 */
final class AnInvitationLinkLetsANewPersonInTest extends TestCase
{
    use RefreshDatabase;
    use WorksInACompany;

    private const GOOD = 'Notun-ghor-2026';

    private User $person;

    private User $admin;

    private Company $company;

    private string $idTokenNow = '';

    protected function setUp(): void
    {
        parent::setUp();

        $this->admin = User::factory()->create(['email' => 'admin@univer.test', 'is_active' => true]);
        $this->company = $this->putInACompany($this->admin);

        $this->person = User::factory()->create([
            'name' => 'Rahim Uddin', 'email' => 'rahim@univer.test', 'login_id' => 'rahim', 'is_active' => true,
            'password' => 'Someone-else-chose-1',
        ]);
        $this->person->companies()->attach($this->company->id, ['is_active' => true]);
        $this->person->forceFill(['current_company_id' => $this->company->id])->save();

        SsoApp::query()->create([
            'company_id' => $this->company->id, 'provider' => SsoApp::GOOGLE, 'client_id' => 'google-client',
            'client_secret' => 'google-secret', 'domain' => 'univer.test', 'enabled' => true,
        ]);

        auth()->logout();
        Http::fake(['oauth2.googleapis.com/*' => fn () => Http::response(['id_token' => $this->idTokenNow, 'access_token' => 'x'])]);
    }

    // ── সাহায্যকারী ──────────────────────────────────────────────────

    private function invite(?User $for = null): string
    {
        return app(InviteLinks::class)->make($for ?? $this->person, (int) $this->company->id, $this->admin)['token'];
    }

    private function setPassword(string $token, string $password = self::GOOD, ?string $again = null): TestResponse
    {
        return $this->post(route('invite.password', $token), ['password' => $password, 'password_confirmation' => $again ?? $password]);
    }

    private function assertDead(TestResponse $response): void
    {
        $response->assertOk()->assertSee(__('auth.invite.dead_title'))->assertDontSee(__('auth.invite.set_password'));
        $this->assertGuest();
    }

    private function googleSays(string $nonce, string $subject): void
    {
        $b64 = fn (string $s): string => rtrim(strtr(base64_encode($s), '+/', '-_'), '=');
        $this->idTokenNow = $b64('{"alg":"RS256"}').'.'.$b64((string) json_encode([
            'iss' => 'https://accounts.google.com', 'aud' => 'google-client', 'sub' => $subject, 'email' => 'rahim@gmail.test',
            'email_verified' => true, 'nonce' => $nonce, 'exp' => time() + 600, 'iat' => time(),
        ])).'.'.$b64('sig');
    }

    /** @return array{state: string, nonce: string} */
    private function startGoogle(string $token): array
    {
        $response = $this->post(route('invite.sso', $token), ['provider' => 'google']);
        parse_str((string) parse_url((string) $response->headers->get('Location'), PHP_URL_QUERY), $q);
        $this->assertSame('S256', $q['code_challenge_method'] ?? null);

        return ['state' => (string) $q['state'], 'nonce' => (string) $q['nonce']];
    }

    private function back(string $state): TestResponse
    {
        return $this->get(route('login.sso.back', ['state' => $state, 'code' => 'code-from-google']));
    }

    // ── পাসওয়ার্ড ───────────────────────────────────────────────────

    public function test_the_link_opens_and_sets_the_persons_own_password_once_without_signing_in(): void
    {
        $token = $this->invite();

        // ⛔ টেবিলে চাবি নেই — কেবল ছাপ; মেয়াদ ৭২ ঘণ্টা
        $row = UserInvite::query()->where('company_id', $this->company->id)->firstOrFail();
        $this->assertSame(hash('sha256', $token), $row->token_hash);
        $this->assertSame(0, DB::table('user_invites')->where('token_hash', $token)->count());
        $this->assertSame(InviteLinks::HOURS, (int) round(now()->diffInHours($row->expires_at)));

        $this->get(route('invite.show', $token))->assertOk()
            ->assertSee(__('auth.invite.welcome', ['name' => 'Rahim Uddin']))
            ->assertSee('rahim@univer.test')
            ->assertSee(__('auth.invite.link.google'))
            // ⓘ কোম্পানিতে চালু নয় — বোতাম নেই
            ->assertDontSee(__('auth.invite.link.microsoft'));

        $this->setPassword($token)->assertRedirect(route('login'));
        $this->assertGuest();
        $this->get(route('login'))->assertSee(__('auth.invite.done_password'));
        $this->get(route('login'))->assertDontSee(__('auth.invite.done_password'));

        $this->assertTrue(Hash::check(self::GOOD, (string) $this->person->fresh()->password));
        $this->assertSame(UserInvite::PASSWORD, $row->fresh()->used_how);
        $this->assertDatabaseHas('audit_trails', ['auditable_id' => $this->person->id, 'action' => 'password_set_by_invite']);

        // ⛔ একবারই — একই লিংক আবার
        $this->assertDead($this->get(route('invite.show', $token)));
        $this->assertDead($this->setPassword($token, 'Arekta-notun-2027'));
        $this->assertTrue(Hash::check(self::GOOD, (string) $this->person->fresh()->password));

        // ⓘ খাতায় চাবির ছাপের টুকরো, চাবি নিজে কখনো নয়
        $this->assertDatabaseHas('login_history', [
            'identifier' => 'invite:'.substr(hash('sha256', $token), 0, 12), 'succeeded' => false, 'reason' => LoginAttempt::INVITE_DEAD,
        ]);
        $this->assertSame(0, LoginAttempt::query()->where('identifier', 'like', '%'.$token.'%')->count());

        // ⓘ স্বাভাবিক দরজায় নতুন পাসওয়ার্ড চলে
        $this->post(route('login.store'), ['identifier' => 'rahim@univer.test', 'password' => self::GOOD]);
        $this->assertAuthenticatedAs($this->person);
    }

    /**
     * ⭐ নিয়মের ছক — কর্মীর দরজার সমান (৮ অক্ষর — বড় ক্ষমতায় ১২, অক্ষর আর সংখ্যা, দুইবার মেলে); ⛔ ভুল পাসওয়ার্ডে লিংক খরচ হয় না।
     *
     * @return array<string, array{0: string, 1: string|null, 2: bool}>
     */
    public static function passwords(): array
    {
        return [
            // ⭐ মেঝে ৮ (মালিক, ১৬ ডিসেম্বর ২০২৬; [[LongerForTopRoles]]) — সাধারণ কর্মীর আমন্ত্রণ
            '7 অক্ষর' => ['Ghor-26', null, false],
            '8 অক্ষর, ঠিক' => ['Ghor-26a', null, true],
            '12 অক্ষর, ঠিক' => ['Ghor-2026-ab', null, true],
            'সংখ্যা নেই' => ['Notun-ghor-abc', null, false],
            'অক্ষর নেই' => ['123456789012', null, false],
            'দ্বিতীয়বার মেলেনি' => [self::GOOD, 'Notun-ghor-2027', false],
            'খালি' => ['', null, false],
            'অনেক লম্বা, ঠিক' => [str_repeat('Ab1-', 16), null, true],
        ];
    }

    #[DataProvider('passwords')]
    public function test_the_password_follows_the_staff_door_rule_and_a_refused_one_keeps_the_link(string $password, ?string $again, bool $takes): void
    {
        // ⓘ ফাঁসের তালিকা TestCase-এর নকলে ([[TheSuiteNeverAsksTheRealLeakListTest]]) — বাইরে কিছু যায় না
        Http::preventStrayRequests();
        $token = $this->invite();

        $response = $this->setPassword($token, $password, $again);

        if ($takes) {
            $response->assertRedirect(route('login'));
            $this->assertTrue(Hash::check($password, (string) $this->person->fresh()->password));
            $this->assertNull(app(InviteLinks::class)->open($token), 'লিংক খরচ হয়নি');
        } else {
            $response->assertSessionHasErrors('password');
            $this->assertFalse(Hash::check($password, (string) $this->person->fresh()->password));
            $this->assertNotNull(app(InviteLinks::class)->open($token), '⛔ ভুল পাসওয়ার্ডে লিংক খরচ হয়ে গেল');
        }

        $this->assertGuest();
    }

    // ── লিংক মরে ────────────────────────────────────────────────────

    public function test_an_expired_a_replaced_a_revoked_or_a_switched_off_link_says_one_thing(): void
    {
        $bodies = [];
        // ⓘ কার্ডের ভিতরটুকু — পাতার বাকিটায় সময়ের শুভেচ্ছা আর প্রতিবারের CSP nonce বদলায়
        $card = function (TestResponse $r): string {
            preg_match('/<div class="sig-state".*?<\/a>/s', (string) $r->getContent(), $m);
            $this->assertNotEmpty($m, 'মরা লিংকের কার্ড নেই');

            return $m[0];
        };

        // ⓘ মেয়াদ শেষ
        $old = $this->invite();
        $this->travel(InviteLinks::HOURS * 60 + 1)->minutes();
        $this->assertDead($r = $this->get(route('invite.show', $old)));
        $bodies[] = $card($r);
        $this->travelBack();

        // ⓘ নতুন লিংক আগেরটা বাতিল করে — দুটো একসাথে খোলা নয়
        $first = $this->invite();
        $second = $this->invite();
        $this->assertDead($r = $this->get(route('invite.show', $first)));
        $bodies[] = $card($r);
        $this->get(route('invite.show', $second))->assertSee(__('auth.invite.set_password'));
        $this->assertSame(1, UserInvite::query()->where('company_id', $this->company->id)->where('user_id', $this->person->id)
            ->whereNull('revoked_at')->whereNull('used_at')->count());

        // ⓘ অ্যাডমিন বাতিল করলেন
        $this->assertSame(1, app(InviteLinks::class)->revoke($this->person, (int) $this->company->id, $this->admin));
        $this->assertDead($r = $this->get(route('invite.show', $second)));
        $bodies[] = $card($r);

        // ⓘ অ্যাকাউন্ট বন্ধ
        $third = $this->invite();
        $this->person->forceFill(['is_active' => false])->save();
        $this->assertDead($r = $this->get(route('invite.show', $third)));
        $bodies[] = $card($r);
        $this->assertDead($this->setPassword($third));

        // ⓘ কোম্পানি থেকে বের করা হয়েছে
        $this->person->forceFill(['is_active' => true])->save();
        $fourth = $this->invite();
        $this->person->companies()->detach($this->company->id);
        $this->assertDead($r = $this->get(route('invite.show', $fourth)));
        $bodies[] = $card($r);

        // ⓘ বানানো চাবি
        $this->assertDead($r = $this->get(route('invite.show', str_repeat('A', 43))));
        $bodies[] = $card($r);

        // ⛔ কোনটা, তা পাতা থেকে বোঝা যায় না
        $this->assertCount(1, array_unique($bodies), 'মরা লিংকের পাতা কারণ ভেদে আলাদা — কোনটা মরেছে, তা বোঝা যায়');
        $this->assertTrue(Hash::check('Someone-else-chose-1', (string) $this->person->fresh()->password));
    }

    public function test_two_tabs_at_once_only_one_spends_the_link(): void
    {
        $links = app(InviteLinks::class);
        $token = $this->invite();
        $a = $links->open($token);
        $b = $links->open($token);
        $this->assertNotNull($a);
        $this->assertNotNull($b);

        $this->assertTrue($links->spend($a, UserInvite::PASSWORD));
        $this->assertFalse($links->spend($b, SsoApp::GOOGLE), '⛔ একই লিংক দুইবার খরচ হলো');
        $this->assertSame(UserInvite::PASSWORD, UserInvite::query()->where('company_id', $this->company->id)->value('used_how'));
    }

    /** ⛔ প্রতিটা খোঁজায় কোম্পানি — অন্য কোম্পানির নামে বাতিল বা শেষ লিংক দেখা যায় না */
    public function test_every_lookup_names_its_company(): void
    {
        $other = User::factory()->create(['is_active' => true]);
        $otherCompany = $this->putInACompany($other, 'OTH');
        auth()->logout();
        $this->person->companies()->attach($otherCompany->id, ['is_active' => true]);

        $token = $this->invite();
        $links = app(InviteLinks::class);

        $this->assertNull($links->last($this->person, (int) $otherCompany->id));
        $this->assertSame(0, $links->revoke($this->person, (int) $otherCompany->id, $other));
        $this->assertNotNull($links->open($token));

        // ⓘ অন্য কোম্পানির লিংক এই কোম্পানির খোলা লিংক বাতিল করে না
        $links->make($this->person, (int) $otherCompany->id, $other);
        $this->assertNotNull($links->open($token));
    }

    // ── Google দিয়ে জোড়া ─────────────────────────────────────────────

    public function test_google_links_through_the_link_and_spends_it_and_then_opens_the_door(): void
    {
        $token = $this->invite();
        $trip = $this->startGoogle($token);
        $this->googleSays($trip['nonce'], 'rahim-google');

        $this->back($trip['state'])->assertRedirect(route('login'));
        $this->assertGuest();
        $this->get(route('login'))->assertSee(__('auth.invite.done_sso', ['provider' => 'Google']))->assertSee('rahim@gmail.test · Google');

        $link = UserSsoLink::query()->where('company_id', $this->company->id)->where('user_id', $this->person->id)->firstOrFail();
        $this->assertSame(['https://accounts.google.com', 'rahim-google'], [$link->issuer, $link->subject]);
        $this->assertSame(SsoApp::GOOGLE, UserInvite::query()->where('company_id', $this->company->id)->value('used_how'));
        $this->assertDead($this->get(route('invite.show', $token)));
        // ⓘ পাসওয়ার্ড বদলায়নি
        $this->assertTrue(Hash::check('Someone-else-chose-1', (string) $this->person->fresh()->password));

        // ⭐ এখন লগইন পাতায় Google চাপলেই ঢোকেন
        $response = $this->post(route('login.sso'), ['provider' => 'google', 'identifier' => '']);
        parse_str((string) parse_url((string) $response->headers->get('Location'), PHP_URL_QUERY), $q);
        $this->googleSays((string) $q['nonce'], 'rahim-google');
        $this->back((string) $q['state'])->assertOk();
        $this->assertAuthenticatedAs($this->person);
    }

    public function test_someone_elses_google_account_leaves_the_link_open_and_links_nothing(): void
    {
        $other = User::factory()->create(['is_active' => true]);
        $other->companies()->attach($this->company->id, ['is_active' => true]);
        UserSsoLink::query()->create([
            'company_id' => $this->company->id, 'user_id' => $other->id, 'provider' => 'google',
            'issuer' => 'https://accounts.google.com', 'subject' => 'taken-sub',
        ]);

        $token = $this->invite();
        $trip = $this->startGoogle($token);
        $this->googleSays($trip['nonce'], 'taken-sub');

        $this->back($trip['state'])->assertRedirect(route('invite.show', $token))
            ->assertSessionHasErrors(['sso' => __('auth.sso.link_taken', ['provider' => 'Google'])]);
        $this->assertSame(0, UserSsoLink::query()->where('user_id', $this->person->id)->count());
        $this->assertNotNull(app(InviteLinks::class)->open($token), 'লিংক খোলা থাকার কথা — আবার চেষ্টা করা যায়');
        $this->assertGuest();
    }

    public function test_a_link_revoked_mid_trip_or_a_return_in_another_browser_links_nothing(): void
    {
        // ⓘ provider-এর পাতায় থাকতে অ্যাডমিন বাতিল করলেন
        $token = $this->invite();
        $trip = $this->startGoogle($token);
        app(InviteLinks::class)->revoke($this->person, (int) $this->company->id, $this->admin);
        $this->googleSays($trip['nonce'], 'rahim-google');
        $this->assertDead($this->back($trip['state']));
        $this->assertSame(0, UserSsoLink::query()->count());

        // ⓘ অন্য ব্রাউজারে ফেরা — সেশনে না state, না লিংক
        $token = $this->invite();
        $trip = $this->startGoogle($token);
        $this->googleSays($trip['nonce'], 'rahim-google');
        $this->flushSession();
        $this->back($trip['state'])->assertRedirect(route('login'));
        $this->assertSame(0, UserSsoLink::query()->count());
        $this->assertNotNull(app(InviteLinks::class)->open($token));

        // ⓘ state এই সেশনের, কিন্তু লিংকের চাবি সেশন থেকে মুছে গেছে
        $trip = $this->startGoogle($token);
        $this->googleSays($trip['nonce'], 'rahim-google');
        session()->forget(SingleSignOn::INVITE_SESSION);
        $this->assertDead($this->back($trip['state']));
        $this->assertSame(0, UserSsoLink::query()->count());
    }

    public function test_a_provider_the_company_has_not_switched_on_is_refused_on_the_link_page(): void
    {
        $token = $this->invite();

        $this->post(route('invite.sso', $token), ['provider' => 'microsoft'])
            ->assertRedirect(route('invite.show', $token))
            ->assertSessionHasErrors('sso');
        $this->assertSame(0, DB::table('sso_states')->count());
        $this->assertNotNull(app(InviteLinks::class)->open($token));
    }
}
