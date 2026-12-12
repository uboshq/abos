<?php

declare(strict_types=1);

namespace Tests\Unit\Inventory;

use App\Modules\Inventory\Support\Imei;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * ⭐ IMEI-র শেষ অঙ্ক (Luhn) — property test, ২৫টা বীজে (মালিক, ১১ ডিসেম্বর ২০২৬; গ্যাজেট কাউন্টার)।
 *
 * ⓘ সূত্রের তিনটা দাবি: (১) যেকোনো ১৪ অঙ্কে নিজের যাচাই-অঙ্ক লাগালে বৈধ; (২) যেকোনো একটা অঙ্ক বদলালে অবৈধ — কাউন্টারে
 *   একটা অঙ্ক ভুল টাইপ বা স্ক্যান সবসময় ধরা পড়ে; (৩) ১৫ অঙ্ক ছাড়া, বা অঙ্ক ছাড়া কিছু থাকলে অবৈধ।
 */
final class TheImeiCheckDigitCatchesEveryOneDigitSlipTest extends TestCase
{
    /** @return iterable<string, array{int}> */
    public static function seeds(): iterable
    {
        foreach (range(1, 25) as $seed) {
            yield "seed {$seed}" => [$seed];
        }
    }

    #[DataProvider('seeds')]
    public function test_its_own_check_digit_passes_and_any_one_digit_slip_fails(int $seed): void
    {
        mt_srand($seed);
        $body = '';
        for ($i = 0; $i < 14; $i++) {
            $body .= (string) mt_rand(0, 9);
        }

        $imei = $body.Imei::checkDigit($body);
        $this->assertTrue(Imei::valid($imei), "⛔ {$imei} নিজের যাচাই-অঙ্কেও অবৈধ।");

        for ($pos = 0; $pos < 15; $pos++) {
            for ($d = 0; $d <= 9; $d++) {
                if ((string) $d === $imei[$pos]) {
                    continue;
                }
                $slip = substr_replace($imei, (string) $d, $pos, 1);
                $this->assertFalse(Imei::valid($slip), "⛔ {$imei} → {$slip}: একটা অঙ্ক বদলেও বৈধ রইল।");
            }
        }

        $this->assertFalse(Imei::valid(substr($imei, 0, 14)), '⛔ ১৪ অঙ্ক বৈধ হলো।');
        $this->assertFalse(Imei::valid($imei.'0'), '⛔ ১৬ অঙ্ক বৈধ হলো।');
        $this->assertFalse(Imei::valid(substr($imei, 0, 7).'A'.substr($imei, 8)), '⛔ অঙ্কের জায়গায় অক্ষর বৈধ হলো।');
    }

    public function test_the_published_examples_hold(): void
    {
        // ⓘ GSMA/উইকিপিডিয়ার পরিচিত উদাহরণ — হাতে মেলানো
        $this->assertSame(8, Imei::checkDigit('49015420323751'));
        $this->assertTrue(Imei::valid('490154203237518'));
        $this->assertTrue(Imei::valid(' 356938035643809 '), '⛔ দুই পাশের ফাঁকা বাদ যায়নি।');
    }
}
