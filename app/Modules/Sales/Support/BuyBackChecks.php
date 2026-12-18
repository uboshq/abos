<?php

declare(strict_types=1);

namespace App\Modules\Sales\Support;

/**
 * ⭐ পুরনো কেনার ১২টা অবস্থার যাচাই — নমুনা s4-এর হুবহু প্রশ্ন আর উত্তর (মালিকের ok করা গ্যাজেট কাউন্টারের নমুনা, ১১ ডিসেম্বর ২০২৬)।
 *
 * ⓘ প্রতিটা প্রশ্নের চাবি => অনুমোদিত উত্তরগুলো; প্রথম উত্তরটা "ঠিক"। ব্যাটারি শতাংশে (০–১০০), তাই তার তালিকা নেই।
 * ⛔ কাউন্টারের পুরনো কেনায় বারোটারই উত্তর লাগে ([[TradeInService::assertBuyBackEvidence()]]) — একটা বাদ গেলে কেনা হয় না।
 * ⓘ লেখা `sales::trade_in.check.<চাবি>` আর `sales::trade_in.answer.<উত্তর>`-এ।
 */
final class BuyBackChecks
{
    public const BATTERY = 'battery';

    /** @var array<string, list<string>> */
    public const QUESTIONS = [
        'power' => ['ok', 'no'],
        'screen' => ['ok', 'marks', 'broken'],
        'body' => ['ok', 'dent', 'broken'],
        self::BATTERY => [],
        'camera' => ['ok', 'fault'],
        'biometric' => ['ok', 'fault'],
        'ports' => ['ok', 'fault'],
        'network' => ['ok', 'fault'],
        'water' => ['none', 'signs'],
        'opened' => ['no', 'yes'],
        'box' => ['yes', 'no'],
        'charger' => ['full', 'cable', 'none'],
    ];

    /**
     * উত্তরগুলো ঠিক আছে কি না — না থাকলে প্রথম গোলমেলে প্রশ্নের চাবি, সব ঠিক হলে null।
     *
     * @param  array<string, mixed>  $answers
     */
    public static function firstWrong(array $answers): ?string
    {
        foreach (self::QUESTIONS as $key => $allowed) {
            $value = trim((string) ($answers[$key] ?? ''));

            if ($key === self::BATTERY) {
                if (! ctype_digit($value) || (int) $value > 100) {
                    return $key;
                }

                continue;
            }

            if (! in_array($value, $allowed, true)) {
                return $key;
            }
        }

        return null;
    }

    /**
     * শুধু চেনা চাবি, ছাঁটা উত্তর — কাগজে যা বসে।
     *
     * @param  array<string, mixed>  $answers
     * @return array<string, string>
     */
    public static function clean(array $answers): array
    {
        $out = [];
        foreach (array_keys(self::QUESTIONS) as $key) {
            $out[$key] = mb_substr(trim((string) ($answers[$key] ?? '')), 0, 10);
        }

        return $out;
    }

    /** কয়টা "ঠিক" — ব্যাটারি ৮০%-এর বেশি হলে ঠিক ধরা (নমুনার "৮টার ৭টা ঠিক") */
    public static function okCount(array $answers): int
    {
        $ok = 0;
        foreach (self::QUESTIONS as $key => $allowed) {
            $value = trim((string) ($answers[$key] ?? ''));
            $ok += $key === self::BATTERY ? (ctype_digit($value) && (int) $value >= 80 ? 1 : 0) : ($value === ($allowed[0] ?? null) ? 1 : 0);
        }

        return $ok;
    }

    /**
     * একটা উত্তরের লেখা — প্রশ্নের নিজের লেখা থাকলে সেটা (নমুনা s4: বাক্স "আছে/নেই"), নইলে সাধারণ উত্তর, তাও না থাকলে যা লেখা হয়েছে।
     */
    public static function answerLabel(string $key, string $answer): string
    {
        foreach (['sales::trade_in.answer_'.$key.'.'.$answer, 'sales::trade_in.answer.'.$answer] as $line) {
            if (trans()->has($line)) {
                return (string) __($line);
            }
        }

        return $answer;
    }
}
