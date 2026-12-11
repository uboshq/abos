<?php

declare(strict_types=1);

namespace Tests\Unit\Sales;

use App\Modules\Sales\Support\BanglaQr;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;

/**
 * ⭐ বাংলা QR ধাপ খ — ব্যাংকের স্থির QR থেকে বিলপ্রতি টাকাসহ QR (মালিক, ১২ ডিসেম্বর ২০২৬: "সবভাবেই যাতে করা যায়")।
 *
 * ⓘ নিচের স্থির QR বানানো (কোনো আসল মার্চেন্টের নয়), কিন্তু গড়ন বাংলা QR-এর: 00, 01, 26 (মার্চেন্টের হিসাব), 52, 53=050,
 *   58=BD, 59, 60, 62/07 (টার্মিনাল), 63।
 *
 * ভাঙার উপায় (প্রতিটা একটা পরীক্ষা লাল করে):
 * - [[BanglaQr::crc()]]-এর শুরু 0xFFFF না দিয়ে 0 দিলে — "123456789" → 29B1 লাল।
 * - [[BanglaQr::forBill()]]-এ 01 = "12" না বসালে — ধর্মের পরীক্ষা লাল।
 * - 62-এর পুরনো উপ-ট্যাগ ফেলে দিলে — টার্মিনালের ট্যাগ লাল।
 * - [[BanglaQr::parse()]]-এ CRC না মেলালে — এক অক্ষর বদলের পরীক্ষা লাল।
 */
final class ABanglaQrCarriesTheBillsOwnAmountTest extends TestCase
{
    /** @param  array<string, string>  $fields */
    private static function tlv(array $fields): string
    {
        $out = '';
        foreach ($fields as $tag => $value) {
            $out .= sprintf('%02d%02d%s', (int) $tag, strlen($value), $value);
        }

        return $out;
    }

    private static function shopQr(string $currency = '050'): string
    {
        $body = self::tlv([
            '00' => '01',
            '01' => '11',
            '26' => self::tlv(['00' => 'bd.gov.bb.banglaqr', '01' => '1234567890', '02' => '0001112223334']),
            '52' => '5732',
            '53' => $currency,
            '58' => 'BD',
            '59' => 'ADI GADGET SHOP',
            '60' => 'DHAKA',
            '62' => self::tlv(['07' => 'POS1']),
        ]).'6304';

        return $body.BanglaQr::crc($body);
    }

    public function test_the_check_sum_is_crc16_ccitt_false(): void
    {
        // ⓘ CRC-16/CCITT-FALSE-এর প্রকাশিত যাচাই-মান
        $this->assertSame('29B1', BanglaQr::crc('123456789'));
        $this->assertSame('FFFF', BanglaQr::crc(''));
    }

    /** ধর্ম: যেকোনো অঙ্ক আর বিল নম্বরে — QR পড়লে সেই অঙ্ক আর নম্বরই ফেরে, মার্চেন্টের ট্যাগ অটুট, CRC খাঁটি */
    public function test_any_amount_and_bill_number_come_back_as_written(): void
    {
        mt_srand(20261212);
        $shop = BanglaQr::parse(self::shopQr());

        for ($i = 0; $i < 300; $i++) {
            $amount = (string) mt_rand(1, 9_999_999);
            if ($i % 3 === 1) {
                $amount .= '.'.mt_rand(0, 9);
            } elseif ($i % 3 === 2) {
                $amount .= '.'.str_pad((string) mt_rand(0, 99), 2, '0', STR_PAD_LEFT);
            }
            $bill = 'POS-'.mt_rand(1, 9).'-'.mt_rand(1, 999999);

            $qr = BanglaQr::forBill(self::shopQr(), $amount, $bill);
            $read = BanglaQr::parse($qr);

            $this->assertSame([$amount, $bill], [BanglaQr::amountOf($qr), BanglaQr::billNoOf($qr)], "⛔ {$amount}/{$bill} ফিরল না।");
            $this->assertSame('12', $read['01'], '⛔ প্রতি লেনদেনের QR "12" নয় — ব্যাংকের অ্যাপ একই QR আবার নিতে পারত।');
            foreach (['26', '52', '53', '58', '59', '60'] as $tag) {
                $this->assertSame($shop[$tag], $read[$tag], "⛔ মার্চেন্টের ট্যাগ {$tag} বদলে গেল — টাকা অন্য হিসাবে যেত।");
            }
            $this->assertSame('00', (string) array_key_first($read), '⛔ 00 প্রথমে নয়।');
            $this->assertSame('63', (string) array_key_last($read), '⛔ 63 শেষে নয়।');
        }
    }

    public function test_the_terminal_tag_the_bank_printed_stays(): void
    {
        $qr = BanglaQr::forBill(self::shopQr(), '44839', 'POS-1-3307');

        $this->assertStringContainsString(self::tlv(['01' => 'POS-1-3307', '07' => 'POS1']), BanglaQr::parse($qr)['62']);
    }

    public function test_one_changed_character_anywhere_is_caught(): void
    {
        $qr = BanglaQr::forBill(self::shopQr(), '44839.50', 'POS-1-3307');

        for ($at = 0; $at < strlen($qr); $at++) {
            $bent = $qr;
            $bent[$at] = $qr[$at] === '9' ? '8' : '9';

            try {
                BanglaQr::parse($bent);
                $this->fail("⛔ অবস্থান {$at}-এ বদলানো QR ধরা পড়ল না।");
            } catch (InvalidArgumentException) {
                $this->addToAssertionCount(1);
            }
        }
    }

    public function test_what_cannot_become_a_bill_qr_is_refused(): void
    {
        $cases = [
            'dollar QR' => [self::shopQr('840'), '100', 'POS-1-1', 'bangla_qr.not_taka'],
            'zero' => [self::shopQr(), '0', 'POS-1-1', 'bangla_qr.bad_amount'],
            'minus' => [self::shopQr(), '-5', 'POS-1-1', 'bangla_qr.bad_amount'],
            'three decimals' => [self::shopQr(), '1.234', 'POS-1-1', 'bangla_qr.bad_amount'],
            'words' => [self::shopQr(), 'ten', 'POS-1-1', 'bangla_qr.bad_amount'],
            'long bill no' => [self::shopQr(), '100', str_repeat('9', 26), 'bangla_qr.bad_bill_no'],
            'bengali bill no' => [self::shopQr(), '100', 'বিল-১', 'bangla_qr.bad_bill_no'],
            'broken check' => [substr(self::shopQr(), 0, -4).'0000', '100', 'POS-1-1', 'bangla_qr.bad_crc'],
            'cut short' => [substr(self::shopQr(), 0, 30), '100', 'POS-1-1', 'bangla_qr.broken'],
        ];

        foreach ($cases as $name => [$static, $amount, $bill, $why]) {
            try {
                BanglaQr::forBill($static, $amount, $bill);
                $this->fail("⛔ {$name}: QR বানানো হয়ে গেল।");
            } catch (InvalidArgumentException $e) {
                $this->assertSame($why, $e->getMessage(), "⛔ {$name}: ভুল কারণে থামল।");
            }
        }
    }
}
