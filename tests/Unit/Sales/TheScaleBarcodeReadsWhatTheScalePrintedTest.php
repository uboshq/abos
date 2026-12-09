<?php

declare(strict_types=1);

namespace Tests\Unit\Sales;

use App\Modules\Sales\Services\ScaleBarcode;
use Eris\Generators;
use Eris\TestTrait;
use PHPUnit\Framework\TestCase;

/**
 * ⭐ ওজনের মেশিনের বারকোড ([[ScaleBarcode]]) — মেশিন যা ছাপে, কাউন্টার ঠিক তাই পড়ে; যাচাই অঙ্ক না মিললে কিছুই নয়।
 *
 * হাতে মেলানো (DIGI/Mettler রূপ, 2 + ৬ + ৫ + ১): চিনি, কোড 30005, 1.250 কেজি →
 *   প্রথম ১২ অঙ্ক 203000501250; ভার 2·1+0·3+3·1+0+0+0+5·1+0+1·1+2·3+5·1+0·3 = 22; যাচাই (10 − 2) mod 10 = 8 → 2030005012508
 */
final class TheScaleBarcodeReadsWhatTheScalePrintedTest extends TestCase
{
    use TestTrait;

    public function test_the_hand_worked_sugar_label(): void
    {
        $this->assertSame(8, ScaleBarcode::checkDigit('203000501250'));
        $this->assertSame(
            ['plu' => '030005', 'kind' => 'weight', 'value' => '1.250'],
            ScaleBarcode::parse('2030005012508', '2', 6, 'weight', 3),
        );
        // ⓘ একই লেবেল, দাম-রূপের মেশিন: 01250 পয়সা-দুই-ঘরে = ৳12.50
        $this->assertSame('12.50', ScaleBarcode::parse('2030005012508', '2', 6, 'price', 2)['value'] ?? null);
    }

    /**
     * ⓘ এক কেজির কম — সামনে "0" বসে: 250 গ্রাম পড়ে "0.250", ".250" নয় (রসিদে আর সারির পরিমাণে এটাই ছাপা হয়);
     *   ৫ পয়সা দাম-রূপে "0.05"। হাতে: 2 + 030005 + 00250 → ভার 1·2+0·3+…= 2+0+3+0+0+0+5+0+0+6+5+0 = 21 → যাচাই 9।
     */
    public function test_under_one_kilo_reads_with_its_leading_zero(): void
    {
        $twelve = '203000500250';
        $this->assertSame(9, ScaleBarcode::checkDigit($twelve));
        $this->assertSame('0.250', ScaleBarcode::parse($twelve.'9', '2', 6, 'weight', 3)['value'] ?? null);

        $five = '203000500005';
        $this->assertSame('0.05', ScaleBarcode::parse($five.ScaleBarcode::checkDigit($five), '2', 6, 'price', 2)['value'] ?? null);
    }

    public function test_any_printed_weight_reads_back_exactly(): void
    {
        $this->forAll(Generators::choose(0, 999999), Generators::choose(1, 99999))
            ->then(function (int $plu, int $grams): void {
                $twelve = '2'.str_pad((string) $plu, 6, '0', STR_PAD_LEFT).str_pad((string) $grams, 5, '0', STR_PAD_LEFT);
                $read = ScaleBarcode::parse($twelve.ScaleBarcode::checkDigit($twelve), '2', 6, 'weight', 3);

                $this->assertNotNull($read);
                $this->assertSame(str_pad((string) $plu, 6, '0', STR_PAD_LEFT), $read['plu']);
                $this->assertSame(0, bccomp($read['value'], bcdiv((string) $grams, '1000', 3), 3), "ওজন ভুল: {$grams} গ্রাম");
            });
    }

    public function test_a_wrong_check_digit_never_reads(): void
    {
        $this->forAll(Generators::choose(0, 999999), Generators::choose(1, 99999), Generators::choose(1, 9))
            ->then(function (int $plu, int $grams, int $shift): void {
                $twelve = '2'.str_pad((string) $plu, 6, '0', STR_PAD_LEFT).str_pad((string) $grams, 5, '0', STR_PAD_LEFT);
                $wrong = (ScaleBarcode::checkDigit($twelve) + $shift) % 10;

                $this->assertNull(ScaleBarcode::parse($twelve.$wrong, '2', 6, 'weight', 3), 'ভুল যাচাই অঙ্কে ওজন পড়া হলো');
            });
    }

    public function test_other_codes_and_bad_layouts_are_not_scale_labels(): void
    {
        // ⓘ সাধারণ পণ্যের EAN-13 (সংকেত 8) — ওজনের লেবেল নয়
        $this->assertNull(ScaleBarcode::parse('8941100500018', '2', 6, 'weight', 3));
        // ⓘ শূন্য ওজন, ভুল দৈর্ঘ্য, অক্ষর, অচেনা রূপ, অঙ্কের যোগফল ১২ ছাড়ায়
        $zero = '203000500000';
        $this->assertNull(ScaleBarcode::parse($zero.ScaleBarcode::checkDigit($zero), '2', 6, 'weight', 3));
        $this->assertNull(ScaleBarcode::parse('203000501250', '2', 6, 'weight', 3));
        $this->assertNull(ScaleBarcode::parse('20300050125O8', '2', 6, 'weight', 3));
        $this->assertNull(ScaleBarcode::parse('2030005012508', '2', 6, 'volume', 3));
        $this->assertNull(ScaleBarcode::parse('2030005012508', '2', 11, 'weight', 3));
        $this->assertNull(ScaleBarcode::parse('2030005012508', '2', 6, 'weight', 6));
    }
}
