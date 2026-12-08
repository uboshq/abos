<?php

declare(strict_types=1);

namespace Tests\Feature\Core;

use App\Core\Security\IdleClock;
use App\Core\Support\CompanyContext;
use App\Models\Setting;
use App\Core\Security\LastSignIn;
use App\Core\Services\SettingsService;
use App\Core\Services\WebInsideApp;
use App\Models\LoginAttempt;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\WorksInACompany;
use Tests\TestCase;

/**
 * ⭐ অনেকক্ষণ কিছু না করলে বেরিয়ে যাওয়া — মালিকের অনুমোদিত লগইনের নমুনা, ৭ ডিসেম্বর ২০২৬, পর্দা ২৬; ধাপ ঘ।
 *
 * ⚠️ আগে `system.auto_logout_minutes` (১৫) কেবল নিয়ন্ত্রণ-প্যানেলে বসত — কোথাও মানা হত না ([[IdleClock]])।
 *
 *   কোম্পানির নীতির মিনিট কিছু না করলে → বেরিয়ে যান; কার্ড বলে কে, কত মিনিট; আবার ঢুকলে সেই পাতাতেই
 *   পেছনের জিজ্ঞাসা (রিয়েল-টাইম) কাজ নয় — আর মেয়াদ পেরোলে তারা পায় ৪০১, লগইনের পাতা নয়
 *   পাতার ভিতরের কাজ ("আছি", `idle.alive`) ঘড়ি নতুন করে
 *   অ্যাপের ভিতরের ওয়েব-জানালা বাদ · লগইনের দরজা না পেরোনো সেশন (পরীক্ষার actingAs) বাদ
 *
 * ⓘ ৮ ডিসেম্বর ২০২৬ থেকে মিনিট প্রত্যেকের নিজের, কোম্পানির সর্বোচ্চ পর্যন্ত, আর "০ = কখনো নয়" আর নেই (NIST/OWASP) —
 *   এখানের মানুষ আগেই ৩০ বেছে রেখেছেন; বাছাই, ছাদ আর ১২ ঘণ্টা [[EachPersonChoosesWhenIdleSignsThemOutTest]]-এ।
 */
final class AnIdleSessionSignsItselfOutTest extends TestCase
{
    use WorksInACompany;
    use RefreshDatabase;

    private const PASSWORD = 'Right-pass-2026';

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();
        // ⓘ আগের পরীক্ষার কোম্পানি (স্থির চলক) এখানে নয় — মানুষটার নিজের কোম্পানি নিচে ([[WorksInACompany]])
        CompanyContext::clear();

        $this->user = User::factory()->create([
            'name' => 'রহিম',
            'email' => 'rahim@abos.test',
            'password' => self::PASSWORD,
            'is_active' => true,
            // ⓘ আগেই বেছে রাখা — নইলে প্রথম পাতায় বাছাইয়ের কার্ড আসে ([[AsksForIdleMinutesOnce]])
            'idle_minutes' => IdleClock::DEFAULT_MINUTES,
        ]);
        $this->putInACompany($this->user);
    }

    public function test_the_policy_minutes_without_work_sign_out_and_the_next_sign_in_returns_to_the_same_page(): void
    {
        $this->signIn();

        $this->travel(IdleClock::DEFAULT_MINUTES + 1)->minutes();

        $page = route('me.devices');
        $this->get($page)->assertRedirect(route('login'));
        $this->assertGuest();

        // ⭐ কার্ড — কে, আর কত মিনিট (পর্দা ২৬); নাম আবার টাইপ করতে হয় না
        $this->get(route('login'))
            ->assertOk()
            ->assertSee(__('auth.card.idle_title'))
            ->assertSee(trans_choice('auth.card.idle_lead', IdleClock::DEFAULT_MINUTES, ['minutes' => IdleClock::DEFAULT_MINUTES]))
            ->assertSee('রহিম')
            ->assertSee('value="rahim@abos.test"', false);

        $this->post(route('login.store'), ['identifier' => 'rahim@abos.test', 'password' => self::PASSWORD])
            ->assertRedirect($page);
        $this->assertAuthenticatedAs($this->user);

        // ⓘ নতুন ঢোকা — কার্ডের চিহ্ন মুছে গেছে, ঘড়ি নতুন
        $this->assertNull(session(IdleClock::AFTER));
        $this->get($page)->assertOk();
    }

    public function test_page_work_keeps_the_session_alive(): void
    {
        $this->signIn();

        foreach (range(1, 4) as $step) {
            $this->travel(IdleClock::DEFAULT_MINUTES - 2)->minutes();
            $this->get(route('me.devices'))->assertOk();
        }

        $this->assertAuthenticatedAs($this->user);
    }

    public function test_background_questions_are_not_work_and_get_401_once_the_time_is_up(): void
    {
        $this->signIn();

        $this->travel(IdleClock::DEFAULT_MINUTES - 5)->minutes();
        $this->withHeaders(['Sec-Fetch-Mode' => 'cors'])->get(route('me.devices'))->assertOk();

        // ⓘ পেছনের জিজ্ঞাসা ঘড়ি নতুন করেনি — প্রথম ঢোকা থেকেই গোনা
        $this->travel(6)->minutes();
        $this->withHeaders(['Sec-Fetch-Mode' => 'cors'])->get(route('me.devices'))
            ->assertStatus(401)
            ->assertJson(['redirect' => route('login')]);
        $this->assertGuest();

        // ⓘ পেছনের জিজ্ঞাসার ঠিকানা "যেখানে ছিলেন" নয়
        $this->assertNull(session('url.intended'));
    }

    public function test_still_here_from_inside_the_page_restarts_the_clock(): void
    {
        $this->signIn();

        $this->travel(IdleClock::DEFAULT_MINUTES - 2)->minutes();
        $this->withHeaders(['Sec-Fetch-Mode' => 'cors'])->post(route('idle.alive'))->assertNoContent();

        $this->travel(IdleClock::DEFAULT_MINUTES - 2)->minutes();
        $this->get(route('me.devices'))->assertOk();
        $this->assertAuthenticatedAs($this->user);
    }

    public function test_still_here_after_the_time_is_up_is_refused(): void
    {
        $this->signIn();

        $this->travel(IdleClock::DEFAULT_MINUTES + 1)->minutes();
        $this->withHeaders(['Sec-Fetch-Mode' => 'cors'])->postJson(route('idle.alive'))->assertStatus(401);
        $this->assertGuest();
    }

    /** ⛔ পুরনো "০ = কখনো নয়" মানদণ্ডে চলে না (NIST SP 800-63B AAL2) — খাতায় ০ থাকলেও শুরুর ৩০ */
    public function test_an_old_policy_of_zero_is_the_standard_thirty_not_never(): void
    {
        $this->oldRow('0');
        $this->assertSame(IdleClock::DEFAULT_MINUTES, app(IdleClock::class)->companyMax());

        $this->signIn();
        $this->get(route('me.profile'))->assertOk()->assertSee('data-minutes="'.IdleClock::DEFAULT_MINUTES.'"', false);

        $this->travel(IdleClock::DEFAULT_MINUTES + 1)->minutes();
        $this->get(route('me.devices'))->assertRedirect(route('login'));
        $this->assertGuest();
    }

    /**
     * ⛔ সমন্বয়ক, ৮ ডিসেম্বর ২০২৬: মিনিট মালিক ঠিক করবেন — শুরুর মান আমরা বদলাইনি, আর বদলানো যায় নিয়ন্ত্রণ-প্যানেল থেকে,
     * কোনো ডিপ্লয় ছাড়া (সেটিং খাতার সারি, কোড নয়)।
     */
    public function test_the_minutes_are_changed_from_the_control_panel_without_a_deploy(): void
    {
        $key = 'system.auto_logout_minutes';
        $settings = app(SettingsService::class);

        // ⓘ শুরুর মান নিয়ন্ত্রণ-প্যানেলের সংজ্ঞারটাই — ৩০ (মালিক, ৮ ডিসেম্বর ২০২৬; আগে ১৫)
        $this->assertSame(IdleClock::DEFAULT_MINUTES, (int) $settings->definitions()[$key]['default']);
        $this->assertSame(30, IdleClock::DEFAULT_MINUTES);

        $this->seed(\Database\Seeders\DemoSeeder::class);
        $company = \App\Models\Company::query()->where('code', 'TDEPOT')->firstOrFail();
        \App\Core\Support\CompanyContext::set($company->id, $company->defaultBranch()?->id);
        $this->actingAs(User::query()->where('email', 'owner@abos.test')->firstOrFail());

        $this->put(route('system_admin.control-panel.update'), ['scope' => [$key], 'settings' => [$key => '10']])->assertRedirect();
        $this->assertSame(10, app(IdleClock::class)->companyMax());

        // ⛔ তালিকার বাইরের (০ = কখনো নয়, ৯০) বসে না — যা ছিল তাই থাকে
        foreach (['0', '90'] as $outside) {
            $this->put(route('system_admin.control-panel.update'), ['scope' => [$key], 'settings' => [$key => $outside]])->assertRedirect();
            $this->assertSame(10, app(IdleClock::class)->companyMax());
        }
    }

    public function test_the_company_policy_sets_the_minutes(): void
    {
        app(SettingsService::class)->set('system.auto_logout_minutes', 5);
        $this->signIn();

        $this->travel(6)->minutes();
        $this->get(route('me.devices'))->assertRedirect(route('login'));
        $this->get(route('login'))->assertSee(trans_choice('auth.card.idle_lead', 5, ['minutes' => 5]));
    }

    public function test_the_window_inside_the_phone_app_has_its_own_lock(): void
    {
        $this->signIn();
        session([WebInsideApp::SESSION => true]);

        $this->travel(2)->hours();
        $this->get(route('me.devices'))->assertOk();
        $this->assertAuthenticatedAs($this->user);
    }

    public function test_a_session_that_never_came_through_a_door_has_no_clock(): void
    {
        $this->actingAs($this->user);

        $this->travel(2)->hours();
        $this->get(route('me.devices'))->assertOk();
        $this->assertAuthenticatedAs($this->user);
    }

    public function test_the_page_carries_the_policy_only_while_the_clock_runs(): void
    {
        $this->actingAs($this->user)->get(route('me.profile'))->assertDontSee('name="abos-idle"', false);

        auth()->logout();
        $this->flushSession();
        $this->signIn();

        $this->get(route('me.profile'))
            ->assertSee('name="abos-idle"', false)
            ->assertSee('data-minutes="'.IdleClock::DEFAULT_MINUTES.'"', false)
            ->assertSee(route('idle.alive'), false);
    }

    public function test_change_on_the_idle_card_gives_the_usual_card(): void
    {
        $this->signIn();
        $this->travel(IdleClock::DEFAULT_MINUTES + 1)->minutes();
        $this->get(route('me.devices'));

        $this->post(route('login.restart'))->assertRedirect(route('login'));
        $this->get(route('login'))->assertOk()->assertDontSee(__('auth.card.idle_title'));
    }

    public function test_a_wrong_password_on_the_idle_card_stays_on_it(): void
    {
        $this->signIn();
        $this->travel(IdleClock::DEFAULT_MINUTES + 1)->minutes();
        $this->get(route('me.devices'));

        $this->from(route('login'))
            ->post(route('login.store'), ['identifier' => 'rahim@abos.test', 'password' => 'wrong-one'])
            ->assertRedirect(route('login'));
        $this->get(route('login'))->assertSee(__('auth.card.idle_title'))->assertSee(__('auth.failed'));
    }

    /** ⭐ শেষ প্রবেশের লাইন — খাতার আগের সফল সারি থেকে (নমুনা, পর্দা ১৯) */
    public function test_the_last_sign_in_line_reads_the_journal(): void
    {
        $lines = app(LastSignIn::class);
        $this->assertNull($lines->lineFor($this->user));

        LoginAttempt::query()->create([
            'user_id' => $this->user->id, 'identifier' => 'rahim@abos.test', 'succeeded' => false, 'reason' => LoginAttempt::WRONG_PASSWORD,
            'user_agent' => 'Mozilla/5.0 (iPhone; CPU iPhone OS 18_0 like Mac OS X) Safari/604.1',
        ]);
        $this->assertNull($lines->lineFor($this->user), 'a failed try is not a sign-in');

        LoginAttempt::query()->create([
            'user_id' => $this->user->id, 'identifier' => 'rahim@abos.test', 'succeeded' => true,
            'user_agent' => 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/131.0 Safari/537.36',
            'place' => 'ময়মনসিংহ',
        ]);

        $line = (string) $lines->lineFor($this->user);
        $this->assertStringStartsWith(__('auth.card.last_today', ['time' => '']), $line.' ');
        $this->assertStringContainsString('Chrome · Windows · ময়মনসিংহ', $line);
    }

    private function signIn(): void
    {
        $this->post(route('login.store'), ['identifier' => 'rahim@abos.test', 'password' => self::PASSWORD])->assertRedirect();
        $this->assertAuthenticatedAs($this->user);
    }

    /**
     * ⓘ পুরনো খাতার মান (০ = "কখনো নয়", ২০, ৫০০, ২) — আজকের লেখার দরজা তালিকার বাইরের মান নেয় না
     * ([[SettingsService::set()]]), তাই সারিটা সরাসরি; পড়ার দিক ([[IdleClock::companyMax()]]) এগুলোও সামলায় কি না দেখা।
     */
    private function oldRow(string $value): void
    {
        $definition = app(SettingsService::class)->definitions()['system.auto_logout_minutes'];
        Setting::query()->updateOrCreate(
            ['company_id' => CompanyContext::id(), 'key' => 'system.auto_logout_minutes'],
            ['module' => $definition['module'], 'group' => $definition['group'], 'type' => $definition['type'], 'value' => $value],
        );
        app(SettingsService::class)->flush();
    }
}
