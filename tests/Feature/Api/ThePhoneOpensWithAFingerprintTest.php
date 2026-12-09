<?php

declare(strict_types=1);

namespace Tests\Feature\Api;

use App\Core\Security\LoginWays;
use App\Core\Security\PasskeyService;
use App\Core\Services\SettingsService;
use App\Http\Controllers\Api\AuthController;
use App\Models\Passkey;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Laravel\Sanctum\Sanctum;
use Tests\Concerns\WorksInACompany;
use Tests\TestCase;

/**
 * ⭐ ফোনের আঙুলের ছাপ — Android passkey (ফোনের লগইনের নমুনা, ৯ ডিসেম্বর ২০২৬; মালিকের OK: আঙুল · Authenticator · Google ·
 * Microsoft; ceiling 643→645 owner OK 9 Dec 2026)।
 *
 *   বসানো — এই ফোনের প্রবেশ-টোকেনে, আবার পাসওয়ার্ড দিয়ে; কোম্পানি বন্ধ রাখলে নয়
 *   ঢোকা  — নাম ছাড়া প্রশ্ন, এককালীন প্রশ্ন-আইডি (১২০ সেকেন্ড, একবার); উত্তর মিললে পাসওয়ার্ডের লগইনের একই টোকেন
 *   ⛔ origin কেবল অ্যাপের সইয়ের ছাপ — ওয়েবের পাতার উত্তর ফোনের দরজায় নয়, ফোনেরটা ওয়েবের দরজায় নয়
 *
 * ⓘ ফোনের অংশটা এখানে একটা সফটওয়্যার চাবি — আসল ES256 চাবি-জোড়া, হাতে বানানো CBOR ([[AFingerprintOrFaceOpensTheDoorTest]]-এর
 * একই ধাঁচ)। তাই লাইব্রেরির পুরো W3C যাচাই সত্যিকারের সইয়ের উপর চলে। ✗ আসল আঙুল আর আসল Android-এর Credential Manager —
 * সেটা যন্ত্রে, এখানে নয়।
 */
final class ThePhoneOpensWithAFingerprintTest extends TestCase
{
    use RefreshDatabase;
    use WorksInACompany;

    private const PASSWORD = 'Right-pass-2026';

    private const PHONE = 'Hd8_x-2kQ9aZ3fV1mN0pLw';

    /** APK-র সইয়ের সনদের sha256, base64url — পরীক্ষার জন্য বানানো */
    private const APK_HASH = 'n9YqnZ2Lw0k1C3m7XcR4v8Yb2Hk6Qp5Ws1Ta0Ue9Gd0';

    private User $user;

    /** @var \OpenSSLAsymmetricKey */
    private $key;

    private string $credentialId;

    private int $counter = 0;

    protected function setUp(): void
    {
        parent::setUp();

        $this->user = User::factory()->create(['email' => 'rahim@abos.test', 'login_id' => 'rahim', 'password' => self::PASSWORD, 'is_active' => true]);
        $this->putInACompany($this->user);
        $this->user->forceFill(['idle_minutes' => 30])->save();

        config(['mobile.android.apk_key_hashes' => self::APK_HASH]);

        $key = openssl_pkey_new(['private_key_type' => OPENSSL_KEYTYPE_EC, 'curve_name' => 'prime256v1']);
        $this->assertNotFalse($key);
        $this->key = $key;
        $this->credentialId = random_bytes(32);
    }

    public function test_the_phone_adds_its_fingerprint_and_then_opens_with_it_without_a_password(): void
    {
        $this->addOnThePhone();

        $key = Passkey::query()->sole();
        $this->assertSame($this->user->id, $key->user_id);
        $this->assertStringNotContainsString('PRIVATE', (string) $key->getRawOriginal('source'));

        $this->app['auth']->forgetGuards();
        $options = $this->postJson('/api/v1/auth/passkey/options')->assertOk()->json();
        $this->assertMatchesRegularExpression('/^[A-Za-z0-9_-]{43}$/', $options['challengeId']);
        $this->assertSame([], $options['options']['allowCredentials'] ?? [], '⛔ নাম ছাড়া প্রশ্ন');
        $this->assertSame('required', $options['options']['userVerification']);

        $this->postJson('/api/v1/auth/passkey', [
            'challengeId' => $options['challengeId'],
            'credential' => $this->assertion($options['options']['challenge'], $options['options']['rpId']),
            'deviceId' => self::PHONE,
            'platform' => 'android',
        ])->assertOk()->assertJsonStructure(['accessToken', 'refreshToken', 'user']);

        $this->assertSame(1, $key->fresh()->sign_count);
        $this->assertSame(1, \Illuminate\Support\Facades\DB::table('sync_devices')->where('device_id', self::PHONE)->count());
    }

    public function test_a_question_is_answered_once_and_dies_after_120_seconds(): void
    {
        $this->addOnThePhone();
        $this->app['auth']->forgetGuards();

        $options = $this->postJson('/api/v1/auth/passkey/options')->json();
        $answer = ['challengeId' => $options['challengeId'], 'credential' => $this->assertion($options['options']['challenge'], $options['options']['rpId']), 'deviceId' => self::PHONE];
        $this->postJson('/api/v1/auth/passkey', $answer)->assertOk();
        $this->postJson('/api/v1/auth/passkey', $answer)->assertStatus(401)->assertJson(['reason' => 'passkey']);

        $late = $this->postJson('/api/v1/auth/passkey/options')->json();
        $this->travel(PasskeyService::TTL_SECONDS + 1)->seconds();
        $this->postJson('/api/v1/auth/passkey', [
            'challengeId' => $late['challengeId'],
            'credential' => $this->assertion($late['options']['challenge'], $late['options']['rpId']),
            'deviceId' => self::PHONE,
        ])->assertStatus(401);

        // ⛔ cache-এ প্রশ্ন-আইডি নিজে নয়, কেবল তার sha256
        $fresh = $this->postJson('/api/v1/auth/passkey/options')->json();
        $this->assertFalse(Cache::has(PasskeyService::APP_CACHE.$fresh['challengeId']));
        $this->assertTrue(Cache::has(PasskeyService::APP_CACHE.hash('sha256', $fresh['challengeId'])));
    }

    public function test_the_web_pages_answer_never_opens_the_phone_door_and_no_configured_app_opens_nothing(): void
    {
        $this->addOnThePhone();
        $this->app['auth']->forgetGuards();

        $options = $this->postJson('/api/v1/auth/passkey/options')->json();
        $this->postJson('/api/v1/auth/passkey', [
            'challengeId' => $options['challengeId'],
            'credential' => $this->assertion($options['options']['challenge'], $options['options']['rpId'], $this->webOrigin()),
            'deviceId' => self::PHONE,
        ])->assertStatus(401);

        config(['mobile.android.apk_key_hashes' => '']);
        $options = $this->postJson('/api/v1/auth/passkey/options')->json();
        $this->postJson('/api/v1/auth/passkey', [
            'challengeId' => $options['challengeId'],
            'credential' => $this->assertion($options['options']['challenge'], $options['options']['rpId']),
            'deviceId' => self::PHONE,
        ])->assertStatus(401);
        $this->assertSame(0, Passkey::query()->sole()->sign_count, 'a refused answer moves nothing');
    }

    public function test_the_phones_answer_never_opens_the_web_door(): void
    {
        $this->addOnThePhone();
        $this->app['auth']->forgetGuards();

        $options = $this->postJson(route('login.passkey.options'))->assertOk()->json();
        $this->postJson(route('login.passkey'), $this->assertion($options['challenge'], $options['rpId']))->assertStatus(422);
        $this->assertGuest('web');
    }

    public function test_adding_needs_the_password_again_and_the_companys_yes(): void
    {
        Sanctum::actingAs($this->user, [AuthController::APP]);

        $this->postJson('/api/v1/auth/passkey/add/options', ['password' => 'wrong-one'])
            ->assertStatus(422)->assertJson(['reason' => 'password']);
        $this->postJson('/api/v1/auth/passkey/add/options', [])->assertStatus(422);

        app(SettingsService::class)->set(LoginWays::PASSKEY, false);
        $this->postJson('/api/v1/auth/passkey/add/options', ['password' => self::PASSWORD])
            ->assertStatus(403)->assertJson(['reason' => 'off']);
        $this->assertSame(0, Passkey::query()->count());
    }

    public function test_a_closed_account_or_a_company_that_turned_it_off_gets_the_same_one_answer(): void
    {
        $this->addOnThePhone();
        $this->app['auth']->forgetGuards();

        app(SettingsService::class)->set(LoginWays::PASSKEY, false);
        $options = $this->postJson('/api/v1/auth/passkey/options')->json();
        $off = $this->postJson('/api/v1/auth/passkey', [
            'challengeId' => $options['challengeId'],
            'credential' => $this->assertion($options['options']['challenge'], $options['options']['rpId']),
            'deviceId' => self::PHONE,
        ])->assertStatus(401)->json('message');

        app(SettingsService::class)->set(LoginWays::PASSKEY, true);
        $this->user->forceFill(['is_active' => false])->save();
        $options = $this->postJson('/api/v1/auth/passkey/options')->json();
        $closed = $this->postJson('/api/v1/auth/passkey', [
            'challengeId' => $options['challengeId'],
            'credential' => $this->assertion($options['options']['challenge'], $options['options']['rpId']),
            'deviceId' => self::PHONE,
        ])->assertStatus(401)->json('message');

        $this->assertSame($off, $closed);
        $this->assertSame(__('auth.card.passkey_failed'), $off);
    }

    public function test_a_bad_question_id_never_touches_the_cache_and_every_new_door_is_rate_limited(): void
    {
        $this->postJson('/api/v1/auth/passkey', ['challengeId' => '../../x', 'credential' => ['id' => 'x'], 'deviceId' => self::PHONE])
            ->assertStatus(401);

        $routes = app('router')->getRoutes();
        foreach (['api.auth.passkey.options', 'api.auth.passkey', 'api.auth.passkey.add.options', 'api.auth.passkey.add'] as $name) {
            $route = $routes->getByName($name);
            $this->assertNotNull($route, $name);
            $this->assertNotEmpty(array_filter($route->gatherMiddleware(), fn ($m): bool => is_string($m) && str_starts_with($m, 'throttle:')), $name.' needs a throttle');
        }
    }

    // ── ফোনের সফটওয়্যার চাবি ──────────────────────────────────────────

    private function addOnThePhone(): void
    {
        Sanctum::actingAs($this->user, [AuthController::APP]);

        $options = $this->postJson('/api/v1/auth/passkey/add/options', ['password' => self::PASSWORD])->assertOk()->json();
        $this->assertSame('required', $options['options']['authenticatorSelection']['residentKey']);
        $this->assertSame('required', $options['options']['authenticatorSelection']['userVerification']);

        $this->postJson('/api/v1/auth/passkey/add', [
            'challengeId' => $options['challengeId'],
            'credential' => $this->attestation($options['options']['challenge'], $options['options']['rp']['id']),
            'label' => 'Android',
        ])->assertOk()->assertJson(['ok' => true]);
    }

    private function appOrigin(): string
    {
        return 'android:apk-key-hash:'.self::APK_HASH;
    }

    private function webOrigin(): string
    {
        $url = parse_url((string) config('app.url'));

        return ($url['scheme'] ?? 'http').'://'.($url['host'] ?? 'localhost').(isset($url['port']) ? ':'.$url['port'] : '');
    }

    /** @return array<string, mixed> Credential Manager-এর `registrationResponseJson` */
    private function attestation(string $challenge, string $rpId): array
    {
        $details = openssl_pkey_get_details($this->key);
        $cose = $this->cbor([1 => 2, 3 => -7, -1 => 1, -2 => ['b' => str_pad($details['ec']['x'], 32, "\0", STR_PAD_LEFT)], -3 => ['b' => str_pad($details['ec']['y'], 32, "\0", STR_PAD_LEFT)]]);

        $authData = hash('sha256', $rpId, true).chr(0x45).pack('N', 0).str_repeat("\0", 16)
            .pack('n', strlen($this->credentialId)).$this->credentialId.$cose;
        $client = json_encode(['type' => 'webauthn.create', 'challenge' => $challenge, 'origin' => $this->appOrigin()]);

        return [
            'id' => $this->b64u($this->credentialId),
            'rawId' => $this->b64u($this->credentialId),
            'type' => 'public-key',
            'response' => [
                'clientDataJSON' => $this->b64u((string) $client),
                'attestationObject' => $this->b64u($this->cbor(['fmt' => 'none', 'attStmt' => [], 'authData' => ['b' => $authData]])),
                'transports' => ['internal', 'hybrid'],
            ],
            'clientExtensionResults' => [],
        ];
    }

    /** @return array<string, mixed> Credential Manager-এর `authenticationResponseJson` */
    private function assertion(string $challenge, string $rpId, ?string $origin = null): array
    {
        $this->counter++;
        $authData = hash('sha256', $rpId, true).chr(0x05).pack('N', $this->counter);
        $client = (string) json_encode(['type' => 'webauthn.get', 'challenge' => $challenge, 'origin' => $origin ?? $this->appOrigin()]);

        openssl_sign($authData.hash('sha256', $client, true), $signature, $this->key, OPENSSL_ALGO_SHA256);

        return [
            'id' => $this->b64u($this->credentialId),
            'rawId' => $this->b64u($this->credentialId),
            'type' => 'public-key',
            'response' => [
                'clientDataJSON' => $this->b64u($client),
                'authenticatorData' => $this->b64u($authData),
                'signature' => $this->b64u($signature),
                'userHandle' => $this->b64u((string) $this->user->public_id),
            ],
            'clientExtensionResults' => [],
        ];
    }

    /** ছোট CBOR লেখক (RFC 8949) — [[AFingerprintOrFaceOpensTheDoorTest]]-এর একই */
    private function cbor(mixed $value): string
    {
        $head = static fn (int $major, int $length): string => match (true) {
            $length < 24 => chr(($major << 5) | $length),
            $length < 256 => chr(($major << 5) | 24).chr($length),
            $length < 65536 => chr(($major << 5) | 25).pack('n', $length),
            default => chr(($major << 5) | 26).pack('N', $length),
        };

        if (is_int($value)) {
            return $value >= 0 ? $head(0, $value) : $head(1, -1 - $value);
        }

        if (is_string($value)) {
            return $head(3, strlen($value)).$value;
        }

        if (is_array($value) && array_keys($value) === ['b']) {
            return $head(2, strlen($value['b'])).$value['b'];
        }

        $out = $head(5, count($value));

        foreach ($value as $k => $v) {
            $out .= $this->cbor($k).$this->cbor($v);
        }

        return $out;
    }

    private function b64u(string $bytes): string
    {
        return rtrim(strtr(base64_encode($bytes), '+/', '-_'), '=');
    }
}
