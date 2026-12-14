<?php

declare(strict_types=1);

namespace Tests\Feature\Core;

use App\Core\Support\CompanyContext;
use App\Models\Company;
use App\Models\User;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\SignsInPastTheSecondStep;
use Tests\TestCase;

/**
 * ⭐ লগইনের আগে কোনো ওয়েলকাম পাতা নেই — একটাই লগইন পাতা, কাচের কার্ড।
 *
 * মালিক, ৭ ডিসেম্বর ২০২৬: *"ওয়েলকাম পেজ যেটা আছে লগইন পেজের আগে যেটা আসে এই পেজটাকে টোটালি ডিলিট করে দাও।"*
 *
 * ── আগে কী ছিল ──────────────────────────────────────────────────────────
 * দুইটা দরজা: নতুন ব্রাউজারে `/login` দেখাত "পূর্ণ দরজা" (আটটা বৈশিষ্ট্য, আলপনা, শুধু একটা বোতাম), আর একবার ঢোকার পর
 * `abos_returning` কুকি বসলে তবে `/signin`-এর কার্ড। `?full` দিয়ে পূর্ণ পাতায় ফেরা যেত। এই পরীক্ষার আগের নাম ছিল
 * `TwoDoorsAndTheBrowserRemembersTest`; ফর্ম, কার্ড আর কোম্পানির ঘর নিয়ে তার দাবিগুলো এখানেই রইল।
 *
 * ── কেন পাহারা ─────────────────────────────────────────────────────────
 * পাতা মুছলেও কুকি বা `?full` পথ কোথাও থেকে গেলে কেউ একদিন পুরনো পাতা ফিরিয়ে আনতে পারেন, আর নতুন ব্যবহারকারী আবার
 * সেই পাতাই দেখতেন — যা মালিক নিজে না দেখলে কেউ বাগ বলে লিখত না।
 */
class TheLoginHasNoWelcomePageTest extends TestCase
{
    use RefreshDatabase;
    use SignsInPastTheSecondStep;

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DemoSeeder::class);

        $company = Company::query()->where('code', 'TDEPOT')->firstOrFail();
        CompanyContext::set($company->id, $company->defaultBranch()?->id);

        $this->user = User::query()->where('email', 'owner@abos.test')->firstOrFail();
    }

    /** নতুন ব্রাউজার `/login`-এ সরাসরি কাচের কার্ড আর ফর্ম পায় — কোনো ফেরত-পাঠানো নয়, বৈশিষ্ট্যের তালিকা নয়। */
    public function test_a_new_browser_gets_the_login_card_straight_away(): void
    {
        $html = (string) $this->get(route('login'))->assertOk()->getContent();

        $this->assertStringContainsString('class="sig-card', $html, '⛔ /login-এ কাচের কার্ড নেই — ওয়েলকাম পাতা ফিরে এসেছে?');
        $this->assertStringContainsString('name="identifier"', $html, '⛔ /login-এ লগইন ফর্ম নেই।');
        $this->assertStringNotContainsString('alpona.svg', $html, '⛔ ওয়েলকাম পাতার আলপনা জমিন ফিরে এসেছে।');
    }

    /** পুরনো `?full` পথ আর পুরনো কুকি — কোনোটাই আর অন্য পাতা খোলে না। */
    public function test_the_old_full_door_path_and_cookie_open_the_same_card(): void
    {
        foreach ([route('login', ['full' => 1]), route('login')] as $url) {
            $html = (string) $this->withUnencryptedCookie('abos_returning', '1')->get($url)->assertOk()->getContent();
            $this->assertStringContainsString('class="sig-card', $html, "⛔ {$url}: কাচের কার্ড নেই।");
        }

        $this->get(route('login.calm'))->assertOk()->assertSee('class="sig-card', false);
    }

    /** পাতার ফাইল আর তার নিজের জিনিসগুলো সত্যিই মোছা। */
    public function test_the_welcome_page_and_its_pieces_are_deleted(): void
    {
        $this->assertFileDoesNotExist(resource_path('views/auth/login.blade.php'), '⛔ ওয়েলকাম পাতার ফাইল ফিরে এসেছে।');
        $this->assertFileDoesNotExist(public_path('brand/alpona.svg'), '⛔ ওয়েলকাম পাতার আলপনা ছবি ফিরে এসেছে।');
        $this->assertSame('auth.highlight', __('auth.highlight'), '⛔ আটটা বৈশিষ্ট্যের লেখা ভাষার ফাইলে ফিরে এসেছে।');
    }

    /** সফলভাবে ঢুকলে আর কোনো "আগে এসেছে" কুকি বসে না — যে পাতা নেই, তার জন্য চিহ্নও নেই। */
    public function test_a_successful_login_leaves_no_returning_mark(): void
    {
        $response = $this->post(route('login.store'), [
            'identifier' => $this->user->email,
            'password' => 'password',
            // ⓘ মালিকের দুই ধাপ চালু (acda6265) — কোডটাও যায়, [[SignsInPastTheSecondStep]]
            'code' => $this->secondStepCode($this->user->email),
        ]);

        $response->assertCookieMissing('abos_returning');
        $this->assertAuthenticatedAs($this->user);
    }

    /**
     * ⭐ কার্ড — আগের হালকা জমিনে সরু বাক্স (মালিক, ৩১ অক্টোবর ২০২৬, NEXUS-এর ছবি দেখিয়ে: "slim cuto ekta box … rounde e golden
     * base"; "sochol cinnota boxer bahire nupore bampase daw"; "ok live e daw")।
     */
    public function test_the_login_card_is_a_slim_glass_box(): void
    {
        $html = (string) $this->get(route('login'))->assertOk()->getContent();

        // ⓘ ABOS-এর নিজের লগইন এখন royal blue জমিন (মালিক, 14 Dec 2026, ffb16b9ea/cd13a1be2); হালকা #EEF5F7 আছে Managio-র জন্য
        $this->assertMatchesRegularExpression('/<body\b[^>]*style="background: #1f47d1;"/', $html, '⛔ লগইন: ABOS-এর royal blue জমিন নেই।');
        $this->assertStringContainsString('style="max-width: 420px;"', $html, '⛔ লগইন: বাক্স সরু নয়।');
        // ⭐ ২ ডিসেম্বর ২০২৬ (মালিক): বাক্সটা univer.com.bd-এর কাচের কার্ড ([[signin-glass.css]])
        $this->assertStringContainsString('data-sig-more', $html, '⛔ লগইন: ভাষার পাশে ⋮ নেই।');
        $this->assertGreaterThan(30, substr_count($html, 'data-wm="'), '⛔ লগইন: মালিকের প্রতিষ্ঠানের জলছাপ নেই।');
        $card = strpos($html, 'class="sig-card');
        $status = strpos($html, __('core.status_bar.operational'));
        $this->assertNotFalse($status, '⛔ লগইন: "সচল" চিহ্নটাই নেই।');
        $this->assertLessThan($card, $status, '⛔ লগইন: "সচল" বাক্সের ভেতরে — বাইরে উপরে বাঁয়ে থাকার কথা।');
        $this->assertGreaterThan($card, strpos($html, __('core.brand.powered_by_name')), '⛔ লগইন: পাদটীকা বাক্সের বাইরে।');
    }

    /**
     * ফর্মটা একটাই ফাইল থেকে, সব ঘর সহ — কেউ কপি করে বসালে কোনো ঘর বা `autocomplete` বাদ পড়ে, আর পাসওয়ার্ড ম্যানেজার
     * তখন চুপচাপ কাজ করা বন্ধ করে দেয়।
     */
    public function test_the_login_carries_the_whole_form(): void
    {
        $html = (string) $this->get(route('login'))->getContent();

        foreach ([route('login.store'), 'name="identifier"', 'name="password"',
            'autocomplete="username"', 'autocomplete="current-password"'] as $needle) {
            $this->assertStringContainsString($needle, $html, "লগইনে নেই: {$needle}");
        }
    }

    /**
     * কোম্পানির ঘর নেই — ইচ্ছে করেই: কোম্পানির নাম চাওয়া মানে সার্ভারে কোন কোন প্রতিষ্ঠান আছে তা বাইরে বলে দেওয়া
     * ([[LoginController]]-এর ব্যাখ্যা)।
     */
    public function test_the_login_does_not_ask_which_company(): void
    {
        $html = (string) $this->get(route('login'))->getContent();

        foreach (['name="company"', 'name="company_id"', 'name="tenant"'] as $field) {
            $this->assertStringNotContainsString($field, $html);
        }
    }
}
