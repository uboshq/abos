<?php

declare(strict_types=1);

namespace Tests\Feature\Crm;

use Tests\TestCase;

/**
 * ⛔ মেনু-যাচাই (CO, ২৪ ডিসেম্বর ২০২৬): ইনবক্স সার্ভিসের প্রতিটা ফেরানোর কথা কোডে ইংরেজিতে লেখা ছিল, আর নিয়ন্ত্রক সেটাই
 *   ফর্মের ভুল হিসেবে দেখাত ([[InboxController::guard()]]) — বাংলার মানুষ ইংরেজি পেতেন। এখন সব `crm::inbox`-এর কথা।
 */
final class TheInboxRefusesInThePersonsLanguageTest extends TestCase
{
    public function test_the_inbox_service_writes_no_refusal_in_the_code(): void
    {
        $code = (string) file_get_contents(app_path('Modules/Crm/Services/Inbox.php'));

        $this->assertGreaterThan(10, substr_count($code, '$this->mustBe('), 'প্রস্তুতিটাই ভুল — mustBe পড়া গেল না।');
        // ⓘ শেষ যুক্তি উদ্ধৃতি দিয়ে শুরু = কোডে লেখা কথা (আগের কোডে ১৫টা ধরা পড়ত)
        preg_match_all('/mustBe\([^;]*?,\s*([\'"][^;]*)\);/s', $code, $said);
        $this->assertSame([], $said[1], '⛔ ফেরানোর কথা কোডে লেখা, ভাষার ফাইলে নয়।');
        $this->assertDoesNotMatchRegularExpression('/Exception\(\s*[\'"]/', $code, '⛔ কোডে লেখা কথাসহ ভুল ছোড়া হচ্ছে।');
    }

    public function test_every_refusal_has_words_in_both_languages(): void
    {
        preg_match_all("/__\\('(crm::inbox\\.[a-z_.]+)'/", (string) file_get_contents(app_path('Modules/Crm/Services/Inbox.php')), $keys);
        $this->assertGreaterThan(10, count(array_unique($keys[1])));

        foreach (array_unique($keys[1]) as $key) {
            foreach (['bn', 'en'] as $locale) {
                $this->assertNotSame($key, __($key, ['channel' => 'x', 'status' => 'x', 'shortcut' => 'x', 'why' => 'x'], $locale),
                    "⛔ {$locale}-এ কথা নেই: {$key}");
            }
        }
    }
}
