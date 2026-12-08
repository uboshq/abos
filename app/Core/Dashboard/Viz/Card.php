<?php

declare(strict_types=1);

namespace App\Core\Dashboard\Viz;

/**
 * ⭐ গ্রাফের বোর্ডের একটা কার্ড — মডিউল ড্যাশবোর্ড এটা দিয়ে তার ছয়টা গ্রাফ বলে ([[viz-board]] আঁকে, [[Svg]] গ্রাফ বানায়)।
 *
 * মালিক, ২০ নভেম্বর ২০২৬ (নমুনা RoPEayT7 "ok"): খোলার প্রথম পর্দায় এক মাপের ছয়টা গ্রাফ, ছয় রকম; আগের সংখ্যার ঘর গ্রাফে,
 * একই তথ্য দুইবার নয়। ⓘ টাকা বা পরিমাণ এখানে আসে স্ট্রিং/পূর্ণসংখ্যা হয়ে — float কেবল [[Svg]]-এ, আঁকার মাপে।
 *
 * @phpstan-type CardArray array{title: string, kind: string, data: array<string, mixed>, value: string, sub: string, legend: list<array{0: string, 1: string}>, href: string, colour: string}
 */
final class Card
{
    /**
     * @param  string  $kind  [[Svg::render()]]-এর একটা: line, bars, hbars, pairs, lollipop, donut, gauge, radial, waffle, stackedArea, stack100,
     *                        funnel, heat, calendar, bullet, bubble, gantt, radar, sankey, waterfall, treemap, spark
     * @param  array<string, mixed>  $data  গ্রাফের তথ্য — প্রতিটা ধরনের চাবি [[Svg]]-এর পদ্ধতির মাথায় লেখা
     * @param  string  $value  মাথার ডানে বড় করে (৳ 41.2 লা, 92% …) — না থাকলে ফাঁকা
     * @param  string  $sub  শিরোনামের নিচে এক লাইন: কী দেখানো হচ্ছে, কোন সময়ের
     * @param  list<array{0: string, 1: string}>  $legend  একাধিক সারি হলে রং আর নাম
     * @param  string  $href  "বিস্তারিত →" — পুরো তালিকা বা রিপোর্টের ঠিকানা
     * @param  string  $colour  কার্ডের মাথার দাগের রং
     * @return CardArray
     */
    public static function make(string $title, string $kind, array $data, string $value = '', string $sub = '', array $legend = [], string $href = '', string $colour = ''): array
    {
        return [
            'title' => $title,
            'kind' => $kind,
            'data' => $data,
            'value' => $value,
            'sub' => $sub,
            'legend' => $legend,
            'href' => $href,
            'colour' => $colour !== '' ? $colour : Svg::PALETTE[abs(crc32($title)) % count(Svg::PALETTE)],
        ];
    }

    /** ⓘ ভাগের অবস্থার রং — [[x-dashboard.chart]]-এর একই অর্থ (উপস্থিত/ঠিক সবুজ, আজ কমলা, সপ্তাহ হলুদ, জরুরি লাল, বন্ধ ধূসর) */
    private const TONES = ['ok' => '#16a34a', 'today' => '#f97316', 'week' => '#eab308', 'urgent' => '#e11d48', 'off' => '#94a3b8'];

    /**
     * ⭐ মডিউলের আগের চার্ট (সময়ের ধারা বা ভাগ) গ্রাফের বোর্ডের কার্ডে — মালিক, ৭ ডিসেম্বর ২০২৬ (নমুনা dashboards-8-charts "ঠিক আছে"):
     *   প্রথম পর্দায় চার্ট, বাকি সব নিচে। ⓘ একই তথ্য, একই উৎস — কেবল আঁকা বোর্ডের মাপে; কোনো নতুন কোয়েরি নেই।
     *
     * @return CardArray
     */
    public static function fromPanel(\App\Core\Engines\Dashboard\Series|\App\Core\Engines\Dashboard\Breakdown $panel, string $href = ''): array
    {
        $number = fn ($v): float => \App\Core\Engines\Dashboard\Breakdown::number($v);

        if ($panel instanceof \App\Core\Engines\Dashboard\Series) {
            $labels = array_map(fn (array $p) => (string) $p['label'], $panel->points);
            $first = array_map(fn (array $p) => $number($p['first']), $panel->points);
            $second = array_map(fn (array $p) => $number($p['second'] ?? 0), $panel->points);
            $two = array_filter($second, fn (float $v) => $v != 0.0) !== [];
            // ⓘ ঘন ধারায় প্রতিটা নিচের নাম নয় — সাতটার মতো, প্রথম আর শেষটা সবসময়
            $step = max(1, (int) ceil(count($labels) / 7));
            $shown = array_map(fn (string $l, int $i) => $i % $step === 0 || $i === count($labels) - 1 ? $l : '', $labels, array_keys($labels));
            $legend = $two ? [[$panel->firstLabel, Svg::PALETTE[0]], [$panel->secondLabel, '#f59e0b']] : [];

            if ($panel->chart === 'bars' && $two && count($labels) <= 12) {
                return self::make($panel->label, 'pairs', ['a' => $first, 'b' => $second, 'l' => $labels, 'ca' => Svg::PALETTE[0], 'cb' => '#f59e0b'],
                    sub: (string) $panel->range, legend: $legend, href: $href);
            }

            if ($panel->chart === 'bars' && ! $two && count($labels) <= 12) {
                return self::make($panel->label, 'bars', ['v' => $first, 'l' => $labels, 'top' => array_map([Svg::class, 'short'], $first)],
                    sub: (string) $panel->range, href: $href);
            }

            $line = ['v' => $first, 'l' => $shown, 'area' => $panel->chart !== 'line' || ! $two];
            if ($two) {
                $line['v2'] = $second;
            }

            return self::make($panel->label, 'line', $line, sub: (string) $panel->range, legend: $legend, href: $href);
        }

        $parts = array_values($panel->parts);
        $colour = fn (array $p, int $i): string => self::TONES[$p['tone'] ?? ''] ?? Svg::PALETTE[$i % count(Svg::PALETTE)];
        $values = array_map(fn (array $p) => $number($p['value']), $parts);
        $names = array_map(fn (array $p) => (string) $p['label'], $parts);
        $texts = array_map(fn (array $p) => (string) $p['value'], $parts);
        $colours = array_map($colour, $parts, array_keys($parts));
        $sub = (string) ($panel->range ?? '');

        return match ($panel->kind()) {
            'donut' => self::make($panel->label, 'donut', [
                'p' => array_map(fn (int $i) => [$names[$i], $values[$i], $colours[$i], $texts[$i]], array_keys($parts)),
            ], sub: $sub, href: $href),
            'funnel' => self::make($panel->label, 'funnel', [
                'p' => array_map(fn (int $i) => [$names[$i], $values[$i], $texts[$i]], array_keys($parts)),
            ], sub: $sub, href: $href),
            'columns' => self::make($panel->label, 'bars', ['v' => $values, 'l' => $names, 'top' => $texts, 'colors' => $colours], sub: $sub, href: $href),
            // ⓘ আড়াআড়ি দাগে আটটার বেশি সারি কার্ডে ধরে না — বাকিগুলো পুরো তালিকায় ("বিস্তারিত →")
            default => self::make($panel->label, 'hbars', ['v' => array_slice($values, 0, 8), 'l' => array_slice($names, 0, 8),
                'top' => array_slice($texts, 0, 8), 'colors' => array_slice($colours, 0, 8)], sub: $sub, href: $href),
        };
    }

    /**
     * ⭐ "এক নজরে" — চারটা পর্যন্ত সূচক এক কার্ডে, প্রতিটা নিজের ঘরে (নাম, অঙ্ক, তুলনা বা ব্যাখ্যা), চাপলে তার উৎস (নমুনার `kpis`)।
     * ⓘ রং অঙ্কের পাশের ছোট বিন্দুতে, কার্ডের মাথায় দাগ নয় (মালিক, ২ ডিসেম্বর ২০২৬)।
     *
     * @param  list<\App\Core\Engines\Dashboard\Stat>  $stats
     * @return CardArray
     */
    public static function glance(string $title, array $stats): array
    {
        return self::make($title, 'kpis', ['items' => array_map(function (\App\Core\Engines\Dashboard\Stat $s): array {
            $change = $s->value === \App\Core\Engines\Dashboard\Stat::HIDDEN ? null : $s->change();

            return [
                'label' => $s->label,
                'value' => $s->value ?? '—',
                'note' => $change !== null ? ($change >= 0 ? '▲ ' : '▼ ').number_format(abs($change), 1).'% '.$s->previousLabel : $s->hint,
                'up' => $change === null ? null : $change >= 0,
                'tone' => $s->tone,
                'hint' => $s->hint,
                'href' => (string) $s->href,
                ...self::measure($s->value),
            ];
        }, $stats)]);
    }

    /**
     * ⭐ "এক নজরে"-র অঙ্কটা চার্টে আঁকার মাপ — মালিক, ২০ নভেম্বর ২০২৬ ("সাধারণ তথ্যও চার্টে"), coordinator ৮ ডিসেম্বর ২০২৬: শতাংশ →
     *   গোল গেজ, টাকা আর গোনা → নিজের এককের ভেতরে দাগ। অঙ্কটা যা লেখা ছিল তা-ই — এখানে কেবল পড়ে নেওয়া, নতুন হিসাব নয়।
     * ⓘ টাকা [[Money::format()]]-এর ছাঁদে (`12,34,567.00`), গোনা খালি অঙ্ক, শতাংশ `%`-এ শেষ; বাকিগুলো (সময়, মাপ, ঢাকা) লেখাই থাকে।
     *
     * ⛔ অঙ্কটা সংখ্যা-লেখা (numeric-string) হয়েই থাকে — float নয় (MoneyIsNeverAFloatTest); আঁকার মাপ [[Svg::kpiMarks()]]-এ।
     *
     * @return array{num: numeric-string|null, unit: 'pct'|'money'|'count'|'text'}
     */
    public static function measure(?string $value): array
    {
        $v = trim((string) $value);

        return match (true) {
            preg_match('/^-?\d+(\.\d+)?%$/', $v) === 1 => ['num' => rtrim($v, '%'), 'unit' => 'pct'],
            preg_match('/^-?[\d,]+\.\d{2}$/', $v) === 1 => ['num' => str_replace(',', '', $v), 'unit' => 'money'],
            preg_match('/^-?\d+$/', $v) === 1 => ['num' => $v, 'unit' => 'count'],
            default => ['num' => null, 'unit' => 'text'],
        };
    }

    /**
     * ⭐ ড্যাশবোর্ডের সংজ্ঞায় বসানোর অংশ — মাথায় (`place` = top), গোনা কেবল পাতা আঁকার সময় (Closure)।
     *
     * @param  \Closure(): list<CardArray>  $cards
     * @param  list<string>  $covers  আগের যে সংখ্যা/চার্ট/তালিকার নাম এই গ্রাফগুলোয় এসেছে — পাতায় সেগুলো আর আলাদা আঁকা হয় না
     * @return array{view: string, place: 'top', permission?: string, covers: list<string>, data: \Closure(): array<string, mixed>}
     */
    public static function board(\Closure $cards, array $covers = [], ?string $permission = null): array
    {
        $section = [
            'view' => 'dashboard.viz-board',
            'place' => 'top',
            'covers' => $covers,
            'data' => fn (): array => ['vizCards' => $cards()],
        ];

        if ($permission !== null) {
            $section['permission'] = $permission;
        }

        return $section;
    }
}
