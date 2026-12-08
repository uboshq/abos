<?php

declare(strict_types=1);

namespace Tests\Feature\Shell;

use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * নীল রূপের উপরের বার ১০২৪/৭৬৮-এ চাপে না, আর বারের খোলা মেনু দিনের-খবরের popup-এর নিচে পড়ে না (demo ৮ ডিসেম্বর ২০২৬)।
 *
 * ⓘ মাপটা Playwright-এ (demo) নেওয়া; এখানে কেবল নিয়মগুলো কেউ মুছে না ফেলে — মুছলে খোঁজা আর কোম্পানির নাম আবার ০px-এ চাপবে,
 *   আর প্রোফাইলের "কোম্পানি বদলান" আবার popup-এর নিচে চাপা পড়বে।
 */
final class TheBlueBarFitsNarrowScreensTest extends TestCase
{
    #[Test]
    public function the_blue_bar_gives_way_below_1280_and_1024(): void
    {
        $css = (string) file_get_contents(resource_path('css/blue-look.css'));

        $this->assertMatchesRegularExpression(
            "/@media \(max-width: 1279px\) \{[^@]*\[data-ui='blue'\] header\[data-topbar\] \[data-shell-start\] \{ flex: none; \}[^@]*\[data-shell-company\] \{ max-width: 11vw; \}[^@]*min-width: 120px/s",
            $css,
            '⛔ ১২৮০-র নিচে নীল বারে কোম্পানির নাম আর খোঁজা আবার চেপে যাবে।',
        );
        $this->assertMatchesRegularExpression(
            "/@media \(max-width: 1023px\) \{[^@]*\[data-copilot-quick\] \{ display: none !important; \}[^@]*\[data-company-branch\] > button \{ display: none !important; \}/s",
            $css,
            '⛔ ১০২৪-এর নিচে নীল বারের ডানের ঘর পর্দার বাইরে যাবে।',
        );
        // ⓘ বাক্সটা নয়, কেবল বোতাম — তালিকাটা ওই বাক্সেই, ছবির মেনু থেকে খোলে
        $this->assertDoesNotMatchRegularExpression(
            "/\[data-ui='blue'\] header\[data-topbar\] \[data-shell-company\] \{ display: none/",
            $css,
            '⛔ কোম্পানির বাক্স লুকালে ছোট পর্দায় কোম্পানি বদলানোই যাবে না।',
        );
    }

    #[Test]
    public function an_open_bar_menu_sits_above_the_day_popup(): void
    {
        $css = (string) file_get_contents(resource_path('css/app.css'));

        $this->assertMatchesRegularExpression(
            '/header\[data-topbar\]:focus-within \{\s*z-index: 60;\s*\}/',
            $css,
            '⛔ বারের খোলা মেনু আবার দিনের-খবরের popup-এর (z 40) নিচে চাপা পড়বে।',
        );
    }
}
