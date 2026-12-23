<?php

declare(strict_types=1);

namespace App\Core\Support;

/**
 * ⛔ Excel-এ খোলে এমন প্রতিটা ফাইলের একটা লেখার ঘর — সূত্র হয়ে চলে না (CSV/formula injection, OWASP)।
 *
 * ⓘ গ্রাহক, পণ্য, বিবরণ বা নোটে কেউ `=HYPERLINK(...)` বা `@SUM(...)` লিখে রাখলে, আমাদের CSV বা xlsx অন্য কারো Excel-এ
 *   খোলামাত্র সেটা সূত্র হয়ে চলত — ডাটাবেজে নিরীহ একটা নাম, স্প্রেডশিটে একটা প্রোগ্রাম। = + - @ TAB CR দিয়ে শুরু
 *   (সামনের ফাঁকা বাদ দিয়ে) লেখার সামনে একটা ' বসে, তাই Excel সেটাকে লেখা হিসেবেই পড়ে।
 * ⛔ অঙ্কের ঘর ছোঁয়া হয় না: int/float/null কখনো নয়, আর খালি একটা ঋণাত্মক সংখ্যা ("-500.00", "-1,23,456.00", "-12.5%")
 *   লেখা হলেও নয় — নইলে Excel-এ যোগ হত না ([[ANegativeAmountBecameTextInTheFileTest]])। "-" এর পরে অন্য কিছু থাকলে আটকায়।
 * ⓘ সব রপ্তানি এখান দিয়েই যায় — তালিকা/রিপোর্ট ([[ListExport]]), নমুনা ও ভুল সারির ফাইল ([[ImportRunner]]), ব্যাংক ফাইল,
 *   আর হাতে লেখা প্রতিটা fputcsv ([[EveryExportWritesItsTextThroughOneGuardTest]])।
 */
final class SpreadsheetCell
{
    /** Excel/LibreOffice এই অক্ষরে শুরু হওয়া ঘরকে সূত্র ধরে; TAB/CR-এ কিছু সংস্করণ অক্ষরটা ফেলে পরেরটাকে সূত্র বানায় */
    private const TRIGGERS = "=+-@\t\r";

    /** একটা লেখার ঘর, দরকার হলে সামনে ' */
    public static function text(?string $value): string
    {
        $value = (string) $value;
        $first = ltrim($value, ' ');

        if ($first === '' || ! str_contains(self::TRIGGERS, $first[0])) {
            return $value;
        }

        if (preg_match('/^-[0-9][0-9,]*(\.[0-9]+)?%?\z/', $first) === 1) {
            return $value;
        }

        return "'".$value;
    }

    /**
     * ফোনের ঘর — "+880 1711 450921"-এর মতো কেবল অঙ্ক আর ফাঁকা হলে যেমন আছে (সূত্র হয়ে কিছু চালাতে পারে না, আর ' বসলে
     *   নম্বরটা ভাঙা দেখায়); অন্য কিছু থাকলে [[text()]]-এর একই পাহারা।
     */
    public static function phone(?string $value): string
    {
        $value = (string) $value;

        return preg_match('/^\+?[0-9 ]+$/', $value) === 1 ? $value : self::text($value);
    }

    /**
     * পুরো একটা সারি — লেখা পাহারায়, অঙ্ক (int/float/bool/null) যেমন আছে।
     *
     * @param  array<array-key, mixed>  $cells
     * @return array<array-key, mixed>
     */
    public static function row(array $cells): array
    {
        return array_map(fn ($v) => is_string($v) ? self::text($v) : $v, $cells);
    }

    /**
     * ⓘ আমাদেরই নামানো নমুনা ফেরত এলে — [[text()]]-এর বসানো ' তুলে আসল লেখা (নইলে "+Plus" নাম আবার ঢুকে হত "'+Plus")।
     */
    public static function unguard(string $value): string
    {
        if (strlen($value) < 2 || $value[0] !== "'") {
            return $value;
        }

        $rest = ltrim(substr($value, 1), ' ');

        return $rest !== '' && str_contains(self::TRIGGERS, $rest[0]) ? substr($value, 1) : $value;
    }
}
