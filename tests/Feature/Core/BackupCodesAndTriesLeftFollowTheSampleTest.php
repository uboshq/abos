<?php

declare(strict_types=1);

namespace Tests\Feature\Core;

use App\Core\Security\LoginLock;
use App\Core\Security\MfaService;
use App\Core\Security\Totp;
use App\Http\Controllers\Auth\LoginController;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use Tests\Concerns\WorksInACompany;
use Tests\TestCase;

/**
 * ⭐ নতুন লগইন কার্ড, ধাপ খ — মালিকের অনুমোদিত নমুনা, ৭ ডিসেম্বর ২০২৬ ("সব পর্দা, ক্রমে")।
 *
 *   পর্দা ৪  — "আর N বার চেষ্টা করা যাবে"; অচেনা নামেও হুবহু একই সংখ্যা (OWASP)
 *   পর্দা ৯  — দুই ধাপ বসানো লগইনের কার্ডে: QR, হাতে লেখার চাবি, ছয় ঘর
 *   পর্দা ১০ — আটটা ব্যাকআপ কোড একবারই দেখা যায়
 *   পর্দা ১৩ — ব্যাকআপ কোডে ঢোকা: একবারই চলে, কতগুলো বাকি বলে, ভুল কোড তালার দিকে গোনে
 */
final class BackupCodesAndTriesLeftFollowTheSampleTest extends TestCase
{
    use WorksInACompany;
    use RefreshDatabase;

    private const PASSWORD = 'Right-pass-2026';

    private User $user;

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
    }

    private function attempt(string $identifier, string $password): TestResponse
    {
        return $this->from(route('login'))->post(route('login.store'), [
            'identifier' => $identifier,
            'password' => $password,
        ]);
    }

    /** @return list<string> আটটা কোড, সাদা অবস্থায় — কেবল চালুর মুহূর্তেই পাওয়া যায় */
    private function turnOnTwoStep(): array
    {
        $mfa = app(MfaService::class);
        $secret = $mfa->begin($this->user);
        $codes = $mfa->confirm($this->user->fresh(), Totp::codeFor($secret));
        $this->user = $this->user->fresh();

        $this->assertIsArray($codes);

        return $codes;
    }

    private function left(int $count): string
    {
        return trans_choice('auth.card.tries_left', $count, ['count' => $count]);
    }

    // ── পর্দা ৪: আর কয়বার ────────────────────────────────────────────

    public function test_a_wrong_password_says_how_many_tries_are_left(): void
    {
        $this->attempt('rahim@abos.test', 'wrong-1')
            ->assertSessionHasErrors(['identifier' => __('auth.failed').' '.$this->left(LoginLock::TRIES - 1)]);

        $this->attempt('rahim@abos.test', 'wrong-2')
            ->assertSessionHasErrors(['identifier' => __('auth.failed').' '.$this->left(LoginLock::TRIES - 2)]);

        $this->assertSame(LoginLock::TRIES - 2, app(LoginLock::class)->remaining('rahim@abos.test'));
    }

    public function test_an_unknown_name_gets_the_very_same_count(): void
    {
        $known = $this->attempt('rahim@abos.test', 'wrong');
        $this->flushSession();
        $unknown = $this->attempt('nobody-at-all@abos.test', 'wrong');

        $expected = __('auth.failed').' '.$this->left(LoginLock::TRIES - 1);

        $known->assertSessionHasErrors(['identifier' => $expected]);
        $unknown->assertSessionHasErrors(['identifier' => $expected]);
    }

    public function test_the_last_try_says_once_and_the_next_one_locks(): void
    {
        for ($i = 0; $i < LoginLock::TRIES - 1; $i++) {
            $this->attempt('rahim@abos.test', 'wrong-'.$i);
        }

        $this->assertSame(1, app(LoginLock::class)->remaining('rahim@abos.test'));

        $this->attempt('rahim@abos.test', 'wrong-last');

        $this->assertSame(0, app(LoginLock::class)->remaining('rahim@abos.test'), '⛔ তালার মধ্যে "আর কয়বার" শূন্য নয়');
        $this->get(route('login'))->assertSee(__('auth.card.locked_title', ['minutes' => LoginLock::MINUTES]));
    }

    public function test_a_success_starts_the_count_again(): void
    {
        $this->attempt('rahim@abos.test', 'wrong');
        $this->attempt('rahim@abos.test', self::PASSWORD);

        $this->assertSame(LoginLock::TRIES, app(LoginLock::class)->remaining('rahim@abos.test'));
    }

    public function test_a_wrong_code_also_says_how_many_tries_are_left(): void
    {
        $this->turnOnTwoStep();

        $this->attempt('rahim@abos.test', self::PASSWORD);
        $this->post(route('login.code'), ['code' => '000000'])
            ->assertSessionHasErrors(['code' => __('auth.code_wrong').' '.$this->left(LoginLock::TRIES - 1)]);
    }

    // ── পর্দা ৯–১০: বসানো আর আটটা কোড ─────────────────────────────────

    public function test_setting_up_happens_on_the_login_card(): void
    {
        $this->actingAs($this->user)->get(route('mfa'))->assertOk()
            ->assertSee(__('auth.card.setup_title'))
            ->assertSee(__('auth.mfa_why'))
            ->assertSee('data-sig-card', false);

        $this->actingAs($this->user)->post(route('mfa.begin'));
        $secret = (string) $this->user->fresh()->mfa_secret;

        $this->actingAs($this->user->fresh())->get(route('mfa'))->assertOk()
            ->assertSee(__('auth.card.setup_lead'))
            ->assertSee(Totp::readable($secret))
            ->assertSee('autocomplete="one-time-code"', false);
    }

    public function test_the_eight_codes_show_once_and_never_again(): void
    {
        $this->actingAs($this->user)->post(route('mfa.begin'));
        $secret = (string) $this->user->fresh()->mfa_secret;

        $this->actingAs($this->user->fresh())
            ->from(route('mfa'))
            ->post(route('mfa.confirm'), ['code' => Totp::codeFor($secret)])
            ->assertRedirect(route('mfa'));

        $codes = session('recovery_codes');
        $this->assertCount(MfaService::RECOVERY_CODES, $codes);

        $page = $this->actingAs($this->user->fresh())->get(route('mfa'))->assertOk()
            ->assertSee(__('auth.card.codes_title'))
            ->assertSee(__('auth.card.codes_saved'));

        foreach ($codes as $code) {
            $page->assertSee($code);
        }

        // ⛔ দ্বিতীয়বার খুললে কোডগুলো আর নেই — অ্যাপের ভিতরের "চালু আছে" পাতা
        $again = $this->actingAs($this->user->fresh())->get(route('mfa'))->assertOk()
            ->assertSee(__('auth.mfa_is_on'))
            ->assertDontSee(__('auth.card.codes_title'));

        foreach ($codes as $code) {
            $again->assertDontSee($code);
        }
    }

    // ── পর্দা ১৩: ব্যাকআপ কোডে ঢোকা ────────────────────────────────────

    public function test_a_backup_code_lets_you_in_once_and_says_what_is_left(): void
    {
        $codes = $this->turnOnTwoStep();

        $this->attempt('rahim@abos.test', self::PASSWORD);
        $this->get(route('login', ['backup' => 1]))->assertOk()
            ->assertSee(__('auth.card.backup_title'))
            ->assertSee(trans_choice('auth.card.backup_after', 7, ['count' => 7]));

        // ⓘ কাগজ দেখে ছোট হাতে লিখলেও মেলে
        $this->post(route('login.code'), ['code' => strtolower($codes[0]), 'backup' => 1])->assertRedirect(route('dashboard'));
        $this->assertAuthenticatedAs($this->user);
        $this->assertSame(7, app(MfaService::class)->recoveryCodesLeft($this->user->fresh()));

        // ⛔ একই কোড দ্বিতীয়বার নয় — আর কার্ড ব্যাকআপের ঘরেই ফেরে
        $this->post(route('logout'));
        $this->attempt('rahim@abos.test', self::PASSWORD);
        $this->post(route('login.code'), ['code' => $codes[0], 'backup' => 1])->assertSessionHasErrors('code');
        $this->assertGuest();
        $this->assertTrue((bool) session(LoginController::BACKUP));
        $this->get(route('login'))->assertSee(__('auth.card.backup_title'));
    }

    public function test_a_wrong_backup_code_counts_toward_the_lock(): void
    {
        $this->turnOnTwoStep();
        $this->attempt('rahim@abos.test', self::PASSWORD);

        $this->post(route('login.code'), ['code' => 'WRONG-CODE1', 'backup' => 1])
            ->assertSessionHasErrors(['code' => __('auth.code_wrong').' '.$this->left(LoginLock::TRIES - 1)]);

        $this->assertSame(LoginLock::TRIES - 1, app(LoginLock::class)->remaining('rahim@abos.test'));
    }

    public function test_with_no_codes_left_the_card_says_whom_to_ask(): void
    {
        $this->turnOnTwoStep();
        $this->user->forceFill(['mfa_recovery_codes' => []])->save();

        $this->attempt('rahim@abos.test', self::PASSWORD);
        $this->get(route('login', ['backup' => 1]))->assertOk()
            ->assertSee(__('auth.card.backup_none'))
            // ⓘ কোডের ঘরটাই নেই — লেবেলের শব্দ শিরোনামেও আছে ("ব্যাকআপ কোড দিন"), তাই ঘরের লেবেল ধরে দেখা
            ->assertDontSee('<label for="code">'.__('auth.card.backup_label').'</label>', false);
    }

    public function test_the_backup_way_needs_the_password_first(): void
    {
        // ⛔ অপেক্ষায় কেউ নেই — ?backup=1 সাধারণ কার্ডই দেখায়, কোনো নাম বা কোডের সংখ্যা নয়
        $this->get(route('login', ['backup' => 1]))->assertOk()
            ->assertDontSee(__('auth.card.backup_title'))
            ->assertSee(__('auth.card.identifier'));
    }
}
