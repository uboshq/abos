<?php

declare(strict_types=1);

namespace Tests\Feature\Shell;

use App\Core\Support\PageCss;
use Tests\TestCase;

/**
 * ⭐ আটকানো বারের নিচে ফোকাস পাওয়া ঘর চাপা পড়ে না — WCAG 2.2 "2.4.11 Focus Not Obscured" (সমন্বয়কের হ্যাঁ, ১১ ডিসেম্বর ২০২৬)।
 *
 * ── কী ভাঙা ছিল ─────────────────────────────────────────────────────────
 * মাথার বার (sticky), মডিউলের বার (sticky, ৭৬৮–১০২৩) আর ফুটার / ফোনের নিচের মেনু (fixed) — Tab চাপলে বা #লিংকে লাফালে
 * ব্রাউজার ঘরটা জানালার একেবারে কিনারায় থামাত, বারের নিচে। মাপা (SAML ফর্ম, Mac q17/q17b): navy ১০২৪-এ Client ID ঘরের
 * কেবল 15.3px খোলা, ৭৬৮-এ চেকবক্স ফুটারের 14.8px কাছে; নীল ৭৬৮-এ SSO ঘরের মাথার কেবল 16.5px।
 *
 * ── যা পাহারা দেয় ──────────────────────────────────────────────────────
 * লাইভে যে CSS যায় (বিল্ড করা app.css, প্রতিটা পাতায় [[PageCss::BODY]]) তাতে:
 * - উপরে প্রতি চেহারার নিজের মাথার উচ্চতা (`--spacing-header`, [[Looks]]) + ফাঁক;
 * - নিচে ফোনে নিচের মেনু, ৭৬৮+ ফুটার;
 * - মডিউলের বার দেখা গেলে তার উচ্চতাও; নকল চেহারার পথের বারেরও (সব মাপে);
 * - ABOS Smart-এর নিজের স্ক্রলের ঘরেও ফাঁক।
 */
final class TheStuckBarsNeverHideTheFocusedFieldTest extends TestCase
{
    private function builtBodyCss(): string
    {
        $manifest = json_decode((string) file_get_contents(public_path('build/manifest.json')), true);
        $file = $manifest[PageCss::BODY]['file'] ?? null;
        $this->assertIsString($file, '⛔ app.css বিল্ড হয়নি');

        return (string) file_get_contents(public_path('build/'.$file));
    }

    public function test_the_page_stops_a_focused_field_clear_of_the_top_bar_and_the_bottom_bar(): void
    {
        $css = $this->builtBodyCss();

        $this->assertStringContainsString('html{scroll-padding-top:calc(var(--spacing-header) + 8px);scroll-padding-bottom:calc(var(--spacing-bottom-nav) + 8px)}', $css,
            '⛔ মাথার বার বা ফোনের নিচের মেনুর নিচে ফোকাসের ঘর চাপা পড়বে');
        $this->assertMatchesRegularExpression('/@media \(width>=768px\)\{html\{scroll-padding-bottom:calc\(var\(--spacing-status-bar\) \+ 8px\)\}\}/', $css,
            '⛔ ৭৬৮+ ফুটারের নিচে ফোকাসের ঘর চাপা পড়বে');
    }

    public function test_the_module_bar_under_the_top_bar_is_counted_too(): void
    {
        $css = $this->builtBodyCss();

        foreach (['html:has([data-module-bar])', 'html:has([data-module-bar].lg\\:flex\\!)'] as $when) {
            $this->assertStringContainsString($when.'{scroll-padding-top:calc(var(--spacing-header) + var(--spacing-field-compact) + 8px)}', $css,
                "⛔ মডিউলের বার দেখা গেলে তার নিচে ঘর চাপা পড়বে ({$when})");
        }
    }

    /**
     * নকল চেহারার পথের বার (crumbbar) সব মাপে মাথার বারের নিচে আটকায় — probe-এ classic/suite ১০২৪-এ ঘরের কেবল 20px খোলা ছিল।
     * নিয়মটা বারের চিহ্ন ধরে, তাই চিহ্নটাও পাহারায়: চিহ্ন মুছলে নিয়ম নীরবে মরে যেত।
     */
    public function test_the_crumb_bar_of_the_copied_looks_is_counted_too(): void
    {
        $this->assertStringContainsString('html:has([data-crumb-bar]){scroll-padding-top:calc(var(--spacing-header) + var(--spacing-field-compact) + 8px)}', $this->builtBodyCss(),
            '⛔ নকল চেহারার পথের বারের নিচে ফোকাসের ঘর চাপা পড়বে');

        $bar = (string) file_get_contents(resource_path('views/components/shell/crumbbar.blade.php'));
        $this->assertMatchesRegularExpression('/<div data-crumb-bar class="sticky top-\(--spacing-header\)/', $bar,
            '⛔ পথের বারে data-crumb-bar নেই — scroll-padding তাকে আর চিনবে না');
    }

    public function test_abos_smart_keeps_the_gap_in_its_own_scrolling_box(): void
    {
        $css = $this->builtBodyCss();

        $this->assertStringContainsString(':root[data-ui=rose] body>div.flex>div:has(>#main){scroll-padding-top:8px;scroll-padding-bottom:8px}', $css,
            '⛔ ABOS Smart-এর স্ক্রলের ঘরে কিনারায় ঘর থামবে');
    }
}
