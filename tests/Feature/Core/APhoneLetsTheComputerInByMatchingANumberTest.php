<?php

declare(strict_types=1);

namespace Tests\Feature\Core;

use App\Core\Security\LoginWays;
use App\Core\Security\QrSignIn;
use App\Core\Services\SettingsService;
use App\Core\Support\CompanyContext;
use App\Models\Company;
use App\Models\User;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * ⭐ ফোনে QR দিয়ে কম্পিউটারে ঢোকা — মালিকের অনুমোদিত লগইনের নমুনা, ৭ ডিসেম্বর ২০২৬, পর্দা ২১–২২ (ধাপ চ; [[QrSignIn]])।
 *
 *   কম্পিউটার  — QR (৬০ সেকেন্ড), "কী হলো?", স্ক্যানের পরে সংখ্যা, অনুমোদিত হলে একবারই ঢোকা
 *   ফোন        — ব্রাউজার · কোম্পানি · তিনটা সংখ্যা; ঠিক সংখ্যা = অনুমোদন, ভুল সংখ্যা = বাতিল, "না, আমি নই" = বাতিল
 *   নীতি       — কোম্পানি বন্ধ রাখলে ফোনে না; অন্য কেউ স্ক্যান করা কোড নিতে পারেন না; পুরনো কোড মরা
 *
 * ⓘ দুই যন্ত্র = দুই সেশন: পরীক্ষার ক্লায়েন্টে একটাই সেশন, তাই প্রতিবার সেশন মুছে নতুন করে বসানো — কম্পিউটারের সেশনে কেবল
 * তার নিজের চাবির হ্যাশ, ফোনের সেশনে কেবল ঢোকা মানুষটা।
 */
final class APhoneLetsTheComputerInByMatchingANumberTest extends TestCase
{
    use RefreshDatabase;

    private const CHROME_WINDOWS = 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/131.0.0.0 Safari/537.36';

    private Company $company;

    private User $owner;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(DemoSeeder::class);
        $this->company = Company::query()->where('code', 'TDEPOT')->firstOrFail();
        $this->owner = User::query()->where('email', 'owner@abos.test')->firstOrFail();
        $this->owner->forceFill(['current_company_id' => $this->company->id])->save();
        $this->withHeader('User-Agent', self::CHROME_WINDOWS);
    }

    public function test_the_computer_gets_a_qr_that_only_its_own_session_can_follow(): void
    {
        [$token, $hash] = $this->startOnComputer();

        $this->assertMatchesRegularExpression('/^'.QrSignIn::TOKEN_PATTERN.'$/', $token);
        // ⛔ চাবি নিজে কোথাও জমা নয় — সেশনে আর ক্যাশে কেবল হ্যাশ
        $this->assertSame(hash('sha256', $token), $hash);
        $this->getJson(route('login.qr.status'))->assertOk()->assertExactJson(['state' => 'waiting']);

        // ⓘ অন্য কম্পিউটার (অন্য সেশন) — কিছুই জানে না
        $this->flushSession();
        $this->getJson(route('login.qr.status'))->assertOk()->assertExactJson(['state' => 'expired']);
        $this->postJson(route('login.qr.finish'))->assertStatus(422);
        $this->assertGuest();
    }

    public function test_the_phone_sees_browser_company_and_three_numbers_and_the_computer_then_shows_the_number(): void
    {
        [$token, $hash] = $this->startOnComputer();

        $this->onPhone($this->owner);
        $page = $this->get(route('qr.open', ['token' => $token]))->assertOk();
        $page->assertSee(__('auth.card.qr_phone_title'))
            ->assertSee('Chrome · Windows')
            ->assertSee($this->company->name_bn)
            ->assertSee(route('qr.approve', ['token' => $token]), false);
        $this->assertSame(3, substr_count($page->getContent(), 'type="radio" name="number"'));

        $this->onComputer($hash);
        $number = $this->getJson(route('login.qr.status'))->assertOk()->assertJsonPath('state', 'scanned')->json('number');
        $this->assertIsInt($number);
        $this->assertGreaterThanOrEqual(10, $number);
        $this->assertStringContainsString('value="'.$number.'"', $page->getContent(), 'আসল সংখ্যাটা তিনটার একটা');
    }

    public function test_the_right_number_lets_the_computer_in_once_in_the_phones_company(): void
    {
        [$token, $hash] = $this->startOnComputer();
        $number = $this->scan($token, $hash);

        $this->onPhone($this->owner);
        $this->post(route('qr.approve', ['token' => $token]), ['number' => $number])
            ->assertRedirect(route('qr.open', ['token' => $token]));
        $this->get(route('qr.open', ['token' => $token]))->assertOk()->assertSee(__('auth.card.qr_done_title'));
        $this->assertDatabaseHas('audit_trails', ['action' => 'qr_sign_in_approved', 'auditable_id' => $this->owner->id]);

        $this->onComputer($hash);
        $this->getJson(route('login.qr.status'))->assertExactJson(['state' => 'approved']);
        $this->postJson(route('login.qr.finish'))->assertOk()
            ->assertJsonPath('welcome', __('auth.card.welcome', ['name' => $this->owner->name]))
            ->assertJsonStructure(['redirect', 'welcome', 'last', 'notMe']);
        $this->assertAuthenticatedAs($this->owner);
        $this->assertSame($this->company->id, (int) $this->owner->fresh()->current_company_id);
        // ⭐ ঢোকাটা খাতায়, আর কিছু না করলে বেরিয়ে যাওয়ার ঘড়ি শুরু
        $this->assertDatabaseHas('login_history', ['user_id' => $this->owner->id, 'succeeded' => true]);
        $this->assertTrue(session(\App\Core\Security\IdleClock::ON));

        // ⛔ একবারই — একই চাবি আবার ভাঙানো যায় না
        $this->onComputer($hash);
        $this->postJson(route('login.qr.finish'))->assertStatus(422);
        $this->assertGuest();
    }

    public function test_a_wrong_number_cancels_and_never_lets_the_computer_in(): void
    {
        [$token, $hash] = $this->startOnComputer();
        $number = $this->scan($token, $hash);
        $wrong = $number === 99 ? 10 : $number + 1;

        $this->onPhone($this->owner);
        $this->post(route('qr.approve', ['token' => $token]), ['number' => $wrong]);
        // ⓘ ভুল সংখ্যার নিজের পর্দা — "সংখ্যা মেলেনি", কেন বাতিল তা-ও বলে ("না" চাপার "বাতিল করা হয়েছে" থেকে আলাদা)
        $this->get(route('qr.open', ['token' => $token]))->assertSee(__('auth.card.qr_wrong_title'))->assertSee(__('auth.card.qr_wrong_lead'));
        $this->assertDatabaseHas('audit_trails', ['action' => 'qr_sign_in_refused', 'auditable_id' => $this->owner->id]);

        // ⛔ দ্বিতীয় চেষ্টা নেই — ঠিক সংখ্যাতেও আর নয়
        $this->post(route('qr.approve', ['token' => $token]), ['number' => $number]);

        $this->onComputer($hash);
        $this->getJson(route('login.qr.status'))->assertExactJson(['state' => 'denied']);
        $this->postJson(route('login.qr.finish'))->assertStatus(422);
        $this->assertGuest();
    }

    public function test_not_me_refuses_the_computer(): void
    {
        [$token, $hash] = $this->startOnComputer();
        $this->scan($token, $hash);

        $this->onPhone($this->owner);
        $this->post(route('qr.deny', ['token' => $token]))->assertRedirect(route('qr.open', ['token' => $token]));

        $this->onComputer($hash);
        $this->getJson(route('login.qr.status'))->assertExactJson(['state' => 'denied']);
        $this->postJson(route('login.qr.finish'))->assertStatus(422);
        $this->assertGuest();
    }

    public function test_a_code_someone_else_scanned_cannot_be_taken(): void
    {
        $clerk = User::factory()->create(['is_active' => true, 'current_company_id' => $this->company->id]);
        $clerk->companies()->attach($this->company->id);

        [$token, $hash] = $this->startOnComputer();
        $number = $this->scan($token, $hash);

        $this->onPhone($clerk);
        $this->get(route('qr.open', ['token' => $token]))->assertOk()->assertSee(__('auth.card.qr_taken_title'));
        $this->post(route('qr.approve', ['token' => $token]), ['number' => $number]);

        $this->onComputer($hash);
        $this->getJson(route('login.qr.status'))->assertJsonPath('state', 'scanned');
    }

    public function test_a_company_that_turned_it_off_refuses_on_the_phone(): void
    {
        CompanyContext::forCompany($this->company->id, fn () => app(SettingsService::class)->set(LoginWays::QR, false));
        $this->assertFalse(app(LoginWays::class)->qrIn($this->company->id));

        [$token, $hash] = $this->startOnComputer();

        $this->onPhone($this->owner);
        $this->get(route('qr.open', ['token' => $token]))->assertOk()->assertSee(__('auth.card.qr_off_title'));

        $this->onComputer($hash);
        $this->getJson(route('login.qr.status'))->assertExactJson(['state' => 'waiting']);
    }

    public function test_an_old_code_is_dead_on_both_sides(): void
    {
        [$token, $hash] = $this->startOnComputer();

        $this->travel(QrSignIn::SECONDS + 1)->seconds();

        $this->onComputer($hash);
        $this->getJson(route('login.qr.status'))->assertExactJson(['state' => 'expired']);

        $this->onPhone($this->owner);
        $this->get(route('qr.open', ['token' => $token]))->assertOk()->assertSee(__('auth.card.qr_expired_title'));
    }

    public function test_a_new_code_kills_the_last_one_and_close_drops_it(): void
    {
        [$first] = $this->startOnComputer();
        $this->postJson(route('login.qr'))->assertOk();

        $this->onPhone($this->owner);
        $this->get(route('qr.open', ['token' => $first]))->assertSee(__('auth.card.qr_expired_title'));

        $this->signOutEverywhere();
        [$token, $hash] = $this->startOnComputer();
        $this->postJson(route('login.qr.cancel'))->assertOk();
        $this->getJson(route('login.qr.status'))->assertExactJson(['state' => 'expired']);

        $this->onPhone($this->owner);
        $this->get(route('qr.open', ['token' => $token]))->assertSee(__('auth.card.qr_expired_title'));
    }

    public function test_the_phone_page_needs_a_signed_in_person_and_a_real_token(): void
    {
        [$token] = $this->startOnComputer();

        $this->get(route('qr.open', ['token' => $token]))->assertRedirect(route('login'));
        $this->post(route('qr.approve', ['token' => $token]), ['number' => 50])->assertRedirect(route('login'));

        $this->onPhone($this->owner);
        $this->get('/qr/short')->assertNotFound();
    }

    public function test_the_sign_in_page_offers_the_phone_qr_next_to_the_fingerprint(): void
    {
        $html = $this->get(route('login'))->assertOk()->getContent();

        $this->assertStringContainsString('x-data="signinQr"', $html);
        $this->assertStringContainsString('data-start="'.route('login.qr').'"', $html);
        $this->assertStringContainsString('aria-label="'.__('auth.card.qr_icon').'"', $html);
        $this->assertStringContainsString('<dialog', $html);
        // ⓘ সারির ক্রম নমুনার — আঙুল/মুখ, ফোনে QR, Authenticator
        $this->assertLessThan(strpos($html, 'via=authenticator'), strpos($html, 'x-data="signinQr"'));
        $this->assertGreaterThan(strpos($html, 'aria-controls="sig-chooser"'), strpos($html, 'x-data="signinQr"'));
    }

    public function test_the_phone_decisions_stay_open_in_the_all_branches_view(): void
    {
        foreach (['qr.approve', 'qr.deny'] as $route) {
            $this->assertTrue(\App\Core\Services\AllBranchesView::opens($route), $route);
        }
    }

    /** @return array{0: string, 1: string} চাবি (QR-এর ঠিকানা থেকে) আর সেশনের হ্যাশ */
    private function startOnComputer(): array
    {
        $this->signOutEverywhere();

        $url = (string) $this->postJson(route('login.qr'))->assertOk()
            ->assertJsonStructure(['svg', 'url', 'seconds'])
            ->assertJsonPath('seconds', QrSignIn::SECONDS)
            ->json('url');

        $this->assertStringStartsWith(url('/qr/'), $url);

        return [basename((string) parse_url($url, PHP_URL_PATH)), (string) session(QrSignIn::SESSION)];
    }

    /** ফোনে স্ক্যান, তারপর কম্পিউটারের দেখা সংখ্যা */
    private function scan(string $token, string $hash): int
    {
        $this->onPhone($this->owner);
        $this->get(route('qr.open', ['token' => $token]))->assertOk();

        $this->onComputer($hash);

        return (int) $this->getJson(route('login.qr.status'))->assertJsonPath('state', 'scanned')->json('number');
    }

    private function onPhone(User $user): void
    {
        $this->signOutEverywhere();
        $this->actingAs($user);
    }

    private function onComputer(string $hash): void
    {
        $this->signOutEverywhere();
        $this->withSession([QrSignIn::SESSION => $hash]);
    }

    private function signOutEverywhere(): void
    {
        if (auth()->guard('web')->check()) {
            auth()->guard('web')->logout();
        }
        $this->flushSession();
        CompanyContext::clear();
    }
}
