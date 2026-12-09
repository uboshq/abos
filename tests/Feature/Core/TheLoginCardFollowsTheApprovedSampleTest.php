<?php

declare(strict_types=1);

namespace Tests\Feature\Core;

use App\Core\Security\LoginLock;
use App\Core\Security\MfaService;
use App\Core\Security\Totp;
use App\Core\Security\TrustedComputers;
use App\Http\Controllers\Auth\LoginController;
use App\Http\Middleware\RefuseInactiveAccounts;
use App\Models\TrustedComputer;
use App\Models\User;
use App\Notifications\LoginLockedAlert;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Illuminate\Testing\TestResponse;
use Tests\Concerns\WorksInACompany;
use Tests\TestCase;

/**
 * ⭐ নতুন লগইন কার্ড — মালিকের অনুমোদিত নমুনা, ৭ ডিসেম্বর ২০২৬ ("সব পর্দা, ক্রমে"), ধাপ ক।
 *
 * পাঁচটা দাবি, প্রতিটা নমুনার একটা পর্দা:
 *   পর্দা ৫  — ৫ বার ভুল → ১৫ মিনিট তালা, উল্টো-গণনা; অচেনা নামেও হুবহু একই; মালিকের ইমেইলে একটাই সতর্কবার্তা
 *   পর্দা ১২ — পাসওয়ার্ডের পরে কেবল ছয় অঙ্ক, নাম-পাসওয়ার্ড আবার নয়; অপেক্ষা ৫ মিনিটের
 *   পর্দা ১১ — Authenticator দিয়ে ঢোকা, আর "৩০ দিন আর চাইবে না" টিক শুরুতে খালি
 *   বিশ্বস্ত কম্পিউটার — কোড চায় না; পাসওয়ার্ড বদলালে সেই বিশ্বাস শেষ
 */
final class TheLoginCardFollowsTheApprovedSampleTest extends TestCase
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

    private function attempt(string $identifier, string $password, array $extra = []): TestResponse
    {
        return $this->from(route('login'))->post(route('login.store'), [
            'identifier' => $identifier,
            'password' => $password,
            ...$extra,
        ]);
    }

    private function turnOnTwoStep(): string
    {
        $mfa = app(MfaService::class);
        $secret = $mfa->begin($this->user);
        $mfa->confirm($this->user->fresh(), Totp::codeFor($secret));
        $this->user = $this->user->fresh();

        return $secret;
    }

    // ── পর্দা ৫: তালা ──────────────────────────────────────────────────

    public function test_five_wrong_tries_lock_the_name_for_fifteen_minutes(): void
    {
        $this->assertSame(5, LoginLock::TRIES, 'নমুনা: ৫ বার ভুল');
        $this->assertSame(15, LoginLock::MINUTES, 'নমুনা: ১৫ মিনিট');

        for ($i = 0; $i < LoginLock::TRIES - 1; $i++) {
            $this->attempt('rahim@abos.test', 'wrong-'.$i);
        }

        $this->assertNull(app(LoginLock::class)->until('rahim@abos.test'), 'চার ভুলেই তালা পড়ল');

        $this->attempt('rahim@abos.test', 'wrong-last')->assertRedirect(route('login'));

        $until = app(LoginLock::class)->until('rahim@abos.test');
        $this->assertNotNull($until, 'পাঁচ ভুলে তালা পড়েনি');
        $this->assertEqualsWithDelta(15 * 60, now()->diffInSeconds($until), 5);

        // ⛔ তালার মধ্যে ঠিক পাসওয়ার্ডেও নয়
        $this->attempt('rahim@abos.test', self::PASSWORD)->assertSessionHasErrors('identifier');
        $this->assertGuest();

        // ⭐ কার্ড তালার পর্দা দেখায়, উল্টো-গণনাসহ
        $this->get(route('login'))
            ->assertOk()
            ->assertSee(__('auth.card.locked_title', ['minutes' => 15]))
            ->assertSee('signinCountdown(', false)
            ->assertSee(route('password.request'), false);

        // ⓘ ১৫ মিনিট পরে খোলে, আর পর্দাও সাধারণ কার্ডে ফেরে
        $this->travel(16)->minutes();
        $this->get(route('login'))->assertOk()->assertDontSee(__('auth.card.locked_title', ['minutes' => 15]));
        $this->attempt('rahim@abos.test', self::PASSWORD)->assertRedirect(route('dashboard'));
        $this->assertAuthenticatedAs($this->user);
    }

    public function test_an_unknown_name_is_locked_after_the_very_same_count(): void
    {
        for ($i = 0; $i < LoginLock::TRIES - 1; $i++) {
            $this->attempt('nobody@nowhere.test', 'guess-'.$i);
            $this->attempt('rahim@abos.test', 'guess-'.$i);
        }

        // ⛔ চার ভুলে দুটোই খোলা — সংখ্যা দেখে নাম চেনা যায় না (OWASP)
        $this->assertNull(app(LoginLock::class)->until('nobody@nowhere.test'));
        $this->assertNull(app(LoginLock::class)->until('rahim@abos.test'));

        $known = $this->attempt('rahim@abos.test', 'guess-last');
        $knownPage = $this->get(route('login'))->getContent();
        $this->flushSession();

        $unknown = $this->attempt('nobody@nowhere.test', 'guess-last');
        $unknownPage = $this->get(route('login'))->getContent();

        $this->assertNotNull(app(LoginLock::class)->until('nobody@nowhere.test'), 'অচেনা নামে তালা পড়েনি');
        $this->assertNotNull(app(LoginLock::class)->until('rahim@abos.test'));
        $this->assertSame($known->headers->get('Location'), $unknown->headers->get('Location'));

        foreach ([$knownPage, $unknownPage] as $page) {
            $this->assertStringContainsString(e(__('auth.card.locked_title', ['minutes' => 15])), $page);
        }
    }

    public function test_the_owner_of_the_name_gets_one_warning_per_lock_and_a_stranger_gets_none(): void
    {
        Notification::fake();
        config(['mail.default' => 'smtp']);

        for ($i = 0; $i < LoginLock::TRIES + 2; $i++) {
            $this->attempt('rahim@abos.test', 'wrong-'.$i);
            $this->attempt('nobody@nowhere.test', 'wrong-'.$i);
        }

        Notification::assertSentToTimes($this->user, LoginLockedAlert::class, 1);
        Notification::assertCount(1);
    }

    // ── পর্দা ১২: পাসওয়ার্ডের পরে কেবল কোড ───────────────────────────────

    public function test_after_the_password_the_card_asks_only_for_the_six_digits(): void
    {
        $secret = $this->turnOnTwoStep();

        $this->attempt('rahim@abos.test', self::PASSWORD)->assertSessionHasErrors('code');
        $this->assertGuest();

        $page = $this->get(route('login'))->assertOk();
        $page->assertSee(__('auth.card.two_step_title'))
            ->assertSee($this->user->name)
            ->assertSee(route('login.code'), false)
            ->assertDontSee('name="password"', false)
            // ⓘ "কোডটা দিন" প্রথমবার ভুল হিসেবে দেখায় না
            ->assertDontSee(__('auth.code_needed'));

        $this->post(route('login.code'), ['code' => '000000'])->assertSessionHasErrors('code');
        $this->assertGuest();

        $this->post(route('login.code'), ['code' => Totp::codeFor($secret, time() + 30)])
            ->assertRedirect(route('dashboard'));
        $this->assertAuthenticatedAs($this->user);
        $this->assertNull(session(LoginController::PENDING), 'ঢোকার পরেও অপেক্ষা রয়ে গেল');
    }

    public function test_the_waiting_second_step_dies_after_five_minutes(): void
    {
        $secret = $this->turnOnTwoStep();
        $this->attempt('rahim@abos.test', self::PASSWORD);

        $this->travel(LoginController::PENDING_MINUTES + 1)->minutes();

        $this->post(route('login.code'), ['code' => Totp::codeFor($secret)])
            ->assertRedirect(route('login'))
            ->assertSessionHasErrors(['identifier' => __('auth.two_step_expired')]);
        $this->assertGuest();
    }

    public function test_wrong_codes_on_the_second_step_count_towards_the_lock(): void
    {
        $this->turnOnTwoStep();
        $this->attempt('rahim@abos.test', self::PASSWORD);

        for ($i = 0; $i < LoginLock::TRIES; $i++) {
            $this->post(route('login.code'), ['code' => sprintf('%06d', $i)]);
        }

        $this->assertNotNull(app(LoginLock::class)->until('rahim@abos.test'), 'কোড আন্দাজে তালা পড়ল না');
        $this->get(route('login'))->assertSee(__('auth.card.locked_title', ['minutes' => 15]));
    }

    public function test_change_clears_the_waiting_name(): void
    {
        $this->turnOnTwoStep();
        $this->attempt('rahim@abos.test', self::PASSWORD);

        $this->post(route('login.restart'))->assertRedirect(route('login'));

        $this->assertNull(session(LoginController::PENDING));
        $this->get(route('login'))->assertSee('name="password"', false)->assertDontSee(__('auth.card.two_step_title'));
    }

    // ── পর্দা ১১ আর "৩০ দিন" ─────────────────────────────────────────────

    public function test_the_authenticator_way_shows_name_password_and_six_digits_with_trust_unticked(): void
    {
        $html = $this->get(route('login', ['via' => 'authenticator']))->assertOk()->getContent();

        $this->assertStringContainsString(e(__('auth.card.authenticator_title')), $html);
        $this->assertStringContainsString('name="password"', $html);
        $this->assertStringContainsString('autocomplete="one-time-code"', $html);
        $this->assertMatchesRegularExpression('/<input type="checkbox" name="trust" value="1">/', $html, '⛔ "৩০ দিন" টিক শুরুতে খালি থাকার কথা');
    }

    public function test_the_first_card_carries_the_owner_settled_parts(): void
    {
        $html = $this->get(route('login'))->assertOk()->getContent();

        $this->assertStringContainsString('placeholder=" "', $html, 'লেবেল বাক্সের ভেতরে');
        $this->assertStringContainsString(e(__('auth.card.hold_to_show')), $html, 'চোখ');
        $this->assertStringContainsString(e(__('auth.card.keep_open')), $html, 'তালা');
        $this->assertStringContainsString(e(__('auth.card.forgot')), $html);
        $this->assertStringContainsString('<span>'.e(__('auth.card.or')).'</span>', $html, 'ভাগের দাগে কেবল "অথবা"');
        $this->assertStringContainsString('aria-label="'.e(__('auth.card.via_authenticator')).'"', $html);
        $this->assertStringContainsString('title="'.e(__('auth.card.via_authenticator')).'"', $html);
    }

    public function test_a_trusted_computer_is_not_asked_and_a_password_change_ends_the_trust(): void
    {
        $secret = $this->turnOnTwoStep();

        $this->attempt('rahim@abos.test', self::PASSWORD);
        $first = $this->post(route('login.code'), ['code' => Totp::codeFor($secret, time() + 30), 'trust' => '1']);
        $first->assertRedirect(route('dashboard'));

        $token = $first->getCookie(TrustedComputers::COOKIE)?->getValue();
        $this->assertNotEmpty($token, 'বিশ্বাসের কুকি গেল না');
        $row = TrustedComputer::query()->where('user_id', $this->user->id)->sole();
        $this->assertSame(hash('sha256', $token), $row->token_hash, 'ডাটাবেজে কেবল ছাপ থাকার কথা');
        $this->assertEqualsWithDelta(30 * 24 * 3600, now()->diffInSeconds($row->expires_at), 5);

        $this->post(route('logout'));
        $this->flushSession();

        // ⭐ একই কম্পিউটার — কোড ছাড়াই
        $this->withCookie(TrustedComputers::COOKIE, $token);
        $this->attempt('rahim@abos.test', self::PASSWORD)->assertRedirect(route('dashboard'));
        $this->assertAuthenticatedAs($this->user);

        $this->post(route('logout'));
        $this->flushSession();

        // ⛔ পাসওয়ার্ড বদল (রিসেট বা মালিকের হাতে) — বিশ্বাস শেষ
        RefuseInactiveAccounts::revokeStandingAccess($this->user->fresh());
        $this->assertNotNull($row->fresh()->revoked_at);

        $this->withCookie(TrustedComputers::COOKIE, $token);
        $this->attempt('rahim@abos.test', self::PASSWORD)->assertSessionHasErrors('code');
        $this->assertGuest();
    }

    public function test_trust_is_never_given_without_the_tick(): void
    {
        $secret = $this->turnOnTwoStep();

        $this->attempt('rahim@abos.test', self::PASSWORD);
        $this->post(route('login.code'), ['code' => Totp::codeFor($secret, time() + 30)])->assertRedirect(route('dashboard'));

        $this->assertSame(0, TrustedComputer::query()->count());
    }

    public function test_another_persons_trusted_cookie_does_not_skip_my_code(): void
    {
        $other = User::factory()->create(['email' => 'karim@abos.test', 'password' => self::PASSWORD, 'is_active' => true]);
        $this->turnOnTwoStep();
        $mfa = app(MfaService::class);
        $mfa->confirm($other, Totp::codeFor($mfa->begin($other)));

        $token = 'k'.str_repeat('x', 39);
        TrustedComputer::query()->create([
            'user_id' => $other->id, 'token_hash' => hash('sha256', $token), 'label' => 'Chrome · Windows',
            'expires_at' => now()->addDays(30),
        ]);

        $this->withCookie(TrustedComputers::COOKIE, $token);
        $this->attempt('rahim@abos.test', self::PASSWORD)->assertSessionHasErrors('code');
        $this->assertGuest();
    }
}
