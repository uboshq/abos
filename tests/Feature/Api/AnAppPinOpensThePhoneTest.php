<?php

declare(strict_types=1);

namespace Tests\Feature\Api;

use App\Core\Security\AppPin;
use App\Core\Security\LoginWays;
use App\Core\Security\MfaService;
use App\Core\Security\Totp;
use App\Core\Services\SettingsService;
use App\Models\LoginAttempt;
use App\Models\SyncDevice;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Testing\TestResponse;
use Tests\Concerns\WorksInACompany;
use Tests\TestCase;

/**
 * ⭐ ফোনের অ্যাপ PIN — মালিকের অনুমোদিত লগইনের নমুনা, ৭ ডিসেম্বর ২০২৬, পর্দা ২৩ ("PIN বা আঙুল · ফোনে পাসওয়ার্ড জমা থাকে না ·
 * ৫ বার ভুল PIN দিলে আবার পাসওয়ার্ড"); মালিকের আদেশ ৮ ডিসেম্বর ২০২৬ ([[AppPin]], [[AppPinController]])।
 *
 *   বসে কেবল দুই ধাপ পেরোনো ফোনে, আবার পাসওয়ার্ড দিয়ে · কেবল bcrypt ছাপ · সহজ PIN (১১১১, ১২৩৪) নয় ·
 *   ৫ বার ভুলে এই ফোনের দুই টোকেন বাতিল (সমন্বয়কের শর্ত ৩) · ফোন টোকেনের নাম থেকে, শরীরের ঘর থেকে নয় ·
 *   কোম্পানি বন্ধ রাখলে বসে না, খোলে না · খাতায় `pin:` নামে।
 */
final class AnAppPinOpensThePhoneTest extends TestCase
{
    use RefreshDatabase;
    use WorksInACompany;

    private const PASSWORD = 'Right-pass-2026';

    private const PHONE = 'handset-pin-1';

    private User $user;

    private string $secret = '';

    /** @var list<string> দ্বিতীয় ফোন থেকে ব্যাকআপ কোড — একই TOTP ধাপ দুইবার চলে না ([[MfaService::spend()]]) */
    private array $codes = [];

    private bool $totpUsed = false;

    protected function setUp(): void
    {
        parent::setUp();

        $this->user = User::factory()->create(['email' => 'rahim@abos.test', 'login_id' => 'rahim', 'password' => self::PASSWORD, 'is_active' => true]);
        $this->putInACompany($this->user);
        $this->user->forceFill(['idle_minutes' => 30])->save();
    }

    private function turnOnTwoStep(): void
    {
        $mfa = app(MfaService::class);
        $this->secret = $mfa->begin($this->user);
        $codes = $mfa->confirm($this->user->fresh(), Totp::codeFor($this->secret));
        $this->assertIsArray($codes);
        $this->codes = $codes;
        $this->user = $this->user->fresh();
    }

    /** পরের ধাপের TOTP একবার, তারপর ব্যাকআপ কোড একটা একটা করে */
    private function nextCode(): ?string
    {
        if ($this->secret === '') {
            return null;
        }

        if (! $this->totpUsed) {
            $this->totpUsed = true;

            return Totp::codeFor($this->secret, time() + 30);
        }

        return (string) array_shift($this->codes);
    }

    /** ফোনে ঢোকা — দুই ধাপ চালু থাকলে কোডসহ (তবেই `second_step_at`) */
    private function phoneSignIn(string $device = self::PHONE): string
    {
        $this->app['auth']->forgetGuards();

        return (string) $this->postJson('/api/v1/auth/login', array_filter([
            'identifier' => 'rahim@abos.test',
            'password' => self::PASSWORD,
            'code' => $this->nextCode(),
            'deviceId' => $device,
        ]))->assertOk()->json('accessToken');
    }

    private function phoneApi(string $token): self
    {
        $this->app['auth']->forgetGuards();

        return $this->withToken($token);
    }

    private function setPin(string $token, string $pin, string $password = self::PASSWORD): TestResponse
    {
        return $this->phoneApi($token)->putJson(route('api.auth.pin.store'), ['pin' => $pin, 'password' => $password]);
    }

    private function check(string $token, string $pin): TestResponse
    {
        return $this->phoneApi($token)->postJson(route('api.auth.pin.check'), ['pin' => $pin]);
    }

    private function phone(): SyncDevice
    {
        return SyncDevice::query()->withoutGlobalScopes()->where('device_id', self::PHONE)->firstOrFail();
    }

    public function test_a_pin_is_set_only_on_a_phone_that_passed_two_step_with_the_password_again(): void
    {
        // ⓘ পাসওয়ার্ড-মাত্র ফোন — PIN নয়
        $plain = $this->phoneSignIn();
        $this->setPin($plain, '2580')->assertForbidden()->assertJsonPath('reason', 'unverified');

        $this->turnOnTwoStep();
        $token = $this->phoneSignIn();
        $this->assertNotNull($this->phone()->second_step_at);

        $this->setPin($token, '2580', 'wrong')->assertStatus(422)->assertJsonPath('reason', 'password');
        foreach (['1111', '1234', '9876', '0000'] as $weak) {
            $this->setPin($token, $weak)->assertStatus(422)->assertJsonPath('reason', 'weak');
        }
        $this->setPin($token, '25')->assertStatus(422);

        $this->setPin($token, '2580')->assertOk()->assertJson(['ok' => true, 'digits' => AppPin::DIGITS, 'tries' => AppPin::TRIES]);

        // ⛔ কেবল ছাপ — PIN খোলা কোথাও নয়
        $hash = (string) $this->phone()->getAttribute('pin_hash');
        $this->assertNotSame('2580', $hash);
        $this->assertTrue(Hash::check('2580', $hash));

        // ⭐ কে কবে কোন ফোনে PIN বসাল — অডিটে, আঙুলের চাবির একই নিয়মে; ⛔ PIN নিজে অডিটেও নয়
        $trail = \App\Models\AuditTrail::query()->where('action', 'app_pin_set')->latest('id')->first();
        $this->assertNotNull($trail, 'PIN বসানো অডিটে ওঠেনি');
        $this->assertSame(self::PHONE, $trail->reason);
        $this->assertStringNotContainsString('2580', (string) json_encode($trail->toArray()));
    }

    public function test_the_right_pin_opens_and_resets_the_count(): void
    {
        $this->turnOnTwoStep();
        $token = $this->phoneSignIn();
        $this->setPin($token, '2580')->assertOk();

        $this->check($token, '1397')->assertStatus(422)->assertJsonPath('triesLeft', AppPin::TRIES - 1);
        $this->check($token, '2580')->assertOk()->assertJson(['ok' => true]);
        $this->assertSame(0, (int) $this->phone()->getAttribute('pin_tries'));

        $this->assertDatabaseHas('login_history', ['user_id' => $this->user->id, 'identifier' => 'pin:rahim', 'succeeded' => true]);
        $this->assertDatabaseHas('login_history', ['user_id' => $this->user->id, 'identifier' => 'pin:rahim', 'reason' => LoginAttempt::WRONG_PIN]);
    }

    /** ⛔ সমন্বয়কের শর্ত ৩ (৮ ডিসেম্বর ২০২৬): ৫ বার ভুল = এই ফোনের টোকেন বাতিল, আবার পাসওয়ার্ড */
    public function test_five_wrong_pins_revoke_this_phones_tokens_and_ask_for_the_password_again(): void
    {
        $this->turnOnTwoStep();
        $token = $this->phoneSignIn();
        $other = $this->phoneSignIn('handset-other');
        $this->setPin($token, '2580')->assertOk();

        foreach (range(1, AppPin::TRIES - 1) as $try) {
            $this->check($token, '1397')->assertStatus(422)->assertJsonPath('triesLeft', AppPin::TRIES - $try);
        }

        $this->check($token, '1397')->assertStatus(423)->assertJsonPath('reason', 'locked');

        // ⛔ এই ফোনের প্রবেশ আর নবায়ন দুটোই নেই — PIN-ও নেই
        $names = $this->user->tokens()->pluck('name')->all();
        $this->assertNotContains('sync:'.self::PHONE, $names);
        $this->assertNotContains('refresh:'.self::PHONE, $names);
        $this->assertNull($this->phone()->getAttribute('pin_hash'));
        $this->phoneApi($token)->getJson('/api/v1/me')->assertUnauthorized();
        $this->assertTrue(\App\Models\AuditTrail::query()->where('action', 'app_pin_wiped')->where('reason', self::PHONE)->exists(),
            'পঞ্চম ভুলে PIN মোছা অডিটে ওঠেনি');

        // ⓘ অন্য ফোন চলতে থাকে
        $this->assertContains('sync:handset-other', $names);
        $this->phoneApi($other)->getJson('/api/v1/me')->assertOk();

        $this->assertDatabaseHas('login_history', ['user_id' => $this->user->id, 'reason' => LoginAttempt::PIN_LOCKED]);
    }

    public function test_the_phone_comes_from_its_own_token_never_from_the_body(): void
    {
        $this->turnOnTwoStep();
        $token = $this->phoneSignIn();
        $other = $this->phoneSignIn('handset-other');
        $this->setPin($token, '2580')->assertOk();

        // ⓘ অন্য ফোনের টোকেনে, শরীরে এই ফোনের নাম — তবু অন্য ফোনই; তার PIN নেই
        $this->phoneApi($other)->postJson(route('api.auth.pin.check'), ['pin' => '1397', 'deviceId' => self::PHONE])
            ->assertNotFound()->assertJsonPath('reason', 'not_set');
        $this->assertSame(0, (int) $this->phone()->getAttribute('pin_tries'));
    }

    public function test_a_company_that_turns_the_pin_off_neither_sets_nor_opens_it(): void
    {
        $this->turnOnTwoStep();
        $token = $this->phoneSignIn();
        $this->setPin($token, '2580')->assertOk();

        app(SettingsService::class)->set(LoginWays::APP_PIN, false);

        $this->check($token, '2580')->assertForbidden()->assertJsonPath('reason', 'off');
        $this->setPin($token, '3691')->assertForbidden()->assertJsonPath('reason', 'off');
    }

    public function test_the_refresh_token_does_not_open_the_pin_doors_and_the_pin_can_be_removed(): void
    {
        $this->turnOnTwoStep();
        $this->app['auth']->forgetGuards();
        $pair = $this->postJson('/api/v1/auth/login', [
            'identifier' => 'rahim@abos.test', 'password' => self::PASSWORD,
            'code' => $this->nextCode(), 'deviceId' => self::PHONE,
        ])->assertOk()->json();

        $this->check((string) $pair['refreshToken'], '2580')->assertForbidden();

        $this->setPin((string) $pair['accessToken'], '2580')->assertOk();
        $this->phoneApi((string) $pair['accessToken'])->deleteJson(route('api.auth.pin.destroy'))->assertOk();
        $this->assertNull($this->phone()->getAttribute('pin_hash'));
        $this->assertTrue(\App\Models\AuditTrail::query()->where('action', 'app_pin_removed')->where('reason', self::PHONE)->exists(),
            'PIN সরানো অডিটে ওঠেনি');
    }

    public function test_my_devices_shows_which_phone_opens_with_a_pin(): void
    {
        $this->turnOnTwoStep();
        $token = $this->phoneSignIn();
        $this->setPin($token, '2580')->assertOk();

        $this->app['auth']->forgetGuards();
        $this->actingAs($this->user)->get(route('me.devices'))->assertOk()
            ->assertSee(__('auth.devices.kind_phone'))
            ->assertSee(' · '.__('auth.pin.device'));
    }

    public function test_the_strength_rule(): void
    {
        foreach (['2580' => true, '1397' => true, '1111' => false, '0123' => false, '3210' => false, '12a4' => false, '12345' => false] as $pin => $ok) {
            $this->assertSame($ok, AppPin::strong((string) $pin), (string) $pin);
        }
    }
}
