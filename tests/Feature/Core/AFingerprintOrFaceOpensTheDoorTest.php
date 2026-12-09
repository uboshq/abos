<?php

declare(strict_types=1);

namespace Tests\Feature\Core;

use App\Core\Security\MfaService;
use App\Core\Security\PasskeyService;
use App\Core\Security\Totp;
use App\Core\Security\TrustedComputers;
use App\Http\Controllers\Auth\LoginController;
use App\Models\Passkey;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\WorksInACompany;
use Tests\TestCase;

/**
 * ⭐ আঙুল বা মুখ (passkey) আর "আমার ডিভাইস" — মালিকের অনুমোদিত লগইনের নমুনা, ৭ ডিসেম্বর ২০২৬, ধাপ গ।
 *
 *   পর্দা ৩       — আইকন সারির প্রথমে আঙুল/মুখ, নিচে আঙুল · মুখ বাছাই
 *   পর্দা ১৪–১৬   — পাসওয়ার্ডে ঢোকার পরে প্রস্তাব (কেবল যেখানে কম্পিউটারের তালা আছে), চালু করা, "চালু হয়েছে"
 *   পর্দা ১৭      — নাম মনে আছে আর চাবি আছে → বড় বোতাম আঙুল/মুখ
 *   পর্দা ১৮–২০   — ঢোকা মেলে; না মিললে একটাই কথা
 *   পর্দা ২৭      — আমার ডিভাইস: চাবি, বিশ্বস্ত কম্পিউটার, Authenticator, নতুন ব্যাকআপ কোড (পাসওয়ার্ড দিয়ে)
 *
 * ⓘ ব্রাউজারের অংশটা এখানে একটা **সফটওয়্যার চাবি** — আসল ES256 (P-256) চাবি-জোড়া, CBOR হাতে বানানো, W3C-র একই বাইট-ক্রম।
 * তাই যাচাইটা নকল নয়: লাইব্রেরির পুরো W3C ধাপ (চ্যালেঞ্জ, origin, RP-হ্যাশ, UV, সই, গণনা) সত্যিকারের সইয়ের উপর চলে।
 */
final class AFingerprintOrFaceOpensTheDoorTest extends TestCase
{
    use WorksInACompany;
    use RefreshDatabase;

    private const PASSWORD = 'Right-pass-2026';

    private User $user;

    /** @var \OpenSSLAsymmetricKey */
    private $key;

    private string $credentialId;

    private int $counter = 0;

    private string $secret = '';

    protected function setUp(): void
    {
        parent::setUp();

        $this->user = User::factory()->create([
            'email' => 'rahim@abos.test',
            'password' => self::PASSWORD,
            'is_active' => true,
        ]);
        $this->putInACompany($this->user);
        // ⓘ নিষ্ক্রিয়তার মিনিট আগেই বাছা — নইলে লগইনের পরের প্রথম পাতা বাছাইয়ের কার্ড ([[AsksForIdleMinutesOnce]])
        $this->user->forceFill(['idle_minutes' => 30])->save();

        $key = openssl_pkey_new(['private_key_type' => OPENSSL_KEYTYPE_EC, 'curve_name' => 'prime256v1']);
        $this->assertNotFalse($key);
        $this->key = $key;
        $this->credentialId = random_bytes(32);
    }

    public function test_a_passkey_is_added_and_then_opens_the_door_without_a_password(): void
    {
        $this->addPasskey();

        $key = Passkey::query()->sole();
        $this->assertSame($this->user->id, $key->user_id);
        $this->assertSame(hash('sha256', $this->credentialId), $key->credential_hash);
        // ⛔ খাতায় কেবল সর্বজনীন চাবি — গোপন অংশ বা মুখ/আঙুলের কিছু নয়
        $this->assertStringNotContainsString('PRIVATE', (string) $key->getRawOriginal('source'));

        auth()->logout();
        $this->flushSession();

        $options = $this->postJson(route('login.passkey.options'))->assertOk()->json();
        $this->assertSame([], $options['allowCredentials'] ?? []);
        $this->assertSame('required', $options['userVerification']);

        $this->postJson(route('login.passkey'), $this->assertion($options['challenge']))
            ->assertOk()
            ->assertJson(['redirect' => route('dashboard')]);

        $this->assertAuthenticatedAs($this->user);
        $this->assertDatabaseHas('login_history', ['user_id' => $this->user->id, 'succeeded' => true]);
        $this->assertSame(1, $key->fresh()->sign_count);
    }

    /**
     * ⭐ মিলে গেলে — "স্বাগতম, …", শেষ প্রবেশ (এই ঢোকার **আগেরটা**) আর "এটা আমি নই" (নমুনা, পর্দা ১৯; [[LastSignIn]])।
     */
    public function test_the_welcome_names_the_person_and_the_sign_in_before_this_one(): void
    {
        $this->addPasskey();
        auth()->logout();
        $this->flushSession();

        // ⓘ নিষ্ক্রিয়তার মিনিট আগেই বাছা — নইলে লগইনের পরের প্রথম পাতা বাছাইয়ের কার্ড ([[AsksForIdleMinutesOnce]])
        $this->user->forceFill(['name' => 'রহিম', 'idle_minutes' => 30])->save();
        \App\Models\LoginAttempt::query()->create([
            'user_id' => $this->user->id,
            'identifier' => 'rahim@abos.test',
            'succeeded' => true,
            'user_agent' => 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/131.0 Safari/537.36',
            'place' => 'ময়মনসিংহ',
        ]);

        $options = $this->postJson(route('login.passkey.options'))->json();
        $done = $this->postJson(route('login.passkey'), $this->assertion($options['challenge']))->assertOk()->json();

        $this->assertSame(__('auth.card.welcome', ['name' => 'রহিম']), $done['welcome']);
        $this->assertStringContainsString('Chrome · Windows', (string) $done['last']);
        $this->assertStringContainsString('ময়মনসিংহ', (string) $done['last']);
        $this->assertSame(route('me.devices', ['not_me' => 1]), $done['notMe']);

        // ⓘ "এটা আমি নই" — আমার ডিভাইস পাতার উপরে কী করবেন
        $this->get($done['notMe'])->assertOk()->assertSee(__('auth.devices.not_me_title'));
        $this->get(route('me.devices'))->assertOk()->assertDontSee(__('auth.devices.not_me_title'));
    }

    /** ⭐ কোম্পানির নীতি আঙুল/মুখ বন্ধ করলে চাবি থাকলেও দরজা খোলে না — একই একটাই কথা (পর্দা ২৮, [[LoginWays]]) */
    public function test_a_company_that_turned_passkeys_off_keeps_the_door_shut(): void
    {
        $this->addPasskey();
        auth()->logout();
        $this->flushSession();

        app(\App\Core\Services\SettingsService::class)->set(\App\Core\Security\LoginWays::PASSKEY, false);

        $options = $this->postJson(route('login.passkey.options'))->json();
        $this->postJson(route('login.passkey'), $this->assertion($options['challenge']))
            ->assertStatus(422)
            ->assertJson(['message' => __('auth.card.passkey_failed')]);
        $this->assertGuest();

        // ⓘ নাম মনে থাকলেও বড় বোতাম আর আঙুল/মুখ নয়
        $this->withCookie(LoginController::REMEMBERED_ID, 'rahim@abos.test')
            ->get(route('login'))->assertOk()->assertDontSee(__('auth.card.passkey_enter'));
    }

    /** ⛔ demo, ৮ ডিসেম্বর ২০২৬: কিছুই না থাকা "আমার ডিভাইস"-এ ফর্ম নেই, তাই "যোগ করুন" CSRF পেত না (৪১৯) */
    public function test_an_empty_devices_page_still_carries_the_csrf_token_for_add(): void
    {
        $this->actingAs($this->user)->get(route('me.devices'))
            ->assertOk()
            ->assertSee('data-passkey-add', false)
            ->assertSee('<meta name="csrf-token" content="'.csrf_token().'">', false);
    }

    public function test_the_first_sign_in_ever_has_no_last_line(): void
    {
        $this->addPasskey();
        auth()->logout();
        $this->flushSession();
        \App\Models\LoginAttempt::query()->where('user_id', $this->user->id)->delete();

        $options = $this->postJson(route('login.passkey.options'))->json();
        $done = $this->postJson(route('login.passkey'), $this->assertion($options['challenge']))->assertOk()->json();

        $this->assertNull($done['last']);
    }

    public function test_two_step_is_not_asked_again_after_a_passkey(): void
    {
        $this->turnOnTwoStep();
        $this->addPasskey();
        auth()->logout();
        $this->flushSession();

        $options = $this->postJson(route('login.passkey.options'))->json();

        // ⓘ passkey নিজেই দুই প্রমাণ (চাবি + আঙুল/মুখ/PIN, UV required) — ছয় অঙ্ক আর চাওয়া হয় না
        $this->postJson(route('login.passkey'), $this->assertion($options['challenge']))->assertOk();
        $this->assertAuthenticatedAs($this->user);
    }

    public function test_one_answer_opens_the_door_once_and_a_wrong_signature_never(): void
    {
        $this->addPasskey();
        auth()->logout();
        $this->flushSession();

        $options = $this->postJson(route('login.passkey.options'))->json();
        $answer = $this->assertion($options['challenge']);

        $this->postJson(route('login.passkey'), $answer)->assertOk();
        auth()->logout();

        // ⛔ একই উত্তর দ্বিতীয়বার — প্রশ্নটা `pull` হয়ে গেছে
        $this->postJson(route('login.passkey'), $answer)
            ->assertStatus(422)
            ->assertJson(['message' => __('auth.card.passkey_failed')]);
        $this->assertGuest();

        // ⛔ নতুন প্রশ্ন, কিন্তু সই অন্য প্রশ্নের — মেলে না
        $this->postJson(route('login.passkey.options'))->assertOk();
        $this->postJson(route('login.passkey'), $this->assertion($options['challenge']))->assertStatus(422);
        $this->assertGuest();
    }

    public function test_a_stale_question_and_a_closed_account_get_the_same_answer(): void
    {
        $this->addPasskey();
        auth()->logout();
        $this->flushSession();

        $options = $this->postJson(route('login.passkey.options'))->json();
        $this->travel(PasskeyService::TTL_SECONDS + 5)->seconds();
        $this->postJson(route('login.passkey'), $this->assertion($options['challenge']))
            ->assertStatus(422)->assertJson(['message' => __('auth.card.passkey_failed')]);

        $this->user->forceFill(['is_active' => false])->save();
        $options = $this->postJson(route('login.passkey.options'))->json();
        $this->postJson(route('login.passkey'), $this->assertion($options['challenge']))
            ->assertStatus(422)->assertJson(['message' => __('auth.card.passkey_failed')]);
        $this->assertGuest();
    }

    public function test_an_unknown_key_is_refused_and_never_counts_towards_the_password_lock(): void
    {
        $options = $this->postJson(route('login.passkey.options'))->json();

        $this->postJson(route('login.passkey'), $this->assertion($options['challenge']))->assertStatus(422);
        $this->assertGuest();
        $this->assertDatabaseCount('login_history', 0);
    }

    public function test_the_offer_comes_only_where_the_computer_has_its_own_lock(): void
    {
        // ⓘ ব্রাউজার "তালা নেই" বললে (বা কিছুই না বললে — পুরনো পরীক্ষাগুলো) আগের মতো সোজা ড্যাশবোর্ড
        $this->post(route('login.store'), ['identifier' => 'rahim@abos.test', 'password' => self::PASSWORD])
            ->assertRedirect(route('dashboard'));
        auth()->logout();

        $this->post(route('login.store'), ['identifier' => 'rahim@abos.test', 'password' => self::PASSWORD, 'passkey_ok' => '1'])
            ->assertRedirect(route('passkey.offer'));

        $this->withHeader('User-Agent', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) Chrome/131.0')
            ->get(route('passkey.offer'))
            ->assertOk()
            ->assertSee(__('auth.card.offer_title', ['lock' => __('auth.card.lock_windows')]))
            ->assertSee(__('auth.card.offer_not_now'))
            ->assertSee(__('auth.card.offer_never'));

        $this->post(route('passkey.later'))->assertRedirect(route('dashboard'));
    }

    public function test_dont_ask_again_is_remembered(): void
    {
        $this->post(route('login.store'), ['identifier' => 'rahim@abos.test', 'password' => self::PASSWORD, 'passkey_ok' => '1']);
        $this->post(route('passkey.never'))->assertRedirect(route('dashboard'));
        $this->assertNotNull($this->user->fresh()->passkey_offer_off_at);
        auth()->logout();

        $this->post(route('login.store'), ['identifier' => 'rahim@abos.test', 'password' => self::PASSWORD, 'passkey_ok' => '1'])
            ->assertRedirect(route('dashboard'));
    }

    public function test_the_offer_survives_the_two_step_code(): void
    {
        $this->turnOnTwoStep();

        $this->post(route('login.store'), ['identifier' => 'rahim@abos.test', 'password' => self::PASSWORD, 'passkey_ok' => '1']);
        // ⓘ পরের ধাপের কোড — Totp গোনে আসল ঘড়ি (`time()`), Carbon-এর travel নয়; একই ধাপের কোড দ্বিতীয়বার চলে না
        $this->post(route('login.code'), ['code' => Totp::codeFor($this->secret, time() + 30)])->assertRedirect(route('passkey.offer'));
    }

    public function test_a_remembered_name_with_a_passkey_shows_the_big_passkey_button_first(): void
    {
        $this->addPasskey();
        auth()->logout();
        $this->flushSession();

        $this->withCookie(LoginController::REMEMBERED_ID, 'rahim@abos.test')
            ->get(route('login'))
            ->assertOk()
            ->assertSeeInOrder([$this->user->name, __('auth.card.passkey_enter'), __('auth.card.or_password'), __('auth.card.password_enter')])
            ->assertSee('name="identifier" value="rahim@abos.test"', false);

        // ⓘ "বদলান"/"অন্য উপায়" — সাধারণ কার্ড, আইকন সারির প্রথমে আঙুল/মুখ (পর্দা ৩)
        $this->withCookie(LoginController::REMEMBERED_ID, 'rahim@abos.test')
            ->get(route('login', ['other' => 1]))
            ->assertOk()
            ->assertDontSee(__('auth.card.passkey_enter'))
            ->assertSeeInOrder([__('auth.card.passkey_icon'), __('auth.card.via_authenticator')])
            ->assertSee(__('auth.card.passkey_finger'))
            ->assertSee(__('auth.card.passkey_face'));
    }

    public function test_a_remembered_name_without_a_passkey_sees_the_usual_card(): void
    {
        $this->withCookie(LoginController::REMEMBERED_ID, 'rahim@abos.test')
            ->get(route('login'))
            ->assertOk()
            ->assertDontSee(__('auth.card.passkey_enter'));
    }

    public function test_the_turned_on_screen_names_this_computer(): void
    {
        $this->addPasskey('Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 Chrome/131.0 Safari/537.36');
        $key = Passkey::query()->sole();

        $this->get(route('passkey.done', ['key' => $key->public_id]))
            ->assertOk()
            ->assertSee(__('auth.card.passkey_on_title'))
            ->assertSee($key->label)
            ->assertSee(route('me.devices'), false);

        // ⛔ অন্যের চাবির public_id দিয়ে কিছু দেখা যায় না
        // ⓘ অন্যজনও নিজের কোম্পানিতে — নইলে কোম্পানি-ছাড়া মানুষ সব পাতাতেই ৪০৩ পান ([[ResolveCompanyContext]])
        $other = User::factory()->create(['is_active' => true]);
        $this->putInACompany($other, 'OTH');
        $this->actingAs($other)->get(route('passkey.done', ['key' => $key->public_id]))->assertRedirect(route('me.devices'));
    }

    public function test_the_same_key_cannot_be_added_twice(): void
    {
        $this->addPasskey();

        $options = $this->postJson(route('passkey.options'))->assertOk()->json();
        $this->assertCount(1, $options['excludeCredentials']);

        $this->postJson(route('passkey.store'), $this->attestation($options['challenge'], $options['rp']['id']))
            ->assertStatus(422);
        $this->assertSame(1, Passkey::query()->count());
    }

    public function test_my_devices_lists_every_door_and_each_can_be_closed(): void
    {
        $this->turnOnTwoStep();
        $this->addPasskey();
        $computer = app(TrustedComputers::class)->trust($this->user, request(), 'Chrome · Windows (home)');

        $this->get(route('me.devices'))
            ->assertOk()
            ->assertSee(__('auth.devices.title'))
            ->assertSee(__('auth.devices.kind_passkey'))
            ->assertSee('Chrome · Windows (home)')
            ->assertSee(__('auth.devices.authenticator'))
            ->assertSee(trans_choice('auth.devices.codes_left', 8, ['count' => 8]));

        $key = Passkey::query()->sole();

        $this->delete(route('me.passkeys.forget', $key->public_id))->assertRedirect(route('me.devices'));
        $this->assertSame(0, Passkey::query()->count());

        $this->delete(route('me.computers.forget', $computer->public_id))->assertRedirect(route('me.devices'));
        $this->assertNotNull($computer->fresh()->revoked_at);
    }

    public function test_nobody_closes_someone_elses_doors(): void
    {
        $this->addPasskey();
        $key = Passkey::query()->sole();
        $computer = app(TrustedComputers::class)->trust($this->user, request(), 'Chrome · Windows');

        $other = User::factory()->create(['is_active' => true]);
        $this->putInACompany($other, 'OTH');

        $this->actingAs($other)->delete(route('me.passkeys.forget', $key->public_id))->assertNotFound();
        $this->actingAs($other)->delete(route('me.computers.forget', $computer->public_id))->assertNotFound();
        $this->assertSame(1, Passkey::query()->count());
        $this->assertNull($computer->fresh()->revoked_at);
    }

    public function test_new_backup_codes_need_the_password_and_void_the_old_ones(): void
    {
        $old = $this->turnOnTwoStep();
        $this->actingAs($this->user);

        $this->from(route('me.devices'))->post(route('mfa.codes'), ['password' => 'wrong'])
            ->assertRedirect(route('me.devices'))
            ->assertSessionHasErrors('codes_password');

        $this->post(route('mfa.codes'), ['password' => self::PASSWORD])
            ->assertRedirect(route('mfa'))
            ->assertSessionHas('recovery_codes');

        $fresh = session('recovery_codes');
        $this->assertCount(MfaService::RECOVERY_CODES, $fresh);
        $this->assertFalse(app(MfaService::class)->verify($this->user->fresh(), $old[0]));
        $this->assertTrue(app(MfaService::class)->verify($this->user->fresh(), $fresh[0]));
    }

    public function test_every_new_door_is_behind_a_rate_limit(): void
    {
        foreach (['login.passkey.options', 'login.passkey', 'passkey.options', 'passkey.store', 'mfa.codes'] as $name) {
            $this->assertTrue(
                collect(app('router')->getRoutes()->getByName($name)->gatherMiddleware())->contains(fn ($m) => str_starts_with((string) $m, 'throttle:')),
                $name.' has no throttle',
            );
        }
    }

    // ── সফটওয়্যার চাবি ────────────────────────────────────────────────────

    private function addPasskey(?string $agent = null): void
    {
        $this->actingAs($this->user);

        $options = $this->postJson(route('passkey.options'))->assertOk()->json();
        $this->assertSame('required', $options['authenticatorSelection']['residentKey']);
        $this->assertSame('required', $options['authenticatorSelection']['userVerification']);

        $request = $agent === null ? $this : $this->withHeader('User-Agent', $agent);

        $request->postJson(route('passkey.store'), $this->attestation($options['challenge'], $options['rp']['id']))
            ->assertOk()
            ->assertJsonStructure(['redirect']);
    }

    /** @return list<string> আটটা ব্যাকআপ কোড; চাবিটা `$this->secret`-এ */
    private function turnOnTwoStep(): array
    {
        $mfa = app(MfaService::class);
        $this->secret = $mfa->begin($this->user);
        $codes = $mfa->confirm($this->user->fresh(), Totp::codeFor($this->secret));
        $this->user = $this->user->fresh();

        $this->assertIsArray($codes);

        return $codes;
    }

    /** @return array<string, mixed> `navigator.credentials.create()`-এর উত্তর, JSON রূপে */
    private function attestation(string $challenge, string $rpId): array
    {
        $details = openssl_pkey_get_details($this->key);
        $cose = $this->cbor([1 => 2, 3 => -7, -1 => 1, -2 => ['b' => str_pad($details['ec']['x'], 32, "\0", STR_PAD_LEFT)], -3 => ['b' => str_pad($details['ec']['y'], 32, "\0", STR_PAD_LEFT)]]);

        $authData = hash('sha256', $rpId, true)
            .chr(0x45) // UP + UV + AT
            .pack('N', 0)
            .str_repeat("\0", 16)
            .pack('n', strlen($this->credentialId)).$this->credentialId
            .$cose;

        $client = json_encode(['type' => 'webauthn.create', 'challenge' => $challenge, 'origin' => $this->origin(), 'crossOrigin' => false]);

        return [
            'id' => $this->b64u($this->credentialId),
            'rawId' => $this->b64u($this->credentialId),
            'type' => 'public-key',
            'response' => [
                'clientDataJSON' => $this->b64u($client),
                'attestationObject' => $this->b64u($this->cbor(['fmt' => 'none', 'attStmt' => [], 'authData' => ['b' => $authData]])),
                'transports' => ['internal'],
            ],
            'clientExtensionResults' => [],
        ];
    }

    /** @return array<string, mixed> `navigator.credentials.get()`-এর উত্তর */
    private function assertion(string $challenge): array
    {
        $this->counter++;
        $rpId = (string) parse_url($this->origin(), PHP_URL_HOST);
        $authData = hash('sha256', $rpId, true).chr(0x05).pack('N', $this->counter);
        $client = json_encode(['type' => 'webauthn.get', 'challenge' => $challenge, 'origin' => $this->origin(), 'crossOrigin' => false]);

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

    private function origin(): string
    {
        $url = parse_url((string) config('app.url'));

        return ($url['scheme'] ?? 'http').'://'.($url['host'] ?? 'localhost').(isset($url['port']) ? ':'.$url['port'] : '');
    }

    /**
     * ছোট CBOR লেখক (RFC 8949) — পূর্ণসংখ্যা, লেখা, বাইট (`['b' => …]`) আর map; WebAuthn-এর যতটুকু লাগে।
     */
    private function cbor(mixed $value): string
    {
        $head = static function (int $major, int $length): string {
            return match (true) {
                $length < 24 => chr(($major << 5) | $length),
                $length < 256 => chr(($major << 5) | 24).chr($length),
                $length < 65536 => chr(($major << 5) | 25).pack('n', $length),
                default => chr(($major << 5) | 26).pack('N', $length),
            };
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
