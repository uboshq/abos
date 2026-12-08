<?php

declare(strict_types=1);

namespace Tests\Feature\Design;

use Tests\TestCase;

/**
 * ওয়েবের নতুন চেহারার লাইভ-পরখে চোখে ধরা দুই ভুল (৫-পাতার পরখ, ২১ অক্টোবর ২০২৬; স্বয়ংক্রিয় ৯০টা যাচাই সবুজ ছিল, ছবিতে ধরা):
 *
 * ১) অন্ধকারে টাকার বাক্স: বাক্সের জমিন brand-700→900 আর লেখা ink-inverse — অথচ গাঢ় থিমে brand-700 = হালকা অ্যাকসেন্ট (লেখার রং
 *    হিসেবে) আর ink-inverse = গাঢ়, তাই অঙ্কগুলো হালকা নীলে কালো লেখা। ⭐ এখন দুই বাক্স থিম-স্থির টোকেনে: --color-on-brand-ink আর
 *    --color-on-brand-from/to, যা গাঢ় থিম আবার লেখে না।
 * ২) ৩৭৫px-এ "＋ তৈরি করুন" পুরো লেখায় বসত আর কোম্পানির নাম ঢাকত: স্তরের বাইরের `.topbar .topbar-label { display: inline }`
 *    Tailwind-এর `hidden sm:inline`-কে হারাত। ⭐ এখন sm-এর নিচে একই নিয়মেই লুকানো, আর কোম্পানির নাম কাটতে পারে (min-w-0)।
 *
 * ⓘ মাপ আর রং ব্রাউজারে দেখা (livecheck.py-র ছবি); এটা কোডের স্থায়ী পাহারা — কেউ বাক্সকে আবার থিম-নির্ভর রঙে ফেরালে লাল।
 */
final class TheBrandBoxAndTheBarHoldInDarkAndOnPhonesTest extends TestCase
{
    public function test_the_brand_boxes_wear_theme_fixed_tokens_the_dark_theme_does_not_redefine(): void
    {
        // ⓘ ১ নভেম্বর ২০২৬ থেকে হোমের টাকার বাক্স সোনালি-পাড়ের কাচ (মালিকের অনুমোদিত নমুনা): জমিন আর লেখা দুটোই থিমের জোড়া —
        //   surface-card আর ink, যা অন্ধকারে একসাথে বদলায়, তাই কোনো থিমে হালকায়-হালকা বা গাঢ়ে-গাঢ় নয়
        // ⭐ ১৯ নভেম্বর ২০২৬ (মালিকের অনুমোদিত নমুনা, "ABOS"): বাক্সটা বোর্ডের কার্ড (`hb-card hb-cash`) — জমিন আর লেখা থিমের জোড়া
        //   (surface-card আর ink), পাড় অবস্থার হলুদ (`--color-status-week-bar`), সব রূপে home-board.css থেকে
        // ⓘ ৭ ডিসেম্বর ২০২৬ থেকে বাক্সটা নিজের partial-এ — চার্টের ছকে ডোনাট আর আগের বাক্স দুই রূপই সেখানে (নমুনা dashboards-8-charts)
        $home = (string) file_get_contents(resource_path('views/workspace/partials/home-money.blade.php'));
        $glass = substr($home, (int) strpos($home, '<section data-money-position'), 300);
        $this->assertStringContainsString('hb-card hb-cash', $glass, '⛔ হোমের টাকার বাক্স বোর্ডের কার্ড নয়।');
        $css = (string) file_get_contents(resource_path('css/home-board.css'));
        $card = substr($css, (int) strpos($css, '.hb-card {'), 300);
        $this->assertStringContainsString('background: var(--color-surface-card)', $card, '⛔ হোমের টাকার বাক্সের জমিন থিমের তল নয়।');
        $this->assertStringContainsString('color: var(--color-ink)', $card, '⛔ হোমের টাকার বাক্সের লেখা থিমের কালিতে নয়।');
        $this->assertMatchesRegularExpression('/\.hb-cash \{[^}]*border: 2px solid var\(--color-status-week-bar/', $css, '⛔ হোমের টাকার বাক্সে হলুদ পাড় নেই।');
        $this->assertStringNotContainsString('color-ink-inverse', $glass.$card, '⛔ বাক্স আবার ink-inverse নিল — অন্ধকারে গাঢ় লেখা।');

        foreach (['views/components/dashboard/hero-listing.blade.php' => 'data-hero-listing'] as $file => $mark) {
            $source = (string) file_get_contents(resource_path($file));
            $box = substr($source, (int) strpos($source, $mark), 600);

            $this->assertStringContainsString('text-(--color-on-brand-ink)', $box, "⛔ {$file}: বাক্সের লেখা থিম-স্থির কালিতে নয়।");
            $this->assertStringContainsString('var(--color-on-brand-from), var(--color-on-brand-to)', $box, "⛔ {$file}: বাক্সের জমিন থিম-স্থির নয়।");
            $this->assertStringNotContainsString('color-ink-inverse', $box, "⛔ {$file}: বাক্স আবার ink-inverse নিল — অন্ধকারে গাঢ় লেখা।");
            $this->assertStringNotContainsString('var(--color-brand-700), var(--color-brand-900)', $box, "⛔ {$file}: বাক্স আবার brand-700 নিল — অন্ধকারে হালকা জমিন।");
        }

        $tokens = (string) file_get_contents(resource_path('css/tokens.css'));
        foreach (['--color-on-brand-ink', '--color-on-brand-from', '--color-on-brand-to'] as $token) {
            $this->assertSame(1, substr_count($tokens, $token.':'), "⛔ {$token} একবারই ঘোষিত হওয়ার কথা — গাঢ় থিম আবার লিখলে বাক্স অন্ধকারে বদলায়।");
        }
    }

    public function test_on_a_phone_the_create_button_is_an_icon_and_the_company_name_can_shrink(): void
    {
        $css = preg_replace('/\/\*.*?\*\//s', '', (string) file_get_contents(resource_path('css/app.css'))) ?? '';
        $this->assertMatchesRegularExpression('/@media\s*\(width\s*<\s*40rem\)\s*\{\s*\.topbar\s+\.topbar-label\s*\{\s*display:\s*none;/', $css,
            '⛔ sm-এর নিচে "＋ তৈরি"-র লেখা লুকানোর নিয়ম নেই — ৩৭৫px-এ কোম্পানির নাম ঢাকা পড়বে।');

        $switcher = (string) file_get_contents(resource_path('views/components/shell/company-switcher.blade.php'));
        $this->assertMatchesRegularExpression('/class="relative min-w-0" data-company-branch/', $switcher, '⛔ কোম্পানির মোড়ক কাটতে পারে না।');
        $this->assertStringContainsString("'flex min-h-(--spacing-touch) min-w-0 max-w-full items-center", $switcher, '⛔ কোম্পানির বোতাম কাটতে পারে না — নাম পাশের বোতামের নিচে গড়াবে।');
    }
}
