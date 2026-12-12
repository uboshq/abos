<?php

declare(strict_types=1);

namespace App\Modules\Pos\Support;

/**
 * ⭐ ক্রেতার দিকের ডিসপ্লেতে যা যায় — কেবল এই কয়টা ঘর, আর কিছুই নয় (মালিক, ১২ ডিসেম্বর ২০২৬, ক্রেতার ডিসপ্লের নমুনা "ওকে")।
 *
 * ── ⛔ কেন সাদা তালিকা ───────────────────────────────────────────────
 * কাউন্টার তার পুরো কার্ট পাঠালে তাতে কেনা দাম, লাভ, মজুদ বা ক্রেতার পুরনো বাকিও থাকতে পারে — আর ডিসপ্লেটা পাশের
 * লোকের চোখের সামনে। ⓘ তাই এখানে জানা ঘর ছাড়া সব ফেলে দেওয়া হয়; কাউন্টারের কোড ভুল করে বেশি পাঠালেও পর্দায় ওঠে না।
 * ⓘ লেখা ছোট করা, সারি আর ভাগের সীমা — একটা ভুল অনুরোধ ক্যাশ ভরে ফেলতে পারে না।
 */
final class CustomerDisplayState
{
    public const PHASES = ['sale', 'paid', 'idle'];

    public const MAX_LINES = 80;

    public const MAX_PARTS = 6;

    /**
     * @param  array<mixed>  $raw
     * @return array<string, mixed>
     */
    public static function clean(array $raw): array
    {
        $phase = in_array($raw['phase'] ?? null, self::PHASES, true) ? $raw['phase'] : 'idle';

        if ($phase === 'idle') {
            return ['phase' => 'idle'];
        }

        $lines = [];
        foreach (array_slice(self::list($raw['lines'] ?? []), 0, self::MAX_LINES) as $line) {
            $colour = is_array($line['colour'] ?? null) ? $line['colour'] : [];
            $lines[] = [
                'name' => self::text($line['name'] ?? '', 120),
                'detail' => self::text($line['detail'] ?? '', 120),
                'colour' => self::text($colour['name'] ?? '', 30) === '' ? null : [
                    'name' => self::text($colour['name'] ?? '', 30),
                    'swatch' => self::swatch($colour['swatch'] ?? null),
                ],
                'qty' => self::number($line['qty'] ?? '0', 3),
                'unit_price' => self::money($line['unit_price'] ?? '0'),
                'discount' => self::money($line['discount'] ?? '0'),
                'amount' => self::money($line['amount'] ?? '0'),
                'fresh' => ($line['fresh'] ?? false) === true,
            ];
        }

        $totals = is_array($raw['totals'] ?? null) ? $raw['totals'] : [];
        $customer = is_array($raw['customer'] ?? null) ? $raw['customer'] : null;
        $points = is_array($raw['points'] ?? null) ? $raw['points'] : null;
        $paid = is_array($raw['paid'] ?? null) ? $raw['paid'] : null;

        return [
            'phase' => $phase,
            'bill_no' => self::text($raw['bill_no'] ?? '', 40),
            'customer' => $customer === null || self::text($customer['name'] ?? '', 80) === '' ? null : [
                'name' => self::text($customer['name'] ?? '', 80),
                'tier' => self::text($customer['tier'] ?? '', 30),
            ],
            'lines' => $lines,
            'totals' => [
                'pieces' => self::number($totals['pieces'] ?? '0', 3),
                'items' => count($lines),
                'gross' => self::money($totals['gross'] ?? '0'),
                'discount' => self::money($totals['discount'] ?? '0'),
                'points' => self::money($totals['points'] ?? '0'),
                'payable' => self::money($totals['payable'] ?? '0'),
            ],
            'points' => $points === null ? null : [
                'earn' => self::number($points['earn'] ?? '0', 2),
                'balance' => self::number($points['balance'] ?? '0', 2),
            ],
            'qr' => self::qr($raw['qr'] ?? null),
            'paid' => $phase !== 'paid' || $paid === null ? null : [
                'parts' => array_map(fn (array $part): array => [
                    'label' => self::text($part['label'] ?? '', 40),
                    'amount' => self::money($part['amount'] ?? '0'),
                ], array_slice(self::list($paid['parts'] ?? []), 0, self::MAX_PARTS)),
                'change' => self::money($paid['change'] ?? '0'),
            ],
        ];
    }

    /** @return list<array<mixed>> */
    private static function list(mixed $value): array
    {
        return is_array($value) ? array_values(array_filter($value, 'is_array')) : [];
    }

    private static function text(mixed $value, int $max): string
    {
        if (! is_scalar($value)) {
            return '';
        }

        // ⓘ নিয়ন্ত্রণ-অক্ষর বাদ, আর লম্বা নাম কাটা — পর্দার লেআউট ভাঙে না
        $clean = trim((string) preg_replace('/[\x00-\x1F\x7F]+/u', ' ', (string) $value));

        return mb_substr($clean, 0, $max);
    }

    /** টাকা — দশমিকের পরে দুই ঘর পর্যন্ত, ১২ অঙ্ক; বাকি সব "0" */
    private static function money(mixed $value): string
    {
        $text = is_scalar($value) ? str_replace(',', '', trim((string) $value)) : '';

        return preg_match('/^-?\d{1,12}(\.\d{1,2})?$/', $text) === 1 ? $text : '0';
    }

    private static function number(mixed $value, int $decimals): string
    {
        $text = is_scalar($value) ? str_replace(',', '', trim((string) $value)) : '';

        return preg_match('/^\d{1,9}(\.\d{1,'.$decimals.'})?$/', $text) === 1 ? $text : '0';
    }

    private static function swatch(mixed $value): ?string
    {
        return is_string($value) && preg_match('/^#[0-9a-fA-F]{6}$/', $value) === 1 ? strtolower($value) : null;
    }

    /**
     * ⓘ Bangla QR-এর EMVCo লেখা — "000201" দিয়ে শুরু, কেবল ছাপার যোগ্য ASCII, ৫১২ অক্ষরের মধ্যে; বাকি সব null
     * (ডিসপ্লে তখন QR-এর ঘরটাই আঁকে না)।
     */
    private static function qr(mixed $value): ?string
    {
        return is_string($value) && strlen($value) <= 512 && preg_match('/^000201[\x20-\x7E]+$/', $value) === 1 ? $value : null;
    }
}
