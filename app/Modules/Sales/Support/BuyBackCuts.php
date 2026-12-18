<?php

declare(strict_types=1);

namespace App\Modules\Sales\Support;

use App\Core\Services\SettingsService;
use App\Core\Support\PlainNumber;

/**
 * ⭐ পুরনো কেনার কাটা — অবস্থার যাচাইয়ের প্রতিটা খারাপ উত্তরে দর থেকে কত বাদ (নমুনা-v2 s4: "চার্জার নেই −৳500",
 *   "ব্যাটারি 80%-এর নিচে −৳1,500"; CO, ১৯ ডিসেম্বর ২০২৬)।
 *
 * ⓘ প্রতিটা নিয়ম কোম্পানির একটা সেটিং (`sales.buyback_cut_<নিয়ম>`): "500" মানে ৳500, "5%" মানে দরের 5%; ০ বা ফাঁকা = বন্ধ।
 *   সব শূন্য হলে আগের মতোই — প্রস্তাবিত দাম = দর।
 * ⓘ প্রস্তাবিত দাম = দর − কাটার যোগফল, শূন্যের নিচে নয়। ক্যাশিয়ার শেষ দাম বদলাতে পারেন; প্রস্তাবিতটা পাশে জমা থাকে
 *   ([[TradeInService::fillEvidence()]]), আর তার বেশি দিলে অনুমোদন লাগে ([[TradeInService::approvalReason()]])।
 * ⛔ পর্দা কেবল দেখায় ([[pos.js]] buyCuts) — জমার হিসাব সার্ভারের এখানে।
 */
final class BuyBackCuts
{
    /** নিয়ম => [প্রশ্ন, যে উত্তরে কাটা]; ব্যাটারির উত্তর নেই — শতাংশ সীমার নিচে হলে */
    public const RULES = [
        'power_no' => ['power', 'no'],
        'screen_marks' => ['screen', 'marks'],
        'screen_broken' => ['screen', 'broken'],
        'body_dent' => ['body', 'dent'],
        'body_broken' => ['body', 'broken'],
        'battery_low' => [BuyBackChecks::BATTERY, null],
        'camera_fault' => ['camera', 'fault'],
        'biometric_fault' => ['biometric', 'fault'],
        'ports_fault' => ['ports', 'fault'],
        'network_fault' => ['network', 'fault'],
        'water_signs' => ['water', 'signs'],
        'opened_yes' => ['opened', 'yes'],
        'box_no' => ['box', 'no'],
        'charger_cable' => ['charger', 'cable'],
        'charger_none' => ['charger', 'none'],
    ];

    public const BATTERY_BELOW = 'sales.buyback_cut_battery_below';

    public static function settingKey(string $rule): string
    {
        return 'sales.buyback_cut_'.$rule;
    }

    /** ব্যাটারি কত শতাংশের নিচে হলে কাটা — ডিফল্ট 80 */
    public static function batteryBelow(?SettingsService $settings = null): int
    {
        $n = PlainNumber::from(($settings ?? app(SettingsService::class))->get(self::BATTERY_BELOW, 80));

        return $n === null || ! ctype_digit($n) || (int) $n > 100 ? 80 : (int) $n;
    }

    /**
     * চালু নিয়মগুলো — নিয়ম => ['fixed' => টাকা] বা ['pct' => শতাংশ]; ভুল লেখা বা শূন্য বাদ।
     *
     * @return array<string, array{fixed?: string, pct?: string}>
     */
    public static function active(?SettingsService $settings = null): array
    {
        $settings ??= app(SettingsService::class);
        $out = [];

        foreach (array_keys(self::RULES) as $rule) {
            $raw = trim((string) $settings->get(self::settingKey($rule), '0'));
            $pct = str_ends_with($raw, '%');
            $n = PlainNumber::from($pct ? rtrim(substr($raw, 0, -1)) : $raw);

            if ($n === null || bccomp($n, '0', 4) <= 0 || ($pct && bccomp($n, '100', 4) > 0)) {
                continue;
            }

            $out[$rule] = $pct ? ['pct' => bcadd($n, '0', 4)] : ['fixed' => bcadd($n, '0', 4)];
        }

        return $out;
    }

    /**
     * এই উত্তরগুলোয় কোন কোন কাটা, কত — আর প্রস্তাবিত দাম। দর না থাকলে (`null`) শতাংশের কাটা বসে না, প্রস্তাবিতও `null`।
     *
     * @param  array<string, mixed>  $checks
     * @return array{lines: list<array{rule: string, label: string, amount: string}>, total: string, suggested: string|null}
     */
    public static function for(array $checks, ?string $base, ?SettingsService $settings = null): array
    {
        $settings ??= app(SettingsService::class);
        $below = self::batteryBelow($settings);
        $lines = [];
        $total = '0';

        foreach (self::active($settings) as $rule => $how) {
            [$question, $answer] = self::RULES[$rule];
            $given = trim((string) (is_scalar($checks[$question] ?? null) ? $checks[$question] : ''));

            $hit = $answer === null
                ? $given !== '' && ctype_digit($given) && (int) $given < $below
                : $given === $answer;

            if (! $hit) {
                continue;
            }

            if (isset($how['pct'])) {
                if ($base === null) {
                    continue;
                }
                $amount = bcdiv(bcmul($base, $how['pct'], 4), '100', 4);
            } else {
                $amount = $how['fixed'] ?? '0';
            }

            $lines[] = ['rule' => $rule, 'label' => self::label($rule, $below), 'amount' => $amount];
            $total = bcadd($total, $amount, 4);
        }

        $suggested = null;
        if ($base !== null) {
            $suggested = bcsub($base, $total, 4);
            if (bccomp($suggested, '0', 4) < 0) {
                $suggested = '0.0000';
            }
        }

        return ['lines' => $lines, 'total' => bcadd($total, '0', 4), 'suggested' => $suggested];
    }

    public static function label(string $rule, ?int $below = null): string
    {
        return (string) __('sales::trade_in.cut.'.$rule, ['n' => $below ?? self::batteryBelow()]);
    }

    /**
     * পর্দার জন্য — চালু নিয়ম, লেখা আর ব্যাটারির সীমা ([[PosController]] `trade.cuts`)।
     *
     * @return array{rules: array<string, array{q: string, a: string|null, label: string, fixed: string|null, pct: string|null}>, battery_below: int}
     */
    public static function forCounter(?SettingsService $settings = null): array
    {
        $settings ??= app(SettingsService::class);
        $below = self::batteryBelow($settings);
        $rules = [];

        foreach (self::active($settings) as $rule => $how) {
            $rules[$rule] = [
                'q' => self::RULES[$rule][0],
                'a' => self::RULES[$rule][1],
                'label' => self::label($rule, $below),
                'fixed' => $how['fixed'] ?? null,
                'pct' => $how['pct'] ?? null,
            ];
        }

        return ['rules' => $rules, 'battery_below' => $below];
    }
}
