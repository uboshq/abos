<?php

declare(strict_types=1);

namespace Tests\Feature\Core;

use App\Core\Support\CompanyContext;
use App\Models\Company;
use App\Models\User;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * ⛔ পাহারা — প্রতিটা ঘরের চেহারা যেমন মালিক ঠিক করেছেন তেমনই থাকে, পরের আপডেটে উল্টে যায় না
 * (মালিক, ১৪ ডিসেম্বর ২০২৬: "আগের বার একবার ঠিক করা হয়েছিল আদি কর্পোরেশনে, পরে এখন আবার চেঞ্জ হয়ে গেছে … গার্ড রাখো")।
 *   • Managio: বারের ⊞-এ চার রঙিন বিন্দু, সাদা পাত নেই, কেবল সাদা "MANAGIO" নাম; রেলের মডিউল বোতামে ৩×৩ নয় ফোঁটা।
 *   • Adi: ব্রাউজারের ট্যাবে "Adi Corporation", ABOS নয়; Managio-র কিছু নয়।
 *   • ABOS (ডেমো): আগের মতো — "ABOS", চার বর্গ, সাদা পাতে জীবন্ত লোগো।
 */
final class EachBrandKeepsWhatTheOwnerSetTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DemoSeeder::class);
        $company = Company::query()->where('code', 'TDEPOT')->firstOrFail();
        CompanyContext::set($company->id, $company->defaultBranch()?->id);
        $this->owner = User::query()->where('email', 'owner@abos.test')->firstOrFail();
    }

    public function test_managio_bar_has_the_four_dots_and_only_the_white_name_and_the_rail_has_nine_dots(): void
    {
        $html = $this->pageFor('managio');

        $this->assertStringContainsString('data-managio-wordmark', $html, '⛔ Managio-র বারে সাদা "MANAGIO" নাম নেই।');
        $this->assertStringContainsString('managio-wordmark-dark.png', $html, '⛔ UBOS-এ আসল রঙের নাম নেই।');
        $this->assertStringNotContainsString('data-logo-plate', $html, '⛔ Managio-র নামের পেছনে সাদা পাত ফিরে এসেছে।');
        $this->assertFileExists(public_path('brand/managio/managio-wordmark-white.png'));

        $launcher = substr($html, (int) strpos($html, 'aria-keyshortcuts="Alt+M"'), 1500);
        // ⓘ মালিক, ১৪ ডিসেম্বর ২০২৬ রাত (fea31b470, এই পাহারার পরে): Univer-এ Managio-র ⊞ = Microsoft-এর মতো ৩×৩ ভরা সাদা বর্গ —
        //   চার বিন্দু রইল Liquid Glass-এ (নিচের দাবি) আর ট্যাবের আইকনে (fc20)
        $this->assertStringContainsString('data-univer-waffle', $launcher, '⛔ Univer-এ Managio-র ⊞-এ সাদা ৩×৩ বর্গ নেই।');
        $this->assertStringContainsString('brand/managio/favicon.svg', $html, '⛔ Managio-র চার বিন্দু (ট্যাবের আইকন) নেই।');
        $this->assertStringContainsString('data-rail-launcher-dots', $html, '⛔ রেলের মডিউল বোতামে নয় ফোঁটা নেই।');
        $this->assertMatchesRegularExpression('/<title>[^<]*Managio<\/title>/u', $html);
        // ⓘ মালিক, ২০ ডিসেম্বর ২০২৬: Managio-তে বারের "≡<" নেই — মেনু লুকাও/খোলো রেলের প্রথম মডিউলের পাশের সাদা তীর
        $this->assertStringContainsString('data-rail-menu-toggle', $html, '⛔ Managio-র রেলে মেনু লুকাও/খোলো তীর নেই।');
        $this->assertStringNotContainsString('data-menu-toggle-arrow', $html, '⛔ Managio-র বারে "≡<" ফিরে এল।');
    }

    public function test_managio_name_follows_the_look_dark_on_smart_and_colourful_on_glass_and_material(): void
    {
        $rose = $this->pageFor('managio', 'rose');
        $this->assertStringContainsString('managio-wordmark-teal.png', $rose, '⛔ UBOS স্মার্টে টিল নাম নেই।');
        $this->assertStringNotContainsString('data-logo-plate', $rose, '⛔ ABOS স্মার্টে সাদা পাত ফিরে এসেছে।');

        $material = $this->pageFor('managio', 'material');
        if (is_string(getenv('DUMP_SHELL_HTML')) && getenv('DUMP_SHELL_HTML') !== '') {
            file_put_contents(getenv('DUMP_SHELL_HTML'), $material); // ⓘ কেবল চোখে দেখার জন্য, টেস্টের অংশ নয়
        }
        $actions = substr($material, (int) strpos($material, 'data-shell-actions'));
        $this->assertLessThan(strpos($actions, 'data-profile') ?: PHP_INT_MAX, strpos($actions, 'data-m3-module-launcher') ?: PHP_INT_MAX,
            '⛔ Material-এ ৯ ফোঁটার মডিউল বোতাম প্রোফাইলের আগে, ডানে নেই।');

        foreach (['glass', 'material'] as $look) {
            $html = $this->pageFor('managio', $look);
            $this->assertStringNotContainsString('managio-wordmark-white.png', $html, "⛔ {$look}-এ সাদা নাম — রঙিন লোগো হওয়ার কথা।");
            $this->assertStringContainsString('data-managio-wordmark', $html, "⛔ {$look}-এ কেবল নাম নেই।");
            $this->assertStringContainsString('managio-wordmark-dark.png', $html, "⛔ {$look}-এ আসল রঙের নাম নেই।");
            $this->assertStringNotContainsString('data-logo-plate', $html, "⛔ {$look}-এ আইকনসহ পাত ফিরে এসেছে।");
        }
    }

    public function test_adi_tab_says_adi_corporation_and_wears_nothing_of_managio(): void
    {
        $html = $this->pageFor('adi');

        $this->assertMatchesRegularExpression('/<title>[^<]*Adi Corporation<\/title>/u', $html, '⛔ Adi-র ট্যাবে "Adi Corporation" নেই।');
        $this->assertDoesNotMatchRegularExpression('/<title>[^<]*UBOS<\/title>/u', $html, '⛔ Adi-র ট্যাবে আবার ABOS।');
        $this->assertStringNotContainsString('data-managio-wordmark', $html);
        $this->assertStringNotContainsString('data-rail-launcher-dots', $html);
    }

    public function test_abos_demo_stays_as_it_was(): void
    {
        $html = $this->pageFor('abos');

        $this->assertMatchesRegularExpression('/<title>[^<]*UBOS<\/title>/u', $html);
        $this->assertStringContainsString('data-logo-plate', $html);
        $this->assertStringNotContainsString('data-managio-wordmark', $html);
        $this->assertStringNotContainsString('data-rail-launcher-dots', $html);
        $this->assertStringContainsString('var(--color-launcher-1)', $html, '⛔ ABOS-এর চার বর্গ নেই।');
    }

    /** ⭐ মালিক, ১৬ ডিসেম্বর ২০২৬: Managio-তে ২টা (ইউবস, ইউনিভার), ABOS-এ ৭টা; বাকিরা লুকানো, মোছা নয় — .env-এ ফেরানো যায় */
    public function test_managio_offers_two_looks_abos_seven_and_hidden_ones_come_back_from_env(): void
    {
        config(['abos.login_brand' => 'managio', 'abos.offered_looks' => []]);
        // ⓘ ইউনিভার (blue) সবার প্রথম রূপ — মালিক, ২০ ডিসেম্বর ২০২৬ ([[Ui::APPEARANCE_ORDER]])
        $this->assertSame(['blue', 'navy'], array_keys(\App\Core\Support\Ui::offeredInAppearanceOrder()), '⛔ Managio-র রূপ দুইটা নয়।');
        config(['abos.login_brand' => 'abos']);
        $this->assertSame(['blue', 'navy', 'rose', 'material', 'glass', 'tiles', 'dynamic'], array_keys(\App\Core\Support\Ui::offeredInAppearanceOrder()), '⛔ ABOS-এর রূপ সাতটা নয়।');
        $this->assertContains('suite', \App\Core\Support\Ui::keys(), '⛔ লুকানো রূপ মুছে গেছে — মালিক মুছতে বলেননি।');
        config(['abos.offered_looks' => ['navy', 'suite']]);
        $this->assertSame(['navy', 'suite'], array_keys(\App\Core\Support\Ui::offeredInAppearanceOrder()), '⛔ .env-এর ABOS_LOOKS দিয়ে লুকানো রূপ ফেরে না।');
    }

    /** ⭐ প্রোফাইল মেনুর "রূপ" সারি — এক চাপে বদলায়, লুকানোটা বাছা যায় না */
    public function test_the_profile_menu_changes_the_look_in_one_tap(): void
    {
        config(['abos.login_brand' => 'abos', 'abos.offered_looks' => []]);
        $user = \App\Models\User::query()->where('email', 'owner@abos.test')->firstOrFail();
        $html = $this->actingAs($user)->get(route('appearance'))->getContent();
        $this->assertStringContainsString('data-menu-look', (string) $html, '⛔ প্রোফাইল মেনুতে রূপের সারি নেই।');
        $this->actingAs($user)->post(route('appearance.save'), ['look_only' => 1, 'ui' => 'material'])->assertRedirect();
        $this->assertSame('material', $user->fresh()?->ui);
        $this->actingAs($user)->post(route('appearance.save'), ['look_only' => 1, 'ui' => 'suite'])->assertSessionHasErrors('ui');
        $this->assertSame('material', $user->fresh()?->ui);
    }

    /** ⭐ মালিক, ১৬ ডিসেম্বর ২০২৬: ABOS স্মার্টে ☰-এ তীর আছে, আর মেনু গুটালে ABOS-এর লোগো লুকায় না */
    public function test_abos_smart_menu_button_has_its_arrow_and_the_logo_stays(): void
    {
        foreach ([['abos', 'navy'], ['abos', 'rose'], ['abos', 'blue'], ['abos', 'material'], ['managio', 'navy'], ['managio', 'blue'], ['managio', 'rose']] as [$brand, $look]) {
            $html = $this->pageFor($brand, $look);
            // ⓘ UBOS (navy) আর Managio-র সব রূপে বারে "≡<" নেই — তীর রেলের মাথায় (মালিক, ১৮ ও ২০ ডিসেম্বর ২০২৬)
            // ⓘ রেল-ছাড়া রূপে (rose) বারের "≡<" থাকে — নইলে মেনু গুটানোর বোতামই থাকত না (Mac imp2, ২০ ডিসেম্বর ২০২৬)
            // ⓘ Univer (blue) সব সংস্করণে Managio-র শেল (মালিক, ২০ ডিসেম্বর ২০২৬)
            $onRail = $look === 'navy' || (($brand === 'managio' || $look === 'blue') && \App\Core\Support\Ui::moduleRail($look) !== 'none');
            $this->assertStringContainsString($onRail ? 'data-rail-menu-toggle' : 'data-menu-toggle-arrow', $html, "⛔ {$brand}/{$look}: মেনু লুকাও/খোলো তীর নেই।");
            if ($onRail) {
                $this->assertStringNotContainsString('data-menu-toggle-arrow', $html, "⛔ {$brand}/{$look}: বারে \"≡<\" ফিরে এল।");
            }
            $this->assertDoesNotMatchRegularExpression('/data-shell-product[^>]*x-show="! \\$store\\.sidebar\\.collapsed"/', $html, "⛔ {$brand}/{$look}: মেনু গুটালে লোগোও লুকায়।");
        }
    }

    /**
     * ⭐ Univer (blue) — ABOS আর আদিতেও Managio-র হুবহু বার (মালিক, ২০ ডিসেম্বর ২০২৬, CO মারফত): বারে ABOS-এর চিহ্ন নেই, কোম্পানির
     *   লোগো বর্গাকার একদম বাঁয়ে, ৯ ফোঁটা প্রোফাইলের পাশে, "≡<" রেলের মাথায়; ABOS-এর চিহ্ন কেবল ফুটারে।
     *   Managio-র Univer ফুটারে কেবল MANAGIO-র লেখা-লোগো, রঙিন ৯ ফোঁটা নয়।
     */
    public function test_univer_wears_the_managio_shell_in_every_edition_and_managio_footer_shows_only_its_wordmark(): void
    {
        foreach (['abos', 'adi', 'managio'] as $brand) {
            $html = $this->pageFor($brand, 'blue');
            $bar = (string) (preg_match('/<header[^>]*data-topbar.*?<\/header>/s', $html, $m) ? $m[0] : '');

            $this->assertStringNotContainsString('data-logo-plate', $bar, "⛔ {$brand}/Univer: বারে ABOS-এর চিহ্নের পাত।");
            $this->assertStringNotContainsString('data-abos-live', $bar, "⛔ {$brand}/Univer: বারে ABOS-এর জীবন্ত চিহ্ন।");
            $this->assertStringContainsString('data-managio-wordmark', $bar, "⛔ {$brand}/Univer: Managio-র শেলের চিহ্ন নেই — সাজানোর নিয়ম খাটবে না।");
            $this->assertStringContainsString('data-shell-logo', $bar, "⛔ {$brand}/Univer: কোম্পানির লোগো নেই।");
            $this->assertStringContainsString('data-m3-module-launcher', $bar, "⛔ {$brand}/Univer: প্রোফাইলের পাশে ৯ ফোঁটা নেই।");
            $this->assertStringContainsString('data-rail-menu-toggle', $html, "⛔ {$brand}/Univer: রেলের মাথায় তীর নেই।");
            $this->assertStringNotContainsString('data-menu-toggle-arrow', $bar, "⛔ {$brand}/Univer: বারে \"≡<\"।");
        }

        $managio = $this->pageFor('managio', 'blue');
        $this->assertStringContainsString('data-footer-managio', $managio, '⛔ Managio/Univer ফুটারে কেবল MANAGIO-র লোগো নেই।');
        $this->assertDoesNotMatchRegularExpression('/data-footer-brand[^>]*>\s*<span data-managio-mark/', $managio, '⛔ Managio/Univer ফুটারে রঙিন ৯ ফোঁটা ফিরে এল।');
        // ⓘ অন্য রূপে ফুটার আগের মতো
        $this->assertStringNotContainsString('data-footer-managio', $this->pageFor('managio', 'navy'));
    }

    private function pageFor(string $brand, string $look = 'navy'): string
    {
        config(['abos.login_brand' => $brand]);
        $this->owner->forceFill(['ui' => $look, 'locale' => 'bn'])->save();
        $this->app['auth']->forgetGuards();

        return (string) $this->actingAs($this->owner->fresh())->get(route('dashboard'))->assertOk()->getContent();
    }
}
