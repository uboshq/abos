<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Core\Support\Money;
use PHPUnit\Framework\TestCase;

/**
 * ⭐ ১৯ ডিসেম্বর ২০২৬ — [[Money::jsonNumber()]]: বাইরের JSON-এর সংখ্যা, bcmath-এ গোল করে তারপর একবার রূপ বদল।
 *
 * ⓘ যা ধরে: পূর্ণ অঙ্ক int (১৫০০.০০ → 1500), ভগ্নাংশ float, আধা ঘর উপরে গোল, ঋণাত্মক, শূন্য আর null, পরিমাণে ৪ ঘর;
 *   আর JSON-এ যা যায় তা স্ট্রিং নয়, সংখ্যা।
 */
final class MoneyGivesAJsonNumberOnlyOnTheWayOutTest extends TestCase
{
    public function test_a_whole_amount_goes_out_as_an_int_and_a_fraction_as_a_number(): void
    {
        $this->assertSame(1500, Money::jsonNumber('1500.00'));
        $this->assertSame(1500, Money::jsonNumber(1500));
        $this->assertSame(1234.5, Money::jsonNumber('1234.5000'));
        $this->assertSame(1.24, Money::jsonNumber('1.235'));
        $this->assertSame(-1.24, Money::jsonNumber('-1.235'));
        $this->assertSame(0, Money::jsonNumber(null));
        $this->assertSame(0, Money::jsonNumber('-0.004'));
        $this->assertSame(2.5, Money::jsonNumber('2.5000', 4));
        $this->assertSame(0.1235, Money::jsonNumber('0.12345', 4));
    }

    public function test_the_json_carries_numbers_not_strings(): void
    {
        $this->assertSame('{"cod_amount":1500,"price":99.5}', json_encode(['cod_amount' => Money::jsonNumber('1500.00'), 'price' => Money::jsonNumber('99.50')]));
    }
}
