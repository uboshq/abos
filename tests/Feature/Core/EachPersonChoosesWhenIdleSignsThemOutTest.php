<?php

declare(strict_types=1);

namespace Tests\Feature\Core;

use App\Core\Security\IdleClock;
use App\Core\Services\SettingsService;
use App\Core\Services\WebInsideApp;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * ⭐ "কতক্ষণ কিছু না করলে বেরিয়ে যাবেন?" — প্রত্যেকে নিজে বাছেন (মালিক, ৮ ডিসেম্বর ২০২৬; NIST SP 800-63B AAL2, OWASP ASVS V3)।
 *
 *   লগইনের পরে একবার জিজ্ঞাসা → বাছলে যেখানে যাচ্ছিলেন সেখানে, আর কখনো নয়
 *   বাছাই ৫/১০/১৫/৩০/৬০, না বাছলে ৩০ · ⛔ কোম্পানির সর্বোচ্চের বেশি কখনো নয় (বাছাইয়ে নেই, আগের বাছাইও কাটা পড়ে)
 *   সার্ভার নিজের মিনিটে বের করে · প্রোফাইলে বদলানো · কাজ চললেও ঢোকার ১২ ঘণ্টা পরে আবার পরিচয়
 *   পাতায় ৬০ সেকেন্ড আগের সতর্কতার খোলস ([[x-shell.idle-warn]])
 */
final class EachPersonChoosesWhenIdleSignsThemOutTest extends TestCase
{
    use RefreshDatabase;

    private const PASSWORD = 'Right-pass-2026';

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();

        $this->user = User::factory()->create([
            'name' => 'রহিম',
            'email' => 'rahim@abos.test',
            'password' => self::PASSWORD,
            'is_active' => true,
        ]);
    }

    public function test_the_first_sign_in_asks_once_then_goes_where_they_were_going(): void
    {
        $this->assertNull($this->user->idle_minutes);
        $this->signIn();

        $page = route('me.devices');
        $this->get($page)->assertRedirect(route('me.idle'));

        $this->get(route('me.idle'))
            ->assertOk()
            ->assertSee(__('auth.idle.choose_title'))
            ->assertSee('name="minutes" value="5"', false)
            ->assertSee('name="minutes" value="60"', false)
            // ⓘ শুরুতে বাছা প্রস্তাবিত ৩০
            ->assertSee('value="30" required checked', false)
            ->assertSee(__('auth.idle.company_max', ['n' => 30]));

        $this->post(route('me.idle'), ['minutes' => 15])->assertRedirect($page);
        $this->assertSame(15, $this->user->fresh()->idle_minutes);

        $this->get($page)->assertOk();

        // ⓘ পরের লগইনে আর জিজ্ঞাসা নেই
        $this->post(route('logout'));
        $this->flushSession();
        $this->signIn();
        $this->get($page)->assertOk();
    }

    public function test_only_page_opens_after_a_door_are_asked(): void
    {
        // ⓘ লগইনের দরজা না পেরোনো সেশন (ঘড়ি নেই) — জিজ্ঞাসা নেই
        $this->actingAs($this->user)->get(route('me.devices'))->assertOk();

        auth()->logout();
        $this->flushSession();
        $this->signIn();

        // ⓘ পেছনের জিজ্ঞাসা আর বের হওয়া ছোঁয় না
        $this->getJson(route('me.devices'))->assertOk();
        $this->withHeaders(['Sec-Fetch-Mode' => 'cors'])->get(route('me.devices'))->assertOk();

        // ⓘ অ্যাপের ভিতরের ওয়েব-জানালা — ফোনের নিজের তালা
        session([WebInsideApp::SESSION => true]);
        $this->get(route('me.devices'))->assertOk();
        $this->assertNull($this->user->fresh()->idle_minutes);
    }

    public function test_the_server_signs_out_after_the_persons_own_minutes(): void
    {
        $this->user->forceFill(['idle_minutes' => 5])->save();
        $this->signIn();

        $this->travel(4)->minutes();
        $this->get(route('me.devices'))->assertOk();

        $this->travel(6)->minutes();
        $this->get(route('me.devices'))->assertRedirect(route('login'));
        $this->assertGuest();
        $this->get(route('login'))->assertSee(trans_choice('auth.card.idle_lead', 5, ['minutes' => 5]));
    }

    public function test_the_company_maximum_clamps_the_choice(): void
    {
        $settings = app(SettingsService::class);
        $clock = app(IdleClock::class);

        $settings->set('system.auto_logout_minutes', 10);
        $this->assertSame([5, 10], $clock->choices());

        // ⛔ আগে ৬০ বেছেছিলেন — সর্বোচ্চ ১০ হলে ১০
        $this->user->forceFill(['idle_minutes' => 60])->save();
        $this->assertSame(10, $clock->minutesFor($this->user));
        $this->assertSame(5, $clock->minutesFor($this->user->forceFill(['idle_minutes' => 5])));
        $this->user->forceFill(['idle_minutes' => 60])->save();

        $this->signIn();
        $this->get(route('me.profile'))->assertOk()->assertSee('data-minutes="10"', false);

        // ⛔ সর্বোচ্চের বেশি বাছা যায় না — হাতে বানানো জমাতেও
        $this->from(route('me.profile'))->post(route('me.idle'), ['minutes' => 30, 'from' => 'profile'])
            ->assertRedirect(route('me.profile'))
            ->assertSessionHasErrors('minutes');
        $this->assertSame(60, $this->user->fresh()->idle_minutes);

        $this->travel(11)->minutes();
        $this->get(route('me.devices'))->assertRedirect(route('login'));
        $this->assertGuest();
    }

    public function test_a_company_maximum_between_the_choices_is_offered_too(): void
    {
        $settings = app(SettingsService::class);
        $clock = app(IdleClock::class);

        $settings->set('system.auto_logout_minutes', 20);
        $this->assertSame([5, 10, 15, 20], $clock->choices());
        // ⓘ না বাছলে ৩০ — কিন্তু সর্বোচ্চ ২০
        $this->assertSame(20, $clock->minutesFor($this->user));

        $settings->set('system.auto_logout_minutes', 500);
        $this->assertSame(IdleClock::MAX_MINUTES, $clock->companyMax());
        $settings->set('system.auto_logout_minutes', 2);
        $this->assertSame(IdleClock::MIN_MINUTES, $clock->companyMax());
    }

    public function test_the_profile_changes_the_minutes(): void
    {
        $this->user->forceFill(['idle_minutes' => 30])->save();
        $this->signIn();

        $this->get(route('me.profile'))
            ->assertOk()
            ->assertSee(__('auth.idle.profile_title'))
            ->assertSee(__('auth.idle.recommended', ['n' => 30]));

        $this->from(route('me.profile'))->post(route('me.idle'), ['minutes' => 10, 'from' => 'profile'])
            ->assertRedirect(route('me.profile'));
        $this->assertSame(10, $this->user->fresh()->idle_minutes);

        $this->get(route('me.profile'))
            ->assertSee(__('auth.idle.saved', ['n' => 10]))
            ->assertSee('data-minutes="10"', false);

        // ⛔ তালিকার বাইরে নয়
        $this->from(route('me.profile'))->post(route('me.idle'), ['minutes' => 7, 'from' => 'profile'])
            ->assertSessionHasErrors('minutes');
        $this->assertSame(10, $this->user->fresh()->idle_minutes);
    }

    public function test_twelve_hours_after_signing_in_they_sign_in_again_even_while_working(): void
    {
        $this->user->forceFill(['idle_minutes' => 60])->save();
        $this->signIn();

        foreach (range(1, 14) as $step) {
            $this->travel(50)->minutes();
            $this->get(route('me.devices'))->assertOk();
        }

        $this->travel(50)->minutes();
        $this->get(route('me.devices'))->assertRedirect(route('login'));
        $this->assertGuest();
        $this->get(route('login'))->assertSee(__('auth.card.idle_capped_lead', ['hours' => IdleClock::ABSOLUTE_HOURS]));
    }

    public function test_the_page_carries_the_sixty_second_warning(): void
    {
        $this->user->forceFill(['idle_minutes' => 15])->save();
        $this->signIn();

        $this->get(route('me.profile'))
            ->assertOk()
            ->assertSee('id="abos-idle-warn"', false)
            ->assertSee('role="alertdialog"', false)
            ->assertSee('data-template="'.e(__('auth.idle.warn_lead')).'"', false)
            ->assertSee(__('auth.idle.warn_stay'))
            ->assertSee(__('auth.idle.warn_leave'))
            ->assertSee('data-minutes="15"', false);

        // ⓘ ঘড়ি না চললে সতর্কতাও নেই
        $this->post(route('logout'));
        $this->flushSession();
        $this->actingAs($this->user)->get(route('me.profile'))->assertDontSee('id="abos-idle-warn"', false);
    }

    private function signIn(): void
    {
        $this->post(route('login.store'), ['identifier' => 'rahim@abos.test', 'password' => self::PASSWORD])->assertRedirect();
        $this->assertAuthenticatedAs($this->user);
    }
}
