<?php

declare(strict_types=1);

namespace App\Modules\Sales\Services;

use App\Core\Services\SettingsService;

/**
 * ⭐ ওজনের মেশিনের ছাপা বারকোড (EAN-13, দোকানের নিজের সংকেত "2") — নমুনার "ওজনের মেশিন থেকে: 1.250 কেজি"।
 *
 * ── গড়ন (আন্তর্জাতিক চল; GS1 দোকানের ভেতরের ২০–২৯ সংকেত দোকানকেই ছেড়ে দিয়েছে) ─────
 *
 *     2 030005 01250 8
 *     │ │      │     └ যাচাই অঙ্ক (EAN-13)
 *     │ │      └ মান — গ্রামে ওজন (3 দশমিক → 1.250 কেজি), বা টাকায় দাম
 *     │ └ পণ্যের কোড (PLU) — পণ্যের `code`-এর সাথে মেলে (সামনের শূন্য বাদেও)
 *     └ সংকেত
 *
 * ⓘ ডিফল্ট = DIGI/Mettler মেশিনের সাধারণ রূপ: ১ + ৬ + ৫ + ১ = ১৩ অঙ্ক।
 *
 * দোকান ভেদে গড়ন বদলায় (মেশিনের সেটিং), তাই চারটা অংশই কোম্পানির সেটিং ([[Pos module.php]]):
 * সংকেত, কোডের অঙ্ক, মান ওজন না দাম, আর মানের দশমিক।
 *
 * ⛔ যাচাই অঙ্ক না মিললে কিছুই নয় — ভুল পড়া স্ক্যানে ভুল ওজন বসার চেয়ে "পাওয়া গেল না" ভালো।
 */
final class ScaleBarcode
{
    public const PREFIX = 'pos.scale.prefix';

    public const CODE_DIGITS = 'pos.scale.code_digits';

    public const VALUE = 'pos.scale.value';

    public const DECIMALS = 'pos.scale.decimals';

    public function __construct(private readonly SettingsService $settings) {}

    /**
     * কোম্পানির সেটিং ধরে পড়া।
     *
     * @return array{plu: string, kind: string, value: string}|null
     */
    public function read(string $scanned): ?array
    {
        return self::parse(
            $scanned,
            // ⓘ ডিফল্ট একটাই জায়গায় — [[Pos module.php]]-এর সেটিং-তালিকা (2 · 6 · weight · 3)। সেটিং না পেলে 0/'' → কিছুই পড়া হয় না (ভুল ওজনের চেয়ে "পাওয়া গেল না" ভালো)
            (string) $this->settings->get(self::PREFIX),
            (int) $this->settings->get(self::CODE_DIGITS),
            (string) $this->settings->get(self::VALUE),
            (int) $this->settings->get(self::DECIMALS),
        );
    }

    /**
     * গড়ন হাতে দিয়ে পড়া — সেটিং ছাড়া, তাই property test সরাসরি চালায়।
     *
     * @return array{plu: string, kind: string, value: string}|null `value` দশমিকসহ লেখা (যেমন "1.250")
     */
    public static function parse(string $scanned, string $prefix, int $codeDigits, string $kind, int $decimals): ?array
    {
        $code = trim($scanned);
        $valueDigits = 12 - strlen($prefix) - $codeDigits;

        if (preg_match('/^\d{13}$/', $code) !== 1
            || preg_match('/^\d{1,2}$/', $prefix) !== 1
            || $codeDigits < 1
            || $valueDigits < 1
            || $decimals < 0
            || $decimals > $valueDigits
            || ! in_array($kind, ['weight', 'price'], true)
            || ! str_starts_with($code, $prefix)
            || self::checkDigit(substr($code, 0, 12)) !== (int) $code[12]) {
            return null;
        }

        $plu = substr($code, strlen($prefix), $codeDigits);
        $raw = substr($code, strlen($prefix) + $codeDigits, $valueDigits);
        $value = $decimals === 0
            ? ltrim($raw, '0')
            : ltrim(substr($raw, 0, -$decimals), '0').'.'.substr($raw, -$decimals);

        if (str_starts_with($value, '.')) {
            $value = '0'.$value;
        }

        if ($value === '' || bccomp($value, '0', $decimals) <= 0) {
            return null;
        }

        return ['plu' => $plu, 'kind' => $kind, 'value' => $value];
    }

    /** EAN-13 যাচাই অঙ্ক — প্রথম ১২ অঙ্ক থেকে (ডান থেকে বিজোড় ঘরে ×3) */
    public static function checkDigit(string $twelve): int
    {
        // ⛔ ঠিক ১২টা অঙ্ক — ১৩ অঙ্কের পুরো কোড বা অক্ষর দিলে চুপচাপ ভুল যাচাই নয়, সোজা থামা
        if (preg_match('/^\d{12}$/', $twelve) !== 1) {
            throw new \InvalidArgumentException('A check digit is computed from exactly 12 digits.');
        }

        $sum = 0;

        for ($i = 0; $i < 12; $i++) {
            // ⓘ অঙ্কের মান = অক্ষরের সংকেত − '0'-এর সংকেত (উপরে শুধু অঙ্ক নিশ্চিত)
            $sum += (ord($twelve[$i]) - 48) * ($i % 2 === 0 ? 1 : 3);
        }

        return (10 - $sum % 10) % 10;
    }
}
