<?php

declare(strict_types=1);

namespace Tests\Feature\Architecture;

use App\Core\Engines\Print\PaperSize;
use App\Core\Services\SettingsService;
use Tests\TestCase;

/**
 * ⛔ সেটিংস পাতা গোটাটাই 500 দিত (abos-64, 19 ডিসেম্বর 2026, abos ডেমোর নমুনা সালনে) —
 *   বিউটির `beauty.revenue_branch` ('served'/'sold') আর `beauty.breakage` 'choice' ধরনের, অথচ `option_label` ছিল না;
 *   পাতা ([[board.blade.php]]) তখন প্রতিটা বাছাইকে কাগজের মাপ ধরে `PaperSize::of()` ডাকে → "Unknown paper size 'served'"।
 *
 * দাবি: প্রতিটা 'choice' সেটিং হয় নিজের `option_label` দেয় (আর প্রতিটা বাছাইয়ের নাম bn ও en দুই ভাষাতেই আছে),
 *   নয়তো তার প্রতিটা বাছাই সত্যিকারের কাগজের মাপ।
 */
final class AChoiceSettingThatIsNotAPaperSizeBrokeTheSettingsPageTest extends TestCase
{
    public function test_every_choice_setting_names_its_options_or_is_a_paper_size(): void
    {
        $looked = 0;
        $bad = [];

        foreach (app(SettingsService::class)->definitions() as $key => $d) {
            // ⓘ `part` থাকলে সেটিং নিজের পাতায় আঁকা হয় (যেমন বিলের তথ্য — [[InvoiceInfoController]]), সেটিংসের বোর্ডে নয়
            if (($d['type'] ?? null) !== 'choice' || isset($d['part'])) {
                continue;
            }
            $looked++;
            foreach ((array) ($d['options'] ?? []) as $option) {
                if (isset($d['option_label'])) {
                    foreach (['bn', 'en'] as $locale) {
                        $k = $d['option_label'].$option;
                        if (__($k, [], $locale) === $k) {
                            $bad[] = $key.': '.$k.' ('.$locale.')';
                        }
                    }

                    continue;
                }
                try {
                    PaperSize::of((string) $option);
                } catch (\InvalidArgumentException) {
                    $bad[] = $key.': "'.$option.'" is not a paper size and the setting has no option_label';
                }
            }
        }

        $this->assertGreaterThanOrEqual(10, $looked, 'only '.$looked.' choice settings seen — is the source broken?');
        $this->assertSame([], $bad, "These choice settings would 500 the settings page or print a raw key:\n  ".implode("\n  ", $bad));
    }
}
