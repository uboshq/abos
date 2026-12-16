<?php

declare(strict_types=1);

namespace App\Modules\Sales\Services;

use App\Modules\MasterData\Models\Tax;

/**
 * কাউন্টারের "ভ্যাট" বাছাই — পুরো কাগজের জন্য একটা হার ও ধরন (ভ্যাট বাদে · ভ্যাট সহ · ভ্যাটমুক্ত)।
 *
 * ⛔ আগে বাছাইটা কেবল পর্দায় গোনা হত, সার্ভার পড়ত না (Sales অডিট, ১০ অক্টোবর ২০২৬): বিক্রেতা পর্দার
 * ভ্যাট-সহ মোট নিতেন, বিলে বসত পণ্যের নিজের হার (না থাকলে শূন্য) — টাকা আর খাতা দুই কথা বলত।
 * এখন বাছাই থাকলে প্রতিটা সারির হার এটাই, পর্দার মতোই ([[resources/js/counter/direct-sale.js]] `vatOn()`)।
 *
 * ⓘ ফেরে একটা **অসংরক্ষিত** হার — কেবল [[CalculatesSalesLines::lineFigures()]]-কে গুনতে দেওয়া; বিক্রির ভ্যাট
 * বন্ধ থাকলে ওখানেই শূন্য হয়। বাছাই না থাকলে `null` = পণ্যের নিজের হার।
 */
final class CounterVat
{
    public const MODES = ['exclusive', 'inclusive', 'exempt'];

    /*
     * ⭐ ভ্যাটমুক্ত কেন (১৮ ডিসেম্বর ২০২৬): কূটনৈতিক সুবিধা, বিদেশি পর্যটক, রপ্তানি, অথবা পণ্যটাই ভ্যাটমুক্ত।
     * প্রথম তিনটায় সনদ / পাসপোর্ট / রপ্তানি কাগজের নম্বর লাগে — রাজস্ব কর্মকর্তা দেখতে চাইবেন।
     */
    public const REASONS = ['diplomatic', 'tourist', 'export', 'exempt_goods'];

    public const REASONS_WITH_PAPER = ['diplomatic', 'tourist', 'export'];

    /**
     * বিলে বসানোর ঘর — ভ্যাটমুক্ত না হলে দুটোই খালি (অন্য বাছাইয়ে পুরনো কারণ থেকে যায় না)।
     *
     * @param  array<string, mixed>  $data
     * @return array{vat_exempt_reason: ?string, vat_exempt_ref: ?string}
     */
    public static function exemption(array $data): array
    {
        if ((string) ($data['vat_mode'] ?? '') !== 'exempt') {
            return ['vat_exempt_reason' => null, 'vat_exempt_ref' => null];
        }

        $ref = trim((string) ($data['vat_exempt_ref'] ?? ''));

        return [
            'vat_exempt_reason' => in_array($data['vat_exempt_reason'] ?? null, self::REASONS, true) ? $data['vat_exempt_reason'] : null,
            'vat_exempt_ref' => $ref === '' ? null : $ref,
        ];
    }

    /** @param  array<string, mixed>  $data  কাউন্টারের যাচাই করা ঘর */
    public static function rule(array $data): ?Tax
    {
        $mode = (string) ($data['vat_mode'] ?? '');

        if ($mode === 'exempt') {
            return new Tax(['rate' => '0', 'is_inclusive' => false]);
        }

        if ($mode === 'exclusive' || $mode === 'inclusive') {
            return new Tax(['rate' => (string) ($data['vat_rate'] ?? '0'), 'is_inclusive' => $mode === 'inclusive']);
        }

        return null;
    }
}
