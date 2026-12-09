<?php

declare(strict_types=1);

namespace Tests\Feature\Api;

use App\Core\Security\MfaService;
use App\Core\Security\SingleSignOn;
use App\Core\Security\Totp;
use App\Models\Company;
use App\Models\LoginAttempt;
use App\Models\SsoApp;
use App\Models\User;
use App\Models\UserSsoLink;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Testing\TestResponse;
use Tests\Concerns\WorksInACompany;
use Tests\TestCase;

/**
 * ⭐ ফোনের অ্যাপে Google / Microsoft / অফিসের SSO (সমন্বয়কের আদেশ, ৯ ডিসেম্বর ২০২৬; RFC 8252 — ফোনের নিজের browser,
 * অ্যাপের নিজের PKCE; [[SingleSignOn::APP]], [[AuthController::sso()]])।
 *
 * provider-এর জায়গায় Http::fake। প্রতিটা নিয়ম: অ্যাপের challenge ছাড়া যাত্রা শুরু হয় না · state/PKCE/nonce ব্রাউজারের
 * মতোই · টিকিট যায় অ্যাপের scheme-এ · ⛔ টিকিট খোলে কেবল সেই verifier আর সেই ফোন দিয়ে (scheme দখল করা অন্য অ্যাপ
 * টিকিট পেলেও কাজে লাগে না) · একবারই, পাঁচ মিনিট · ব্রাউজারের টিকিট অ্যাপে আর অ্যাপের টিকিট ব্রাউজারে খোলে না ·
 * জোড়া না থাকলে অ্যাপে "not_linked", খাতায় · বন্ধ অ্যাকাউন্ট / উপায় বন্ধ → off · তালা পড়া নাম খোলে না · দুই ধাপ
 * চালু থাকলে কোড, ভুল কোডে টিকিট অক্ষত · ফোন বসে SSO-র কোম্পানিতে · প্রতিটা খোঁজায় কোম্পানি।
 */
final class ThePhoneSignsInWithGoogleOrMicrosoftTest extends TestCase
{
    use RefreshDatabase;
    use WorksInACompany;

    /** ⓘ ফোনের আসল deviceId-র ধাঁচ — ১৬ বাইটের base64url, `_` আর `-` সহ ([[TokenStorage.deviceId]]) */
    private const PHONE = 'Hd8_x-2kQ9aZ3fV1mN0pLw';

    private User $user;

    private Company $company;

    private string $idTokenNow = '';

    protected function setUp(): void
    {
        parent::setUp();

        $this->user = User::factory()->create(['email' => 'rahim@univer.test', 'login_id' => 'rahim', 'password' => 'Right-pass-2026', 'is_active' => true]);
        $this->company = $this->putInACompany($this->user);
        $this->user->forceFill(['idle_minutes' => 30])->save();

        SsoApp::query()->create([
            'company_id' => $this->company->id, 'provider' => SsoApp::GOOGLE, 'client_id' => 'google-client',
            'client_secret' => 'google-secret', 'domain' => 'univer.test', 'enabled' => true,
        ]);
        UserSsoLink::query()->create([
            'company_id' => $this->company->id, 'user_id' => $this->user->id, 'provider' => 'google',
            'issuer' => 'https://accounts.google.com', 'subject' => 'rahim-google',
        ]);

        auth()->logout();
        Http::fake(['oauth2.googleapis.com/*' => fn () => Http::response(['id_token' => $this->idTokenNow, 'access_token' => 'x'])]);
    }

    // ── সাহায্যকারী ──────────────────────────────────────────────────

    private static function b64(string $raw): string
    {
        return rtrim(strtr(base64_encode($raw), '+/', '-_'), '=');
    }

    /** @return array{verifier: string, challenge: string} */
    private static function pkce(): array
    {
        $verifier = self::b64(random_bytes(32));

        return ['verifier' => $verifier, 'challenge' => self::b64(hash('sha256', $verifier, true))];
    }

    private function googleSays(string $nonce, string $subject = 'rahim-google'): void
    {
        $this->idTokenNow = self::b64('{"alg":"RS256"}').'.'.self::b64((string) json_encode([
            'iss' => 'https://accounts.google.com', 'aud' => 'google-client', 'sub' => $subject, 'email' => 'rahim@univer.test',
            'email_verified' => true, 'nonce' => $nonce, 'exp' => time() + 600, 'iat' => time(),
        ])).'.'.self::b64('sig');
    }

    /** ফোনের browser-এ যাত্রা — provider-এর পাতা পর্যন্ত, তারপর ফেরা; ফেরে অ্যাপের scheme-এর ঠিকানা */
    private function browserTrip(string $challenge, string $device = self::PHONE, string $subject = 'rahim-google'): string
    {
        $start = $this->get(route('login.app_sso', ['provider' => 'google', 'challenge' => $challenge, 'device' => $device]));
        $url = (string) $start->headers->get('Location');
        $this->assertStringStartsWith('https://accounts.google.com/', $url);
        parse_str((string) parse_url($url, PHP_URL_QUERY), $q);
        $this->assertSame('S256', $q['code_challenge_method'] ?? null);
        $this->assertNotSame($challenge, $q['code_challenge'] ?? null, 'সার্ভারের নিজের PKCE — অ্যাপেরটা provider-এ যায় না');

        $this->googleSays((string) $q['nonce'], $subject);

        return (string) $this->get(route('login.sso.back', ['state' => $q['state'], 'code' => 'code-from-google']))->headers->get('Location');
    }

    /** @return array<string, string> */
    private static function returnQuery(string $appUrl): array
    {
        parse_str((string) parse_url($appUrl, PHP_URL_QUERY), $q);

        return $q;
    }

    /** @param array<string, string|null> $extra */
    private function exchange(string $ticket, string $verifier, string $device = self::PHONE, array $extra = []): TestResponse
    {
        $this->app['auth']->forgetGuards();

        return $this->postJson(route('api.auth.sso'), array_filter([
            'ticket' => $ticket, 'verifier' => $verifier, 'deviceId' => $device, 'platform' => 'android',
        ] + $extra));
    }

    // ── ঢোকা ─────────────────────────────────────────────────────────

    public function test_the_phone_signs_in_with_google_through_its_own_browser_and_its_own_pkce(): void
    {
        $pkce = self::pkce();
        $back = $this->browserTrip($pkce['challenge']);

        $this->assertStringStartsWith(SingleSignOn::APP_SCHEME.':/sso?', $back);
        $q = self::returnQuery($back);
        $this->assertSame('google', $q['provider']);
        // ⛔ ফোনের browser-এ কেউ ঢোকেন না
        $this->assertGuest();

        $response = $this->exchange($q['code'], $pkce['verifier'])->assertOk();
        $this->assertNotEmpty($response->json('accessToken'));
        $this->assertNotEmpty($response->json('refreshToken'));
        $this->assertDatabaseHas('login_history', ['user_id' => $this->user->id, 'identifier' => 'google:rahim', 'succeeded' => true]);
        $this->assertSame(1, DB::table('sync_devices')->where('device_id', self::PHONE)->count());

        // ⛔ একবারই
        $this->exchange($q['code'], $pkce['verifier'])->assertStatus(401)->assertJson(['reason' => 'expired']);
    }

    public function test_the_ticket_opens_only_with_the_apps_verifier_on_the_same_phone_and_within_five_minutes(): void
    {
        $pkce = self::pkce();
        $q = self::returnQuery($this->browserTrip($pkce['challenge']));

        // ⛔ scheme দখল করা অন্য অ্যাপ — টিকিট আছে, verifier নেই
        $this->exchange($q['code'], self::pkce()['verifier'])->assertStatus(401);
        // ⛔ একই verifier, অন্য ফোন
        $this->exchange($q['code'], $pkce['verifier'], 'another-phone')->assertStatus(401);
        // ⓘ ভুল চেষ্টায় টিকিট মরে না — আসল অ্যাপ তখনো পারে
        $this->exchange($q['code'], $pkce['verifier'])->assertOk();

        // ⓘ পাঁচ মিনিটের বেশি পুরনো
        $pkce = self::pkce();
        $q = self::returnQuery($this->browserTrip($pkce['challenge']));
        $this->travel(SingleSignOn::TICKET_MINUTES + 1)->minutes();
        $this->exchange($q['code'], $pkce['verifier'])->assertStatus(401);
    }

    public function test_a_browser_ticket_never_opens_the_phone_and_an_app_ticket_never_opens_the_browser(): void
    {
        $sso = app(SingleSignOn::class);
        $pkce = self::pkce();
        $q = self::returnQuery($this->browserTrip($pkce['challenge']));

        // ⛔ অ্যাপের টিকিট ব্রাউজারের দরজায়
        $this->assertNull($sso->peek($q['code'], (int) $this->company->id));
        $this->assertFalse($sso->spend($q['code'], (int) $this->company->id));

        // ⛔ ব্রাউজারের টিকিট অ্যাপের দরজায় — challenge ছাড়া সারি
        $plain = 'browser-ticket-for-the-test-0123456789abcdefghij';
        DB::table('sso_tickets')->insert([
            'public_id' => (string) \Illuminate\Support\Str::uuid7(), 'ticket_hash' => hash('sha256', $plain),
            'company_id' => $this->company->id, 'user_id' => $this->user->id,
            'link_id' => UserSsoLink::query()->where('company_id', $this->company->id)->value('id'), 'created_at' => now(),
        ]);
        $this->exchange($plain, $pkce['verifier'])->assertStatus(401);
        $this->assertFalse($sso->spend($plain, (int) $this->company->id, forApp: true));

        $this->exchange($q['code'], $pkce['verifier'])->assertOk();
    }

    public function test_the_start_needs_the_apps_challenge_and_a_phone_and_says_why_to_the_app(): void
    {
        foreach ([
            ['provider' => 'google', 'challenge' => 'short', 'device' => self::PHONE],
            ['provider' => 'google', 'challenge' => self::pkce()['challenge'], 'device' => ''],
            ['provider' => 'facebook', 'challenge' => self::pkce()['challenge'], 'device' => self::PHONE],
        ] as $bad) {
            $this->assertSame(SingleSignOn::appReturn(['error' => 'bad_request']), $this->get(route('login.app_sso', $bad))->headers->get('Location'));
        }

        // ⓘ এই provider কোনো কোম্পানিতে চালু নয়
        $this->assertSame(
            SingleSignOn::appReturn(['error' => 'which', 'provider' => 'microsoft']),
            $this->get(route('login.app_sso', ['provider' => 'microsoft', 'challenge' => self::pkce()['challenge'], 'device' => self::PHONE]))->headers->get('Location'),
        );
        $this->assertSame(0, DB::table('sso_states')->count());
    }

    public function test_an_unlinked_google_account_goes_back_to_the_app_as_not_linked_and_is_journaled(): void
    {
        $pkce = self::pkce();
        $q = self::returnQuery($this->browserTrip($pkce['challenge'], self::PHONE, 'someone-else'));

        $this->assertSame('not_linked', $q['error'] ?? null);
        $this->assertArrayNotHasKey('code', $q);
        $this->assertSame(0, DB::table('sso_tickets')->count());
        $this->assertDatabaseHas('login_history', ['user_id' => null, 'succeeded' => false, 'reason' => LoginAttempt::SSO_NOT_LINKED]);
    }

    public function test_a_return_in_another_browser_gives_no_ticket(): void
    {
        $pkce = self::pkce();
        $start = $this->get(route('login.app_sso', ['provider' => 'google', 'challenge' => $pkce['challenge'], 'device' => self::PHONE]));
        parse_str((string) parse_url((string) $start->headers->get('Location'), PHP_URL_QUERY), $q);
        $this->googleSays((string) $q['nonce']);
        $this->flushSession();

        $this->get(route('login.sso.back', ['state' => $q['state'], 'code' => 'code-from-google']))->assertRedirect(route('login'));
        $this->assertSame(0, DB::table('sso_tickets')->count());
    }

    public function test_a_switched_off_account_a_company_that_turned_google_off_or_a_locked_name_does_not_get_in(): void
    {
        $pkce = self::pkce();
        $q = self::returnQuery($this->browserTrip($pkce['challenge']));
        $this->user->forceFill(['is_active' => false])->save();
        $this->exchange($q['code'], $pkce['verifier'])->assertStatus(403)->assertJson(['reason' => 'off']);
        $this->assertDatabaseHas('login_history', ['user_id' => $this->user->id, 'reason' => LoginAttempt::SSO_OFF]);

        $this->user->forceFill(['is_active' => true])->save();
        $pkce = self::pkce();
        $q = self::returnQuery($this->browserTrip($pkce['challenge']));
        SsoApp::query()->where('company_id', $this->company->id)->update(['enabled' => false]);
        $this->exchange($q['code'], $pkce['verifier'])->assertStatus(403)->assertJson(['reason' => 'off']);

        // ⓘ পাসওয়ার্ডে তালা পড়া নাম — SSO দিয়েও না
        SsoApp::query()->where('company_id', $this->company->id)->update(['enabled' => true]);
        $pkce = self::pkce();
        $q = self::returnQuery($this->browserTrip($pkce['challenge']));
        foreach (range(1, \App\Core\Security\LoginLock::TRIES) as $i) {
            $this->postJson('/api/v1/auth/login', ['identifier' => 'rahim', 'password' => 'wrong-'.$i, 'deviceId' => self::PHONE]);
        }
        $this->exchange($q['code'], $pkce['verifier'])->assertStatus(423)->assertJson(['reason' => 'locked']);
        $this->assertSame(0, DB::table('sso_tickets')->whereNotNull('used_at')->count());
    }

    /** ⛔ NEXUS-এর শিক্ষা খ: টিকিট খরচ হয় দুই ধাপ পেরোনোর পরে — ভুল কোডে অক্ষত */
    public function test_with_two_step_on_the_code_is_asked_and_a_wrong_code_does_not_burn_the_ticket(): void
    {
        $mfa = app(MfaService::class);
        $secret = $mfa->begin($this->user);
        $this->assertIsArray($mfa->confirm($this->user->fresh(), Totp::codeFor($secret)));

        $pkce = self::pkce();
        $q = self::returnQuery($this->browserTrip($pkce['challenge']));

        $this->exchange($q['code'], $pkce['verifier'])->assertStatus(409)->assertJson(['needsCode' => true, 'codeWasWrong' => false]);
        $this->exchange($q['code'], $pkce['verifier'], self::PHONE, ['code' => '000000'])->assertStatus(409)->assertJson(['codeWasWrong' => true]);
        $this->assertSame(0, DB::table('sso_tickets')->whereNotNull('used_at')->count(), '⛔ ভুল কোডে টিকিট খরচ হয়ে গেল');

        $this->exchange($q['code'], $pkce['verifier'], self::PHONE, ['code' => Totp::codeFor($secret, time() + 30)])->assertOk();
        $this->assertNotNull(DB::table('sync_devices')->where('device_id', self::PHONE)->value('second_step_at'));
    }

    /** ⛔ প্রতিটা খোঁজায় কোম্পানি — ফোন বসে SSO-র কোম্পানিতে; অন্য কোম্পানির একই পরিচয় কাজে লাগে না */
    public function test_the_phone_sits_in_the_company_whose_app_proved_the_person(): void
    {
        $other = User::factory()->create(['is_active' => true]);
        $otherCompany = $this->putInACompany($other, 'OTH');
        auth()->logout();
        $this->user->companies()->attach($otherCompany->id, ['is_active' => true]);
        $this->user->forceFill(['current_company_id' => $otherCompany->id])->save();

        $pkce = self::pkce();
        $q = self::returnQuery($this->browserTrip($pkce['challenge']));
        $this->exchange($q['code'], $pkce['verifier'])->assertOk();

        $this->assertSame((int) $this->company->id, (int) $this->user->fresh()->current_company_id);
        $this->assertSame((int) $this->company->id, (int) DB::table('sync_devices')->where('device_id', self::PHONE)->value('company_id'));
    }
}
