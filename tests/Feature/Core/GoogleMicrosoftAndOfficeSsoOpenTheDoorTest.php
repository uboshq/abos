<?php

declare(strict_types=1);

namespace Tests\Feature\Core;

use App\Core\Security\MfaService;
use App\Core\Security\PublicAddress;
use App\Core\Security\SingleSignOn;
use App\Core\Security\Totp;
use App\Http\Controllers\Auth\LoginController;
use App\Models\Company;
use App\Models\LoginAttempt;
use App\Models\SsoApp;
use App\Models\User;
use App\Models\UserSsoLink;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request as SentRequest;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Testing\TestResponse;
use Tests\Concerns\WorksInACompany;
use Tests\TestCase;

/**
 * ⭐ Google, Microsoft আর অফিসের SSO দিয়ে ঢোকা — মালিকের অনুমোদিত লগইনের নমুনা, ৭ ডিসেম্বর ২০২৬ (পর্দা ১, ২৪, ২৫, ২৭, ২৮);
 * মালিকের আদেশ ৮ ডিসেম্বর ২০২৬; নকশা NEXUS-এর GoogleAndMicrosoftSignInTest-এর মতো ([[SingleSignOn]])।
 *
 * provider-এর জায়গায় Http::fake — token endpoint যা ফেরায়, পরীক্ষা নিজে বানায় (iss, aud, exp, nonce, tid)। প্রতিটা নিয়ম:
 *   জোড়া থাকলে ঢোকে · state আর টিকিট একবারই · ইমেইল মিললেও জোড়া না থাকলে ঢোকে না · ভুল state / nonce / iss / aud / অন্য
 *   ব্রাউজার / provider-এর "বাতিল" · Microsoft-এ অন্য tenant · দুই ধাপ চালু থাকলে কোড, ভুল কোডে টিকিট অক্ষত (শিক্ষা খ) ·
 *   প্রতিটা খোঁজায় কোম্পানি (শিক্ষা ক) · নিজে জোড়া আর খোলা, আবার পাসওয়ার্ড দিয়ে · বোতাম কেবল চালু আর চাবি বসানো থাকলে।
 */
final class GoogleMicrosoftAndOfficeSsoOpenTheDoorTest extends TestCase
{
    use RefreshDatabase;
    use WorksInACompany;

    private const PASSWORD = 'Right-pass-2026';

    private const TENANT = '72f988bf-86f1-41af-91ab-2d7cd011db47';

    private const OTHER_TENANT = '9188040d-6c67-4c5b-b112-36a304b66dad';

    private const ISSUER = 'https://idp.example.com';

    private User $user;

    private Company $company;

    private string $idTokenNow = '';

    protected function setUp(): void
    {
        parent::setUp();

        // ⓘ পরীক্ষায় DNS নেই — অফিসের IdP-র নাম সাধারণ ইন্টারনেটের একটা IP ([[PublicAddress]])
        PublicAddress::$resolver = fn (string $host): array => ['93.184.216.34'];

        $this->user = User::factory()->create([
            'email' => 'alamin@univer.test', 'login_id' => 'alamin', 'password' => self::PASSWORD, 'is_active' => true,
        ]);
        $this->company = $this->putInACompany($this->user);
        $this->user->forceFill(['idle_minutes' => 30])->save();

        foreach ([
            SsoApp::GOOGLE => ['tenant' => null, 'issuer' => null],
            SsoApp::MICROSOFT => ['tenant' => self::TENANT, 'issuer' => null],
            SsoApp::OIDC => ['tenant' => null, 'issuer' => self::ISSUER],
        ] as $provider => $extra) {
            SsoApp::query()->create([
                'company_id' => $this->company->id, 'provider' => $provider, 'client_id' => $provider.'-client',
                'client_secret' => $provider.'-secret', 'domain' => 'univer.test', 'enabled' => true,
            ] + $extra);
        }

        auth()->logout();
        $this->fakeTheProviders();
    }

    // ── সাহায্যকারী ──────────────────────────────────────────────────

    /** @return array{state: string, nonce: string, challenge: string, url: string} */
    private function trip(string $provider, string $typed = ''): array
    {
        $response = $this->post(route('login.sso'), ['provider' => $provider, 'identifier' => $typed]);
        $url = (string) $response->headers->get('Location');
        parse_str((string) parse_url($url, PHP_URL_QUERY), $q);

        $this->assertSame('S256', $q['code_challenge_method'] ?? null, 'PKCE S256 বাধ্যতামূলক');
        $this->assertMatchesRegularExpression('/^[0-9a-f]{48}$/', (string) ($q['state'] ?? ''));
        $this->assertNotEmpty($q['nonce'] ?? null);
        $this->assertSame(route('login.sso.back'), $q['redirect_uri'] ?? null);

        return ['state' => (string) $q['state'], 'nonce' => (string) $q['nonce'], 'challenge' => (string) $q['code_challenge'], 'url' => $url];
    }

    /** @param array<string, mixed> $claims */
    private static function idToken(array $claims): string
    {
        $b64 = fn (string $s): string => rtrim(strtr(base64_encode($s), '+/', '-_'), '=');

        return $b64('{"alg":"RS256","typ":"JWT"}').'.'.$b64((string) json_encode($claims)).'.'.$b64('signature');
    }

    /** @param array<string, mixed> $override */
    private function providerAnswers(string $provider, string $nonce, string $subject = 'sub-123', array $override = []): void
    {
        $claims = match ($provider) {
            SsoApp::GOOGLE => ['iss' => 'https://accounts.google.com', 'aud' => 'google-client', 'email' => 'alamin@univer.test', 'email_verified' => true],
            SsoApp::MICROSOFT => ['iss' => 'https://login.microsoftonline.com/'.self::TENANT.'/v2.0', 'tid' => self::TENANT, 'aud' => 'microsoft-client', 'preferred_username' => 'alamin@univer.test'],
            default => ['iss' => self::ISSUER, 'aud' => 'oidc-client', 'email' => 'alamin@univer.test'],
        };

        $this->idTokenNow = self::idToken(array_merge($claims, ['sub' => $subject, 'nonce' => $nonce, 'exp' => time() + 600, 'iat' => time()], $override));
    }

    /**
     * ⓘ একটাই fake, পুরো test-এ — প্রতিবার কেবল ফেরত দেওয়া id_token বদলায় ([[providerAnswers()]])। ⚠️ `Http::fake()` আবার ডাকলে
     * নতুন stub পুরনোর পিছনে বসে, আর প্রথম মেলাটাই জেতে — তাই দ্বিতীয় যাত্রা প্রথমটার nonce পেত।
     */
    private function fakeTheProviders(): void
    {
        $token = fn () => Http::response(['id_token' => $this->idTokenNow, 'access_token' => 'x']);

        Http::fake([
            self::ISSUER.'/.well-known/openid-configuration' => Http::response([
                'issuer' => self::ISSUER, 'authorization_endpoint' => self::ISSUER.'/authorize', 'token_endpoint' => self::ISSUER.'/token',
            ]),
            'oauth2.googleapis.com/*' => $token,
            'login.microsoftonline.com/*' => $token,
            self::ISSUER.'/token' => $token,
        ]);
    }

    private function back(string $state, string $code = 'code-from-provider'): TestResponse
    {
        return $this->get(route('login.sso.back', ['state' => $state, 'code' => $code]));
    }

    private function linkAs(User $user, Company $company, string $provider, string $issuer, string $subject = 'sub-123'): UserSsoLink
    {
        return UserSsoLink::query()->create([
            'company_id' => $company->id, 'user_id' => $user->id, 'provider' => $provider, 'issuer' => $issuer, 'subject' => $subject,
        ]);
    }

    private function refusedWith(TestResponse $response, string $key, string $provider): void
    {
        $response->assertRedirect(route('login'));
        $response->assertSessionHasErrors(['sso' => __('auth.sso.'.$key, ['provider' => __('auth.sso.name.'.$provider)])]);
        $this->assertGuest();
    }

    // ── ঢোকা ─────────────────────────────────────────────────────────

    public function test_a_linked_google_account_signs_in_once_with_pkce_and_the_state_is_gone_after(): void
    {
        $this->linkAs($this->user, $this->company, SsoApp::GOOGLE, 'https://accounts.google.com');
        $trip = $this->trip(SsoApp::GOOGLE);
        $this->providerAnswers(SsoApp::GOOGLE, $trip['nonce']);

        $this->back($trip['state'])->assertOk()
            ->assertSee(__('auth.card.welcome', ['name' => $this->user->name]))
            ->assertSee('alamin@univer.test · Google');
        $this->assertAuthenticatedAs($this->user);

        // ⓘ PKCE — token endpoint পেল সেই verifier, যার S256 পাতায় যাওয়া challenge
        Http::assertSent(function (SentRequest $sent) use ($trip): bool {
            $verifier = (string) ($sent->data()['code_verifier'] ?? '');

            return str_contains($sent->url(), 'oauth2.googleapis.com')
                && rtrim(strtr(base64_encode(hash('sha256', $verifier, true)), '+/', '-_'), '=') === $trip['challenge']
                && ($sent->data()['client_secret'] ?? null) === 'google-secret';
        });

        // ⛔ state মিলেই মোছা; খাতায় provider-এর নামে সফল
        $this->assertSame(0, DB::table('sso_states')->where('company_id', $this->company->id)->count());
        $this->assertDatabaseHas('login_history', ['user_id' => $this->user->id, 'identifier' => 'google:alamin', 'succeeded' => true]);
        $this->assertSame(1, DB::table('sso_tickets')->where('company_id', $this->company->id)->whereNotNull('used_at')->count());

        // ⛔ একই ফেরা আবার — state আর নেই; যাত্রাও শেষ, তাই বার্তায় সাধারণ "SSO"
        auth()->logout();
        $this->refusedWith($this->back($trip['state']), 'expired', 'any');
    }

    public function test_a_matching_email_without_a_link_never_gets_in_and_says_nothing_about_who_exists(): void
    {
        // ⓘ provider-এর ইমেইল হুবহু এই মানুষের — তবু জোড়া নেই, তাই না (nOAuth)
        $trip = $this->trip(SsoApp::GOOGLE);
        $this->providerAnswers(SsoApp::GOOGLE, $trip['nonce'], 'someone-else');

        $this->refusedWith($this->back($trip['state']), 'not_linked', SsoApp::GOOGLE);
        $this->assertDatabaseHas('login_history', ['user_id' => null, 'succeeded' => false, 'reason' => LoginAttempt::SSO_NOT_LINKED]);
        $this->assertSame(0, DB::table('sso_tickets')->count());
    }

    public function test_a_wrong_nonce_issuer_audience_or_expiry_is_refused(): void
    {
        $this->linkAs($this->user, $this->company, SsoApp::GOOGLE, 'https://accounts.google.com');

        foreach ([
            'nonce' => ['nonce' => 'not-the-one'],
            'issuer' => ['iss' => 'https://accounts.evil.example'],
            'audience' => ['aud' => 'someone-elses-client'],
            'expired' => ['exp' => time() - 3600],
            'two audiences without azp' => ['aud' => ['google-client', 'other']],
        ] as $why => $override) {
            $trip = $this->trip(SsoApp::GOOGLE);
            $this->providerAnswers(SsoApp::GOOGLE, $trip['nonce'], 'sub-123', $override);

            $this->refusedWith($this->back($trip['state']), 'refused', SsoApp::GOOGLE);
            $this->assertSame(0, DB::table('sso_tickets')->count(), $why);
        }

        $this->assertSame(5, LoginAttempt::query()->where('reason', LoginAttempt::SSO_REFUSED)->count());
    }

    public function test_a_wrong_state_another_browser_or_a_cancelled_callback_is_refused_as_live_would_see_it(): void
    {
        $this->linkAs($this->user, $this->company, SsoApp::GOOGLE, 'https://accounts.google.com');

        // ⓘ ভুল state — বানানো
        $trip = $this->trip(SsoApp::GOOGLE);
        $this->providerAnswers(SsoApp::GOOGLE, $trip['nonce']);
        $this->refusedWith($this->back(str_repeat('a', 48)), 'expired', SsoApp::GOOGLE);

        // ⓘ অন্য ব্রাউজারে ফেরা — state টেবিলে আছে, কিন্তু এই সেশনের নয় (login CSRF)
        $trip = $this->trip(SsoApp::GOOGLE);
        $this->providerAnswers(SsoApp::GOOGLE, $trip['nonce']);
        $this->flushSession();
        $this->refusedWith($this->back($trip['state']), 'expired', 'any');

        // ⓘ provider নিজেই "বাতিল" (error=access_denied), code ছাড়া
        $trip = $this->trip(SsoApp::GOOGLE);
        $this->refusedWith($this->get(route('login.sso.back', ['state' => $trip['state'], 'error' => 'access_denied'])), 'cancelled', SsoApp::GOOGLE);

        // ⓘ দশ মিনিটের বেশি পুরনো state
        $trip = $this->trip(SsoApp::GOOGLE);
        $this->providerAnswers(SsoApp::GOOGLE, $trip['nonce']);
        $this->travel(SingleSignOn::STATE_MINUTES + 1)->minutes();
        $this->refusedWith($this->back($trip['state']), 'expired', SsoApp::GOOGLE);
    }

    public function test_microsoft_lets_in_only_the_tenant_the_company_allowed(): void
    {
        $this->linkAs($this->user, $this->company, SsoApp::MICROSOFT, 'https://login.microsoftonline.com/'.self::TENANT.'/v2.0');

        $trip = $this->trip(SsoApp::MICROSOFT);
        $this->assertStringStartsWith('https://login.microsoftonline.com/'.self::TENANT.'/oauth2/v2.0/authorize?', $trip['url']);
        $this->providerAnswers(SsoApp::MICROSOFT, $trip['nonce'], 'sub-123', [
            'tid' => self::OTHER_TENANT, 'iss' => 'https://login.microsoftonline.com/'.self::OTHER_TENANT.'/v2.0',
        ]);
        $this->refusedWith($this->back($trip['state']), 'refused', SsoApp::MICROSOFT);

        // ⓘ issuer-এর tenant আর tid না মিললেও না
        $trip = $this->trip(SsoApp::MICROSOFT);
        $this->providerAnswers(SsoApp::MICROSOFT, $trip['nonce'], 'sub-123', ['iss' => 'https://login.microsoftonline.com/'.self::OTHER_TENANT.'/v2.0']);
        $this->refusedWith($this->back($trip['state']), 'refused', SsoApp::MICROSOFT);

        $trip = $this->trip(SsoApp::MICROSOFT);
        $this->providerAnswers(SsoApp::MICROSOFT, $trip['nonce']);
        $this->back($trip['state'])->assertOk();
        $this->assertAuthenticatedAs($this->user);
    }

    public function test_office_sso_finds_its_addresses_from_the_issuer_and_checks_the_issuer(): void
    {
        $this->linkAs($this->user, $this->company, SsoApp::OIDC, self::ISSUER);

        $this->providerAnswers(SsoApp::OIDC, 'later');
        $trip = $this->trip(SsoApp::OIDC);
        $this->assertStringStartsWith(self::ISSUER.'/authorize?', $trip['url']);

        $this->providerAnswers(SsoApp::OIDC, $trip['nonce'], 'sub-123', ['iss' => 'https://idp.evil.example']);
        $this->refusedWith($this->back($trip['state']), 'refused', SsoApp::OIDC);

        $trip = $this->trip(SsoApp::OIDC);
        $this->providerAnswers(SsoApp::OIDC, $trip['nonce']);
        $this->back($trip['state'])->assertOk();
        $this->assertAuthenticatedAs($this->user);
        $this->assertDatabaseHas('login_history', ['user_id' => $this->user->id, 'identifier' => 'oidc:alamin', 'succeeded' => true]);
    }

    protected function tearDown(): void
    {
        PublicAddress::$resolver = null;

        parent::tearDown();
    }

    /**
     * ⛔ নিরাপত্তা-নিরীক্ষা, ২৩ ডিসেম্বর ২০২৬ (SSRF): অফিসের প্রশাসক issuer-এ ভেতরের ঠিকানা লিখলে (10.x, 127.0.0.1, মেঘের মেটাডেটা)
     *    আমাদের সার্ভার সেটা ডাকত। এখন ডাকেই না — বোতাম "কোন অফিস" বলে ফেরে।
     */
    public function test_office_sso_never_calls_an_issuer_inside_a_private_network(): void
    {
        $this->linkAs($this->user, $this->company, SsoApp::OIDC, self::ISSUER);
        $this->providerAnswers(SsoApp::OIDC, 'later');
        PublicAddress::$resolver = fn (string $host): array => ['10.0.0.5'];

        $response = $this->post(route('login.sso'), ['provider' => SsoApp::OIDC, 'identifier' => '']);

        $response->assertRedirect(route('login'));
        $this->assertGuest();
        Http::assertNotSent(fn (SentRequest $sent): bool => str_contains($sent->url(), '/.well-known/openid-configuration'));
    }

    /** ⛔ NEXUS-এর শিক্ষা খ (৮ ডিসেম্বর ২০২৬): টিকিট খরচ হয় দুই ধাপ পেরোনোর পরে — ভুল কোডে টিকিট নষ্ট হয় না */
    public function test_with_two_step_on_the_code_is_asked_and_a_wrong_code_does_not_burn_the_ticket(): void
    {
        $mfa = app(MfaService::class);
        $secret = $mfa->begin($this->user);
        $this->assertIsArray($mfa->confirm($this->user->fresh(), Totp::codeFor($secret)));

        $this->linkAs($this->user, $this->company, SsoApp::GOOGLE, 'https://accounts.google.com');
        $trip = $this->trip(SsoApp::GOOGLE);
        $this->providerAnswers(SsoApp::GOOGLE, $trip['nonce']);

        $this->back($trip['state'])->assertRedirect(route('login'));
        $this->assertGuest();
        $this->assertIsArray(session(LoginController::PENDING)['sso'] ?? null);
        $this->get(route('login'))->assertSee(__('auth.card.two_step_title'));

        $ticket = fn () => DB::table('sso_tickets')->where('company_id', $this->company->id)->first();

        $this->post(route('login.code'), ['code' => '000000'])->assertRedirect(route('login'));
        $this->assertGuest();
        $this->assertNull($ticket()->used_at, '⛔ ভুল কোডে টিকিট খরচ হয়ে গেল');

        $this->post(route('login.code'), ['code' => Totp::codeFor($secret, time() + 30)])->assertRedirect();
        $this->assertAuthenticatedAs($this->user);
        $this->assertNotNull($ticket()->used_at);
        $this->assertDatabaseHas('login_history', ['user_id' => $this->user->id, 'identifier' => 'google:alamin', 'succeeded' => true]);
    }

    /** ⛔ NEXUS-এর শিক্ষা ক (৮ ডিসেম্বর ২০২৬): প্রতিটা খোঁজায় কোম্পানি — অন্য কোম্পানির একই পরিচয় বা টিকিট কাজে লাগে না */
    public function test_every_lookup_names_its_company(): void
    {
        $other = User::factory()->create(['email' => 'rahim@other.test', 'password' => self::PASSWORD, 'is_active' => true]);
        $otherCompany = $this->putInACompany($other, 'OTH');
        SsoApp::query()->create([
            'company_id' => $otherCompany->id, 'provider' => SsoApp::GOOGLE, 'client_id' => 'google-client',
            'client_secret' => 'other-secret', 'domain' => 'other.test', 'enabled' => true,
        ]);
        auth()->logout();

        // ⓘ একই Google পরিচয় অন্য কোম্পানিতে অন্য মানুষের — এই কোম্পানিতে কারও নয়
        $this->linkAs($other, $otherCompany, SsoApp::GOOGLE, 'https://accounts.google.com');

        $trip = $this->trip(SsoApp::GOOGLE, 'alamin@univer.test');
        $this->providerAnswers(SsoApp::GOOGLE, $trip['nonce']);
        $this->refusedWith($this->back($trip['state']), 'not_linked', SsoApp::GOOGLE);

        // ⓘ এই কোম্পানিতে জোড়া — ঢোকেন এই মানুষ, অন্যজন নন
        $this->linkAs($this->user, $this->company, SsoApp::GOOGLE, 'https://accounts.google.com');
        $trip = $this->trip(SsoApp::GOOGLE, 'alamin@univer.test');
        $this->providerAnswers(SsoApp::GOOGLE, $trip['nonce']);
        $this->back($trip['state'])->assertOk();
        $this->assertAuthenticatedAs($this->user);

        // ⓘ টিকিট নিজের কোম্পানির নামেই খোলে — অন্য কোম্পানির নামে দেখা বা খরচ যায় না
        $sso = app(SingleSignOn::class);
        $plain = 'ticket-for-the-test';
        DB::table('sso_tickets')->insert([
            'public_id' => (string) \Illuminate\Support\Str::uuid7(), 'ticket_hash' => hash('sha256', $plain),
            'company_id' => $this->company->id, 'user_id' => $this->user->id,
            'link_id' => UserSsoLink::query()->where('company_id', $this->company->id)->value('id'), 'created_at' => now(),
        ]);
        $this->assertNull($sso->peek($plain, $otherCompany->id));
        $this->assertFalse($sso->spend($plain, $otherCompany->id));
        $this->assertNotNull($sso->peek($plain, $this->company->id));
        $this->assertTrue($sso->spend($plain, $this->company->id));
        $this->assertFalse($sso->spend($plain, $this->company->id), 'টিকিট একবারই');
    }

    public function test_a_locked_or_switched_off_account_does_not_get_in_by_google_either(): void
    {
        $this->linkAs($this->user, $this->company, SsoApp::GOOGLE, 'https://accounts.google.com');
        $this->user->forceFill(['is_active' => false])->save();

        $trip = $this->trip(SsoApp::GOOGLE);
        $this->providerAnswers(SsoApp::GOOGLE, $trip['nonce']);
        $this->refusedWith($this->back($trip['state']), 'off', SsoApp::GOOGLE);
        $this->assertDatabaseHas('login_history', ['user_id' => $this->user->id, 'reason' => LoginAttempt::SSO_OFF]);

        // ⓘ কোম্পানি বন্ধ করল — চালু সুইচ নিভলে জোড়া থাকলেও না
        $this->user->forceFill(['is_active' => true])->save();
        $trip = $this->trip(SsoApp::GOOGLE);
        $this->providerAnswers(SsoApp::GOOGLE, $trip['nonce']);
        SsoApp::query()->where('company_id', $this->company->id)->where('provider', SsoApp::GOOGLE)->update(['enabled' => false]);
        $this->refusedWith($this->back($trip['state']), 'off', SsoApp::GOOGLE);
    }

    // ── পাতা ─────────────────────────────────────────────────────────

    public function test_the_buttons_show_only_when_switched_on_with_keys_set(): void
    {
        $html = $this->get(route('login'))->assertOk()->getContent();
        foreach (['google', 'microsoft', 'oidc'] as $way) {
            $this->assertStringContainsString('name="provider" value="'.$way.'"', $html);
        }

        SsoApp::query()->where('provider', SsoApp::GOOGLE)->update(['enabled' => false]);
        // ⓘ Microsoft-এ tenant ছাড়া অ্যাপ অসম্পূর্ণ — বোতাম নেই
        SsoApp::query()->where('provider', SsoApp::MICROSOFT)->update(['tenant' => null]);

        $html = $this->get(route('login'))->getContent();
        $this->assertStringNotContainsString('value="google"', $html);
        $this->assertStringNotContainsString('value="microsoft"', $html);
        $this->assertStringContainsString('value="oidc"', $html);
        // ⭐ মালিক, ৯ ডিসেম্বর ২০২৬: আইকন কখনো পর্দা ছাড়ে না — বন্ধ Google/Microsoft ঝাপসা, aria-disabled, কিছু পাঠায় না
        $this->assertSame(2, substr_count($html, 'aria-disabled="true" data-way-off'), '⛔ বন্ধ Google আর Microsoft-এর আইকন পর্দা থেকে সরে গেছে');
        $this->assertSame(2, substr_count($html, 'type="button" class="sig-opt is-off"'), 'বন্ধ আইকন কিছু পাঠায় না');
        $this->assertStringContainsString('role="status" data-way-off-note', $html, 'চাপলে বার্তাটা স্ক্রিন-রিডারও শোনে');
        $this->assertStringContainsString(e(__('auth.card.way_off')), $html);

        SsoApp::query()->delete();
        $html = $this->get(route('login'))->getContent();
        $this->assertStringNotContainsString('name="provider"', $html);
        $this->assertSame(2, substr_count($html, 'aria-disabled="true" data-way-off'), '⛔ চাবি ফাঁকা হলেও Google আর Microsoft থাকে, ঝাপসা');
        $this->assertStringNotContainsString(e(__('auth.sso.button.oidc')), $html, 'অফিসের SSO নমুনার পাঁচটার বাইরে — বন্ধ হলে দেখা যায় না');
    }

    public function test_the_administrator_keeps_the_secret_sealed_and_microsoft_needs_its_tenant(): void
    {
        SsoApp::query()->delete();
        $this->actingAs($this->user);
        $this->user->givePermissionTo(\Spatie\Permission\Models\Permission::findOrCreate('system_admin.settings.manage'));

        $this->put(route('system_admin.login-ways.sso', 'microsoft'), ['microsoft' => ['client_id' => 'ms-app', 'client_secret' => 's3cret-value']])
            ->assertSessionHasErrors('microsoft.tenant');

        $this->put(route('system_admin.login-ways.sso', 'google'), ['google' => [
            'client_id' => 'g-app.apps.googleusercontent.com', 'client_secret' => 's3cret-value', 'domain' => 'Univer.test', 'enabled' => '1',
        ]])->assertRedirect(route('system_admin.login-ways'));

        $raw = (string) DB::table('sso_apps')->where('company_id', $this->company->id)->where('provider', 'google')->value('client_secret');
        $this->assertNotSame('s3cret-value', $raw, '⛔ গোপন চাবি খোলা বসল');
        $this->assertSame('s3cret-value', SsoApp::query()->where('provider', 'google')->firstOrFail()->secret());
        $this->assertStringNotContainsString('s3cret-value', $this->get(route('system_admin.login-ways'))->assertOk()->getContent());

        // ⓘ চাবি খালি রেখে বদল — আগেরটাই থাকে
        $this->put(route('system_admin.login-ways.sso', 'google'), ['google' => ['client_id' => 'g-app.apps.googleusercontent.com', 'domain' => 'univer.test', 'enabled' => '1']])
            ->assertRedirect();
        $this->assertSame('s3cret-value', SsoApp::query()->where('provider', 'google')->firstOrFail()->secret());
    }

    // ── নিজের জোড়া ───────────────────────────────────────────────────

    public function test_a_person_links_their_own_account_with_the_password_again_and_unlinks_it_the_same_way(): void
    {
        $this->actingAs($this->user);

        $this->post(route('me.sso.link'), ['provider' => 'google', 'password' => 'wrong'])
            ->assertRedirect(route('me.devices'))->assertSessionHasErrors('sso_password');
        $this->assertSame(0, DB::table('sso_states')->count());

        $response = $this->post(route('me.sso.link'), ['provider' => 'google', 'password' => self::PASSWORD]);
        parse_str((string) parse_url((string) $response->headers->get('Location'), PHP_URL_QUERY), $q);
        $this->providerAnswers(SsoApp::GOOGLE, (string) $q['nonce'], 'my-google-sub');

        $this->back((string) $q['state'])->assertRedirect(route('me.devices'))->assertSessionHas('status');
        $link = UserSsoLink::query()->where('company_id', $this->company->id)->where('user_id', $this->user->id)->firstOrFail();
        $this->assertSame(['https://accounts.google.com', 'my-google-sub', 'alamin@univer.test'], [$link->issuer, $link->subject, $link->email]);
        $this->get(route('me.devices'))->assertOk()->assertSee('alamin@univer.test');

        // ⛔ অন্য কেউ একই Google অ্যাকাউন্ট জুড়তে পারেন না
        $other = User::factory()->create(['password' => self::PASSWORD, 'is_active' => true]);
        $other->companies()->attach($this->company->id, ['is_active' => true]);
        $other->forceFill(['current_company_id' => $this->company->id, 'idle_minutes' => 30])->save();
        $this->actingAs($other);
        $response = $this->post(route('me.sso.link'), ['provider' => 'google', 'password' => self::PASSWORD]);
        parse_str((string) parse_url((string) $response->headers->get('Location'), PHP_URL_QUERY), $q);
        $this->providerAnswers(SsoApp::GOOGLE, (string) $q['nonce'], 'my-google-sub');
        $this->back((string) $q['state'])->assertSessionHasErrors('sso');
        $this->assertSame(1, UserSsoLink::query()->count());

        // ⛔ অন্যের জোড়া খোলা যায় না — ৪০৪
        $this->delete(route('me.sso.unlink', $link->public_id), ['password' => self::PASSWORD])->assertNotFound();

        $this->actingAs($this->user);
        $this->delete(route('me.sso.unlink', $link->public_id), ['password' => 'wrong'])->assertSessionHasErrors('sso_password');
        $this->assertSame(1, UserSsoLink::query()->count());
        $this->delete(route('me.sso.unlink', $link->public_id), ['password' => self::PASSWORD])->assertRedirect(route('me.devices'));
        $this->assertSame(0, UserSsoLink::query()->count());
    }

    public function test_the_door_asks_for_the_office_email_when_two_companies_offer_the_same_provider(): void
    {
        $other = User::factory()->create(['is_active' => true]);
        $otherCompany = $this->putInACompany($other, 'OTH');
        SsoApp::query()->create([
            'company_id' => $otherCompany->id, 'provider' => SsoApp::GOOGLE, 'client_id' => 'g2',
            'client_secret' => 'x', 'domain' => 'other.test', 'enabled' => true,
        ]);
        auth()->logout();

        $this->post(route('login.sso'), ['provider' => 'google'])
            ->assertRedirect(route('login'))
            ->assertSessionHasErrors(['sso' => __('auth.sso.which', ['provider' => 'Google'])]);

        $trip = $this->trip(SsoApp::GOOGLE, 'someone@other.test');
        $this->assertStringContainsString('client_id=g2', $trip['url']);
    }
}
