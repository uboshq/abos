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
        $this->assertStringContainsString('brand/managio/favicon.svg', $launcher, '⛔ বারের ⊞-এ Managio-র চার বিন্দু নেই।');
        $this->assertStringContainsString('data-rail-launcher-dots', $html, '⛔ রেলের মডিউল বোতামে নয় ফোঁটা নেই।');
        $this->assertMatchesRegularExpression('/<title>[^<]*Managio<\/title>/u', $html);
        $this->assertStringContainsString('data-menu-toggle-arrow', $html, '⛔ মেনু লুকাও/খোলো বোতামে তীরসহ তিন দাগ নেই।');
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
        $this->assertDoesNotMatchRegularExpression('/<title>[^<]*ABOS<\/title>/u', $html, '⛔ Adi-র ট্যাবে আবার ABOS।');
        $this->assertStringNotContainsString('data-managio-wordmark', $html);
        $this->assertStringNotContainsString('data-rail-launcher-dots', $html);
    }

    public function test_abos_demo_stays_as_it_was(): void
    {
        $html = $this->pageFor('abos');

        $this->assertMatchesRegularExpression('/<title>[^<]*ABOS<\/title>/u', $html);
        $this->assertStringContainsString('data-logo-plate', $html);
        $this->assertStringNotContainsString('data-managio-wordmark', $html);
        $this->assertStringNotContainsString('data-rail-launcher-dots', $html);
        $this->assertStringContainsString('var(--color-launcher-1)', $html, '⛔ ABOS-এর চার বর্গ নেই।');
    }

    public function test_managio_offers_only_its_five_looks_and_abos_offers_all(): void
    {
        config(['abos.login_brand' => 'managio']);
        $this->assertSame(['navy', 'blue', 'rose', 'material', 'glass'], array_keys(\App\Core\Support\Ui::offeredInAppearanceOrder()), '⛔ Managio-র চেহারার পাতায় পাঁচটা রূপ নয়।');
        config(['abos.login_brand' => 'abos']);
        $this->assertCount(count(\App\Core\Support\Ui::keys()), \App\Core\Support\Ui::offeredInAppearanceOrder());
    }

    private function pageFor(string $brand, string $look = 'navy'): string
    {
        config(['abos.login_brand' => $brand]);
        $this->owner->forceFill(['ui' => $look, 'locale' => 'bn'])->save();
        $this->app['auth']->forgetGuards();

        return (string) $this->actingAs($this->owner->fresh())->get(route('dashboard'))->assertOk()->getContent();
    }
}
