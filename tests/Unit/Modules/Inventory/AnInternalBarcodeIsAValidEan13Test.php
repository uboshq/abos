<?php

declare(strict_types=1);

namespace Tests\Unit\Modules\Inventory;

use App\Modules\Inventory\Support\InternalBarcode;
use PHPUnit\Framework\TestCase;

/** ⭐ "বারকোড বানান"-এর কোড বৈধ EAN-13 — ছাপলে স্ক্যানার পড়ে (মালিক, ১৯ ডিসেম্বর ২০২৬) */
final class AnInternalBarcodeIsAValidEan13Test extends TestCase
{
    public function test_the_check_digit_matches_known_codes(): void
    {
        $this->assertTrue(InternalBarcode::isEan13('6931026054910'));
        $this->assertTrue(InternalBarcode::isEan13('4006381333931'));
        $this->assertSame(1, InternalBarcode::checkDigit('400638133393'));
        $this->assertFalse(InternalBarcode::isEan13('6931026054911'));
        $this->assertFalse(InternalBarcode::isEan13('PRD-0004'));
        $this->assertFalse(InternalBarcode::isEan13('123456789012'));
    }

    public function test_the_internal_prefix_stays_clear_of_the_scale_codes(): void
    {
        $this->assertSame('20', InternalBarcode::PREFIX);
    }
}
