<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Core\Support\Barcode;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;

/**
 * ⛔ MRG, ২০ ডিসেম্বর ২০২৬ (মালিক): ছাপা লেবেল স্ক্যানারে পড়ত না। কারণ: প্রতিটা কোড Code 128-B-তে, আর ৩৮×২৫ স্টিকারে ১৩ অঙ্কের কোডের
 *   সবচেয়ে সরু দাগ ০.১৮৪mm = ২০৩ dpi-তে ১.৪৭ ডট — কোনো দাগ ১ ডট, কোনোটা ২ ডট ছাপে, চওড়ার অনুপাত ভাঙে (zxing দিয়ে ২০৩ dpi-র
 *   ছবিতে মাপা: আগে পড়ে না, পরে সব পড়ে)।
 *
 * এখন: বৈধ EAN-13/EAN-8 → EAN (নিজেদের আঁকা, GS1-এর ছক); বাকি সব Code 128 — সংখ্যা জোড়ায় (Code C); সবচেয়ে সরু দাগ পূর্ণ ডটে (০.২৫mm)।
 * এই পরীক্ষা চেক-ডিজিট, ধরন বাছাই, প্রতিটা ছক আর দাগের মাপ ধরে রাখে।
 */
final class ALabelBarcodeReadsOnATwoHundredDotPrinterTest extends TestCase
{
    public function test_the_gs1_check_digit(): void
    {
        $this->assertSame(1, Barcode::eanCheckDigit('400638133393'));
        $this->assertSame(5, Barcode::eanCheckDigit('001234567890'));
        $this->assertSame(0, Barcode::eanCheckDigit('693102605491'));
        $this->assertSame(4, Barcode::eanCheckDigit('9638507'), 'EAN-8-এর একই নিয়ম');
    }

    public function test_a_valid_ean_is_drawn_as_ean_and_a_wrong_check_digit_is_not(): void
    {
        $this->assertSame('EAN13', Barcode::kind('6931026054910'));
        $this->assertSame('EAN13', Barcode::kind(' 4006381333931 '), 'দুই পাশের ফাঁকা বাদ');
        $this->assertSame('EAN8', Barcode::kind('96385074'));
        // ⓘ ভুল চেক-ডিজিটের ১৩ অঙ্ক EAN-এ আঁকলে স্ক্যানে অন্য নম্বর আসত — Code 128-এ হুবহু
        $this->assertSame('C128', Barcode::kind('6931026054911'));
        $this->assertSame('C128', Barcode::kind('12345678'));
        $this->assertSame('C128', Barcode::kind('123456789012'));
        $this->assertSame('C128', Barcode::kind('PRD-0004'));
    }

    public function test_the_ean_modules_follow_the_gs1_tables(): void
    {
        // ⓘ আলাদা করে লেখা আরেকটা এনকোডার (L, G = R-এর উল্টো ক্রম, R = L-এর উল্টো রং) একই ঘর দেয়; zxing দুটোই পড়ে
        $this->assertSame('10100011010100111010111101111010001001011001101010100001010000101000010111010010000101100110101',
            Barcode::eanModules('4006381333931'));
        $this->assertSame('1010001011010111101111010110111010101001110111001010001001011100101', Barcode::eanModules('96385074'));

        $m = Barcode::eanModules('6931026054910');
        $this->assertSame(95, strlen($m));
        $this->assertSame('101', substr($m, 0, 3), 'শুরুর গার্ড');
        $this->assertSame('01010', substr($m, 45, 5), 'মাঝের গার্ড');
        $this->assertSame('101', substr($m, -3), 'শেষের গার্ড');

        $this->expectException(InvalidArgumentException::class);
        Barcode::eanModules('6931026054911');
    }

    public function test_digits_go_two_to_a_symbol(): void
    {
        $this->assertSame([105, 12, 34, 56, 78, 100, 25], Barcode::symbols('123456789'), 'বিজোড়: শেষ অঙ্ক Code B-তে');
        $this->assertSame([105, 21, 0, 0, 12, 34, 56], Barcode::symbols('210000123456'));
        $this->assertSame([105, 89, 1, 23, 45, 67, 89, 100, 17], Barcode::symbols('8901234567891'));
        $this->assertSame([104, 48, 50, 36, 13, 99, 0, 4], Barcode::symbols('PRD-0004'), 'শেষের ৪ অঙ্ক Code C-তে');
        $this->assertSame([104, 33, 34, 13, 99, 12, 34, 56, 78, 90], Barcode::symbols('AB-1234567890'));
        $this->assertSame([104, 52, 13, 48, 50, 36, 13, 16, 17], Barcode::symbols('T-PRD-01'), 'দুই অঙ্কে বদলানো লাভ নয়');
        $this->assertSame([104, 33, 17, 18, 19, 20, 34], Barcode::symbols('A1234B'), 'মাঝের ৪ অঙ্কে বদল লাভ নয় (৬ লাগে)');
        $this->assertSame([104, 33, 17, 99, 23, 45, 67, 100, 34], Barcode::symbols('A1234567B'), 'মাঝের বিজোড় সারি: প্রথম অঙ্ক B-তে');
    }

    public function test_the_code128_check_symbol(): void
    {
        // 105 + 12·1 + 34·2 + 56·3 + 78·4 + 100·5 + 25·6 = 1315; 1315 mod 103 = 79 → ছক 134111, তারপর থামা 2331112
        $bars = Barcode::bars('123456789');
        $this->assertSame([1, 3, 4, 1, 1, 1], array_slice($bars, -13, 6));
        $this->assertSame([2, 3, 3, 1, 1, 1, 2], array_slice($bars, -7));
        $this->assertSame([2, 1, 1, 2, 3, 2], array_slice($bars, 0, 6), 'স্টার্ট-C');
    }

    public function test_bengali_digits_are_refused_not_dropped(): void
    {
        $this->expectException(InvalidArgumentException::class);
        Barcode::symbols('৬৯৩১০২৬০৫৪৯১০');
    }

    public function test_the_narrowest_bar_is_whole_printer_dots(): void
    {
        $this->assertSame(0.25, Barcode::moduleWidth(0.33, 34.2, 113), '৩৮×২৫-এ EAN-13: ২ ডট');
        $this->assertSame(0.375, Barcode::moduleWidth(0.4, 100, 50), 'জায়গা থাকলে চাওয়া মাপের নিচের পূর্ণ ডট');
        $this->assertSame(0.25, Barcode::moduleWidth(0.3, 34.2, 131), 'চাওয়া ০.৩ — ২ ডটে নামে, ২.৪-এ নয়');
        // ⓘ ২ ডটে না ধরলে পূর্ণ ১ ডট, ভগ্নাংশ নয় — ১.৫৬ ডটের দাগ ২০৩ dpi-তে পড়া যেত না (৩৮×২৫-এ ১২ অক্ষরের সিরিয়াল, ২০ ডিসেম্বর)
        $this->assertSame(0.125, Barcode::moduleWidth(0.33, 26.6, 120), 'ছোট জায়গায় ১ ডট');
        $this->assertEqualsWithDelta(0.1125, Barcode::moduleWidth(0.33, 13.5, 120), 0.0001, '১ ডটও না ধরলে যতটুকু ধরে — কিনার ছাড়ায় না');
    }

    public function test_a_38_by_25_sticker_draws_each_code_at_two_dots(): void
    {
        $width = 38 - 2; // ⓘ স্টিকার থেকে দুই পাশের ১mm মার্জিন বাদ ([[print.labels]])

        $ean = Barcode::pdf('6931026054910', $width, 6.5);
        $this->assertStringStartsWith('<img src="data:image/svg+xml;base64,', $ean);
        preg_match('/base64,([^"]+)"/', $ean, $b64);
        $svg = (string) base64_decode($b64[1], true);
        preg_match_all('/width="([\d.]+)" height/', $svg, $w);
        foreach ($w[1] as $bar) {
            $this->assertEqualsWithDelta(0, fmod((float) $bar, 0.25), 1e-6, "দাগ {$bar}mm — ০.২৫-এর গুণিতক নয়");
        }
        $this->assertStringNotContainsString('<text', $svg, 'নম্বর দাগের ভেতরে নয় — লেবেলের নিজের সারিতে');

        $code = Barcode::pdf('8901234567891', $width, 6.5);
        $this->assertStringContainsString('code="105 89 1 23 45 67 89 100 17" type="C128RAW"', $code);
        preg_match('/size="([\d.]+)"/', $code, $size);
        $this->assertEqualsWithDelta(0.25, (float) $size[1] * 0.381, 0.0001, 'Code 128-এ সবচেয়ে সরু দাগ ২ ডট');
        $this->assertLessThanOrEqual($width, (array_sum(Barcode::bars('8901234567891')) + 8) * (float) $size[1] * 0.381);

        // ⭐ পিসের স্টিকার (MRG, ২০ ডিসেম্বর): ১৫ অঙ্কের IMEI — Code C, শেষ অঙ্ক B-তে, ২ ডটে; অক্ষরের সিরিয়াল Code B
        $imei = Barcode::pdf('356938035643809', $width, 6.5);
        $this->assertStringContainsString('code="105 35 69 38 3 56 43 80 100 25" type="C128RAW"', $imei);
        preg_match('/size="([\d.]+)"/', $imei, $size);
        $this->assertEqualsWithDelta(0.25, (float) $size[1] * 0.381, 0.0001, '৩৮×২৫-এ IMEI ২ ডটে');
        $this->assertStringContainsString('code="104 35 16 18 56 43 17 33 34 42 39 21 40" type="C128RAW"', Barcode::pdf('C02XK1ABJG5H', $width, 6.5));
    }
}
