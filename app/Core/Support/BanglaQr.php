<?php

declare(strict_types=1);

namespace App\Core\Support;

use InvalidArgumentException;

/**
 * ⭐ বাংলা QR — বিলপ্রতি টাকাসহ QR (মালিক, ১২ ডিসেম্বর ২০২৬: "সবভাবেই যাতে করা যায়"; ধাপ খ)।
 *
 * ⓘ বাংলাদেশ ব্যাংকের বাংলা QR = EMVCo Merchant-Presented QR (PSD সার্কুলার ১, ৬ জানুয়ারি ২০২১)। লেখাটা TLV: দুই অঙ্কের
 *   ট্যাগ, দুই অঙ্কের দৈর্ঘ্য, তারপর মান; শেষে ট্যাগ 63 = CRC-16/CCITT-FALSE (বহুপদী 0x1021, শুরু 0xFFFF), "6304" সহ গোটা
 *   লেখার উপর।
 * ⓘ ব্যাংকের ছাপানো (স্থির) QR-টাই ভিত্তি — ব্যাংক, মার্চেন্ট আর হিসাবের ট্যাগ (26–51) যেমন আছে তেমন থাকে, কেবল:
 *   01 = "12" (প্রতি লেনদেনে নতুন), 54 = টাকার অঙ্ক, 62/01 = বিল নম্বর, আর 63 নতুন করে গোনা।
 * ⛔ টাকা কেবল টাকায় (53 = "050") আর দেশ বাংলাদেশ (58 = "BD") — অন্য মুদ্রার QR-এ অঙ্ক বসালে গ্রাহক অন্য অঙ্ক দিতেন।
 * ⛔ ভাঙা CRC-র QR থেকে কিছু বানানো হয় না — ভুল টুকে রাখা QR-এ টাকা অন্য কোথাও যেতে পারত।
 * ⓘ কোরে, কারণ এটা কেবল একটা লেখার নিয়ম, কোনো মডিউলের নাম জানে না — পেমেন্ট পদ্ধতি (MasterData) রাখার সময় ব্যাংকের QR
 *   যাচাই করে, কাউন্টার (Sales) বিলের QR বানায়; দুজনেই এক নিয়ম পড়ে।
 */
final class BanglaQr
{
    /** @return array<int|string, string> ট্যাগ → মান, লেখার ক্রমে (ⓘ PHP "53"-এর মতো অঙ্কের চাবিকে int বানায়, "00" থাকে string) */
    public static function parse(string $payload): array
    {
        $payload = trim($payload);
        $fields = [];
        $at = 0;
        $length = strlen($payload);

        while ($at < $length) {
            if ($at + 4 > $length) {
                throw new InvalidArgumentException('bangla_qr.broken');
            }

            $tag = substr($payload, $at, 2);
            $size = substr($payload, $at + 2, 2);

            if (! ctype_digit($tag) || ! ctype_digit($size) || $at + 4 + (int) $size > $length || isset($fields[$tag])) {
                throw new InvalidArgumentException('bangla_qr.broken');
            }

            $fields[$tag] = substr($payload, $at + 4, (int) $size);
            $at += 4 + (int) $size;
        }

        if (! isset($fields['63']) || (string) array_key_last($fields) !== '63' || strlen($fields['63']) !== 4) {
            throw new InvalidArgumentException('bangla_qr.no_crc');
        }

        if (strtoupper($fields['63']) !== self::crc(substr($payload, 0, -4))) {
            throw new InvalidArgumentException('bangla_qr.bad_crc');
        }

        return $fields;
    }

    /**
     * স্থির QR থেকে এই বিলের QR — অঙ্ক আর বিল নম্বরসহ।
     *
     * @param  string  $amount  টাকা, দুই দশমিক পর্যন্ত (যেমন "44839" বা "12345.67")
     */
    public static function forBill(string $static, string $amount, string $billNo): string
    {
        $fields = self::assertTakaQr($static);

        if (! preg_match('/^\d{1,10}(\.\d{1,2})?$/', $amount) || bccomp($amount, '0', 2) <= 0) {
            throw new InvalidArgumentException('bangla_qr.bad_amount');
        }

        $billNo = trim($billNo);
        if ($billNo === '' || strlen($billNo) > 25 || ! preg_match('/^[\x20-\x7E]+$/', $billNo)) {
            throw new InvalidArgumentException('bangla_qr.bad_bill_no');
        }

        // ⓘ অঙ্ক: শেষের শূন্য ছাঁটা নয় — "100.50" যেমন, "100" যেমন; ব্যাংকের অ্যাপ দুটোই পড়ে
        $fields['01'] = '12';
        $fields['54'] = $amount;

        $extra = isset($fields['62']) ? self::parseInner($fields['62']) : [];
        $extra['01'] = $billNo;
        ksort($extra, SORT_STRING);
        $fields['62'] = self::join($extra);

        // ⓘ ব্যাংকের ট্যাগের ক্রম যেমন ছিল তেমন (EMVCo: কেবল 00 প্রথমে আর 63 শেষে বাঁধা); নতুন 54/62 শেষে, 63-এর আগে
        unset($fields['63']);

        $body = self::join($fields).'6304';

        return $body.self::crc($body);
    }

    /**
     * ব্যাংকের ছাপানো QR-টা কি এমন, যা থেকে বিলের QR বানানো যায় — অক্ষত (CRC মেলে), টাকায়, বাংলাদেশে।
     *
     * ⓘ পেমেন্ট পদ্ধতিতে QR রাখার সময়ই এটা চলে — যাতে ভুল টোকা QR কাউন্টারে বিলের সময় নয়, রাখার দিনই ধরা পড়ে।
     *
     * @return array<int|string, string>
     */
    public static function assertTakaQr(string $payload): array
    {
        $fields = self::parse($payload);

        if (($fields['53'] ?? null) !== '050' || ($fields['58'] ?? null) !== 'BD') {
            throw new InvalidArgumentException('bangla_qr.not_taka');
        }

        return $fields;
    }

    /** QR-এ যে অঙ্ক আর বিল নম্বর লেখা — গ্রাহকের পর্দায় দেখানোর আগে মিলিয়ে নিতে */
    public static function amountOf(string $payload): ?string
    {
        return self::parse($payload)['54'] ?? null;
    }

    public static function billNoOf(string $payload): ?string
    {
        $fields = self::parse($payload);

        return isset($fields['62']) ? (self::parseInner($fields['62'])['01'] ?? null) : null;
    }

    /** CRC-16/CCITT-FALSE, চার অক্ষরের বড় হাতের হেক্স */
    public static function crc(string $data): string
    {
        $crc = 0xFFFF;

        for ($i = 0, $n = strlen($data); $i < $n; $i++) {
            $crc ^= ord($data[$i]) << 8;

            for ($bit = 0; $bit < 8; $bit++) {
                $crc = ($crc & 0x8000) !== 0 ? (($crc << 1) ^ 0x1021) & 0xFFFF : ($crc << 1) & 0xFFFF;
            }
        }

        return sprintf('%04X', $crc);
    }

    /** @return array<int|string, string> */
    private static function parseInner(string $value): array
    {
        $fields = [];
        $at = 0;

        while ($at < strlen($value)) {
            $tag = substr($value, $at, 2);
            $size = substr($value, $at + 2, 2);

            if (! ctype_digit($tag) || ! ctype_digit($size) || $at + 4 + (int) $size > strlen($value)) {
                throw new InvalidArgumentException('bangla_qr.broken');
            }

            $fields[$tag] = substr($value, $at + 4, (int) $size);
            $at += 4 + (int) $size;
        }

        return $fields;
    }

    /** @param  array<int|string, string>  $fields */
    private static function join(array $fields): string
    {
        $out = '';

        foreach ($fields as $tag => $value) {
            if (strlen($value) > 99) {
                throw new InvalidArgumentException('bangla_qr.too_long');
            }

            $out .= sprintf('%02d%02d%s', (int) $tag, strlen($value), $value);
        }

        return $out;
    }
}
