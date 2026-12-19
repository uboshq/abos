<?php

declare(strict_types=1);

namespace App\Core\Support;

/**
 * ⭐ স্টিকারের এক লাইনের লেখা আঁটানো — অক্ষর গুনে মাপ (মালিক, MRG, ২০ ডিসেম্বর ২০২৬: QR স্টিকারে "MR. GADGET CITY" দুই লাইনে ভেঙেছিল)।
 *
 * ⓘ PDF বানায় mPDF, ব্রাউজার নয় — তাই "আঁটো" হিসাবটা এখানেই: লেখার চওড়া = প্রতিটা অক্ষরের চওড়া (em) × মাপ + অক্ষরের ফাঁক।
 *   চওড়াগুলো HindSiliguri Bold-এর আসল মাপ (mPDF-এর `GetStringWidth` দিয়ে মাপা, ASCII ৩২–১২৬); বাংলা বা অন্য হরফে গড় ০.৬৫ em।
 * ⓘ নিয়ম: সবচেয়ে বড় মাপ (নকশার "done" মাপ) থেকে নামে, `$minPt`-এর নিচে নয়; তারপরও না ধরলে অক্ষরের ফাঁক কমে (০ পেরিয়ে
 *   সামান্য ঘন পর্যন্ত, -০.১mm)। এরপরও না ধরলে লাইনটা কিনারে কাটে (ছাপার নকশার overflow) — নাম দুই লাইনে ভাঙে না।
 */
final class LabelText
{
    /** HindSiliguri Bold — ASCII ৩২ (ফাঁকা) থেকে ১২৬ (~), em-এ */
    private const WIDTHS = [
        0.25, 0.289, 0.387, 0.757, 0.514, 0.973, 0.742, 0.202, 0.338, 0.338, 0.508, 0.589, 0.294, 0.357, 0.258, 0.464,
        0.547, 0.38, 0.501, 0.483, 0.562, 0.5, 0.537, 0.48, 0.545, 0.533, 0.286, 0.294, 0.589, 0.589, 0.589, 0.458,
        0.977, 0.69, 0.605, 0.613, 0.683, 0.544, 0.506, 0.706, 0.686, 0.304, 0.392, 0.662, 0.488, 0.893, 0.697, 0.736,
        0.563, 0.741, 0.614, 0.514, 0.544, 0.668, 0.659, 0.971, 0.663, 0.643, 0.621, 0.363, 0.464, 0.363, 0.491, 0.546,
        0.5, 0.516, 0.611, 0.469, 0.611, 0.533, 0.346, 0.585, 0.58, 0.276, 0.274, 0.548, 0.276, 0.859, 0.58, 0.567,
        0.611, 0.611, 0.37, 0.436, 0.386, 0.58, 0.536, 0.806, 0.526, 0.532, 0.479, 0.38, 0.28, 0.38, 0.654,
    ];

    private const OTHER = 0.65;

    /** ১pt কত মিমি */
    private const PT = 25.4 / 72;

    /** সবচেয়ে ঘন অক্ষরের ফাঁক (mm) — এর বেশি চাপলে অক্ষর গায়ে লাগে */
    private const TIGHTEST = -0.1;

    /** লেখার চওড়া মিমিতে — `$pt` মাপে, অক্ষরের মাঝে `$spacingMm` ফাঁকসহ */
    public static function width(string $text, float $pt, float $spacingMm = 0.0): float
    {
        $chars = mb_str_split($text);
        if ($chars === []) {
            return 0.0;
        }

        return self::em($chars) * $pt * self::PT + (count($chars) - 1) * $spacingMm;
    }

    /**
     * এক লাইনে আঁটে এমন মাপ আর অক্ষরের ফাঁক — আর লেখা নিজে (সবচেয়ে ছোট মাপ আর সবচেয়ে ঘন ফাঁকেও না ধরলে শেষ থেকে ছাঁটা;
     * ⓘ mPDF সরু ঘরে `white-space: nowrap` মানে না, তাই না ছাঁটলে দুই লাইনে ভাঙত)।
     *
     * @return array{pt: float, spacing: float, text: string}
     */
    public static function fit(string $text, float $widthMm, float $maxPt, float $minPt = 5.0, float $spacingMm = 0.2): array
    {
        $chars = mb_str_split($text);
        $n = count($chars);
        if ($n === 0 || self::width($text, $maxPt, $spacingMm) <= $widthMm) {
            return ['pt' => $maxPt, 'spacing' => $spacingMm, 'text' => $text];
        }
        $em = self::em($chars);
        $gaps = max(1, $n - 1);

        // ⓘ আগে মাপ নামে (ফাঁক যেমন ছিল), দশমিকের এক ঘরে নিচের দিকে কাটা
        $pt = floor((($widthMm - $gaps * $spacingMm) / ($em * self::PT)) * 10) / 10;
        if ($pt >= $minPt) {
            return ['pt' => min($maxPt, $pt), 'spacing' => $spacingMm, 'text' => $text];
        }

        // ⓘ সবচেয়ে ছোট মাপেও না ধরলে ফাঁক কমে
        $spacing = max(self::TIGHTEST, min($spacingMm, floor((($widthMm - $em * $minPt * self::PT) / $gaps) * 100) / 100));

        // ⓘ তাও না ধরলে শেষ থেকে ছাঁটা — শেষের ফাঁকা বাদ
        while (count($chars) > 1 && self::width(implode('', $chars), $minPt, $spacing) > $widthMm) {
            array_pop($chars);
        }

        return ['pt' => $minPt, 'spacing' => $spacing, 'text' => rtrim(implode('', $chars))];
    }

    /** @param list<string> $chars */
    private static function em(array $chars): float
    {
        $em = 0.0;
        foreach ($chars as $c) {
            $code = mb_ord($c);
            $em += $code >= 32 && $code <= 126 ? self::WIDTHS[$code - 32] : self::OTHER;
        }

        return $em;
    }
}
