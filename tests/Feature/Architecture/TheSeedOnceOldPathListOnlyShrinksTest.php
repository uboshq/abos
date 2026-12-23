<?php

declare(strict_types=1);

namespace Tests\Feature\Architecture;

use PHPUnit\Framework\TestCase;
use Tests\Concerns\SeedOnceOldPath;

/**
 * ⛔ বীজ-একবারের পুরনো-পথের তালিকা কেবল কমে ([[SeedOnceOldPath]], CO, ২৩ ডিসেম্বর ২০২৬)।
 *
 * ⓘ প্রতিটা সারি মানে এমন একটা পরীক্ষা যা নতুন পথের দ্রুততা পায় না — আর একটা জায়গা যেখানে কপি এখনো হুবহু বীজ নয়।
 *   আলাদা করে প্রতিটা যোগ যুক্তিসঙ্গত মনে হয়; বেড়ে যাওয়াটা কেবল মোটেই দেখা যায়।
 */
final class TheSeedOnceOldPathListOnlyShrinksTest extends TestCase
{
    /** ⓘ ছাদ — কমলে নামান, বাড়াতে CO-র OK আর মাপা রান লাগে */
    private const CEILING = 1;

    public function test_the_list_stays_under_its_ceiling_and_every_row_names_a_real_test_and_its_reason(): void
    {
        $this->assertLessThanOrEqual(self::CEILING, count(SeedOnceOldPath::LIST),
            '⛔ পুরনো পথের তালিকা ছাদ ছাড়াল — কারণটা SeedsTheDemoOnce-এ সারান, তালিকায় তুলে নয়।');

        foreach (SeedOnceOldPath::LIST as $class => $why) {
            $this->assertTrue(class_exists($class), "⛔ তালিকায় এমন পরীক্ষা যা আর নেই: {$class} — সারিটা মুছুন।");
            $this->assertGreaterThan(20, mb_strlen(trim($why)), "⛔ {$class}: কেন পুরনো পথে, তা লেখা নেই।");
        }
    }
}
