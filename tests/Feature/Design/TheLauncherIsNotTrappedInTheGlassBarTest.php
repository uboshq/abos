<?php

declare(strict_types=1);

namespace Tests\Feature\Design;

use Illuminate\Support\Facades\File;
use Tests\TestCase;

/**
 * ⭐ "সব মডিউল" খুললে পুরো পর্দা জুড়ে খোলে — বারের ফালিতে আটকে না (মালিক, ৭ ডিসেম্বর ২০২৬, লাইভের ছবি: "উপরের যে টপ বারটা আছে এটার
 *   মডিউলের আইকনে ক্লিক করলে এইভাবে সার্চ বারটা পপ আপের মতো বের হয়ে আসে, এটা একটা সমস্যা")।
 *
 * ── কী ঘটছিল ───────────────────────────────────────────────────────────
 * ABOS রূপের সাদা কাচের বারে (১.৫.৩) `backdrop-filter` সরাসরি `header[data-topbar]`-এ বসেছিল। ঝাপসা-ফিল্টার যে উপাদানে থাকে, তার
 * ভিতরের `position: fixed` সেটার মাপেই আটকে যায় — তাই বারের ভিতরের পূর্ণ-পর্দার মডিউল তালিকা (`fixed inset-0`) ৪৭px-এর ঘোলা
 * ফালি হয়ে গেল, তালিকা দেখাই যেত না (ডেমোতে মাপা: উচ্চতা ৪৭)। ⭐ কাচ এখন বারের পেছনের `::before` স্তরে।
 *
 * এই পাহারা ABOS-এর নিজের তিন রূপের CSS দেখে: বারের নিজের নিয়মে `backdrop-filter` (বা `filter`, `transform` — একই ফাঁদ) থাকলে লাল।
 */
final class TheLauncherIsNotTrappedInTheGlassBarTest extends TestCase
{
    private const OWN_LOOK_CSS = ['resources/css/navy-look.css', 'resources/css/abos-look.css', 'resources/css/blue-look.css'];

    public function test_no_own_look_puts_a_trapping_filter_on_the_bar_itself(): void
    {
        $bad = [];
        foreach (self::OWN_LOOK_CSS as $path) {
            $css = preg_replace('#/\*.*?\*/#s', '', File::get(base_path($path)));
            preg_match_all('/([^{}]+)\{([^{}]*)\}/', (string) $css, $rules, PREG_SET_ORDER);
            foreach ($rules as [, $selector, $body]) {
                $onBar = preg_match('/header\[data-topbar\]\s*$/', trim($selector)) === 1;
                $traps = preg_match('/(^|[;\s])(-webkit-)?(backdrop-filter|filter|transform)\s*:\s*(?!none)/', $body) === 1;
                if ($onBar && $traps) {
                    $bad[] = $path.': '.trim(preg_replace('/\s+/', ' ', $selector));
                }
            }
        }

        $this->assertSame([], $bad, "⛔ বারের নিজের গায়ে ঝাপসা/রূপান্তর — ভিতরের পূর্ণ-পর্দার তালিকা বারে আটকে যাবে; ::before-এ সরান:\n".implode("\n", $bad));
    }

    /** ⭐ মেনুর চওড়া স্থির — ভাঁজ খুললে পাতা যেন না সরে (ডেমোতে fit-content-এ ২২৪→৩১০px লাফাত, ৭ ডিসেম্বর ২০২৬)। */
    public function test_the_abos_menu_panel_has_a_fixed_width(): void
    {
        $css = preg_replace('#/\*.*?\*/#s', '', File::get(base_path('resources/css/navy-look.css')));

        $this->assertDoesNotMatchRegularExpression('/--spacing-sidebar(-wide)?\s*:\s*(fit|max|min)-content/', (string) $css,
            '⛔ মেনুর চওড়া লেখার মাপে — লুকানো ভাঁজ খুললেই মেনু ফোলে আর পুরো পাতা সরে যায়; স্থির px দিন।');
        $this->assertMatchesRegularExpression('/--spacing-sidebar:\s*288px/', (string) $css);
    }

    public function test_the_abos_glass_still_lives_behind_the_bar(): void
    {
        $css = File::get(base_path('resources/css/navy-look.css'));

        $this->assertMatchesRegularExpression('/header\[data-topbar\]::before\s*\{[^}]*backdrop-filter:\s*blur\(24px\)/', $css,
            '⛔ ABOS রূপের সাদা কাচ হারিয়েছে — ঝাপসা স্তরটা বারের ::before-এ থাকার কথা (মালিকের "সেম এরকম", ৬ ডিসেম্বর)।');
    }
}
