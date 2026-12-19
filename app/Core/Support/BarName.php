<?php

declare(strict_types=1);

namespace App\Core\Support;

use App\Core\Services\SettingsService;

/**
 * ⭐ টপ বারে কোম্পানির নাম — ফন্ট আর রং, কোম্পানি ধরে (মালিক, ২০ ডিসেম্বর ২০২৬; ইউনিভার রূপ)।
 *
 * ⓘ ফন্টগুলো নিজের সার্ভারে ([[config/bar_fonts.php]], public/fonts/bar/) — কোম্পানি যেটা বাছে কেবল সেটার @font-face পাতার মাথায় যায়
 *   ([[css()]]), `<style data-bar-name @nonce>`-এ, রূপের রঙের একই পথে ([[LookRegistry::sheetForUser()]])। Blade-এ রং বা inline style নেই।
 * ⓘ খালি মান = রূপের নিজের ফন্ট/রং — আগের মতোই।
 * ⛔ রং কেবল #rrggbb (যাচাই [[validColour()]]); ফন্ট কেবল তালিকার চাবি — CSS-এ বাইরের লেখা ঢোকে না।
 */
final class BarName
{
    public const FONT = 'system_admin.bar_name.font';

    public const COLOUR = 'system_admin.bar_name.colour';

    /** ⓘ বারো রং — গাঢ় নীল থেকে সোনালি; শেষেরটা কালো */
    public const PRESETS = [
        '#0b1f33', '#1d4ed8', '#0e7490', '#047857', '#15803d', '#b45309',
        '#c2410c', '#b91c1c', '#be185d', '#7e22ce', '#4338ca', '#111827',
    ];

    /** ⓘ Fontsource-এর ভাগের অক্ষর-সীমা — বাংলা নামে লাতিন ফন্টে বাংলা অক্ষর পরের ফন্টে (Hind Siliguri) যায় */
    private const RANGES = [
        'latin' => 'U+0000-00FF,U+0131,U+0152-0153,U+02BB-02BC,U+02C6,U+02DA,U+02DC,U+0304,U+0308,U+0329,U+2000-206F,U+20AC,U+2122,U+2191,U+2193,U+2212,U+2215,U+FEFF,U+FFFD',
        'bengali' => 'U+0951-0952,U+0964-0965,U+0980-09FE,U+1CD0,U+1CD2,U+1CD5-1CD6,U+1CD8,U+1CE1,U+1CEA,U+1CED,U+1CF2,U+1CF5-1CF7,U+200C-200D,U+20B9,U+25CC,U+A8F1',
    ];

    /** @return array<string, array{family: string, script: string, weight: int, files: array<string, string>}> */
    public static function fonts(): array
    {
        return (array) config('bar_fonts.fonts', []);
    }

    /** @return list<string> সেটিংয়ের বৈধ মান — খালি (রূপের নিজের) আর তালিকার চাবি */
    public static function fontOptions(): array
    {
        return ['', ...array_keys(self::fonts())];
    }

    public static function validColour(string $colour): bool
    {
        return preg_match('/^#[0-9a-fA-F]{6}$/', $colour) === 1;
    }

    /** CSS-এ ফন্টের নিজের নাম — পাতার অন্য ফন্টের সাথে মেশে না */
    public static function alias(string $id): string
    {
        return 'BarName-'.$id;
    }

    /** ফন্টের সারি: বাছাটা, তারপর বাংলা অক্ষরের জন্য Hind Siliguri, তারপর যন্ত্রের */
    public static function stack(string $id): string
    {
        return "'".self::alias($id)."', 'Hind Siliguri', hindsiliguri, system-ui, sans-serif";
    }

    /** একটা ফন্টের @font-face — প্রতিটা ভাগ নিজের অক্ষর-সীমায় */
    public static function face(string $id): string
    {
        $font = self::fonts()[$id] ?? null;
        if ($font === null) {
            return '';
        }

        $out = '';
        foreach ($font['files'] as $subset => $path) {
            $out .= "@font-face{font-family:'".self::alias($id)."';font-style:normal;font-weight:".(int) $font['weight']
                .";font-display:swap;src:url('".asset($path)."') format('woff2');unicode-range:".(self::RANGES[$subset] ?? self::RANGES['latin']).'}';
        }

        return $out;
    }

    /**
     * চলতি কোম্পানির বাছাই — পাতার মাথার `<style data-bar-name>`-এ যায়। কিছু বাছা না থাকলে ফাঁকা (রূপ যেমন ছিল)।
     *
     * @param  array{font?: string, colour?: string}|null  $chosen  পরীক্ষা বা নমুনার জন্য; না দিলে সেটিং থেকে
     */
    public static function css(?array $chosen = null): string
    {
        if ($chosen === null) {
            // ⛔ মাথার একটা নকশার জন্য গোটা পাতা ৫০০ নয় — কোম্পানি না থাকলে (বা সেটিং পড়া না গেলে) রূপ যেমন ছিল
            try {
                $settings = app(SettingsService::class);
                $chosen = ['font' => (string) $settings->get(self::FONT, ''), 'colour' => (string) $settings->get(self::COLOUR, '')];
            } catch (\Throwable) {
                return '';
            }
        }

        $font = (string) ($chosen['font'] ?? '');
        $colour = (string) ($chosen['colour'] ?? '');
        $vars = [];
        $out = '';

        if ($font !== '' && isset(self::fonts()[$font])) {
            $out .= self::face($font);
            $vars[] = '--bar-name-font:'.self::stack($font);
        }
        if ($colour !== '' && self::validColour($colour)) {
            $vars[] = '--bar-name-colour:'.strtolower($colour);
        }

        return $vars === [] ? $out : $out.':root{'.implode(';', $vars).'}';
    }

    /** ⓘ কেবল সেটিংয়ের পাতায় — তালিকার প্রতিটা নাম নিজের ফন্টে দেখাতে সব ফন্টের @font-face */
    public static function allFaces(): string
    {
        return implode('', array_map(fn (string $id): string => self::face($id), array_keys(self::fonts())));
    }

    /**
     * কোম্পানির প্রোফাইলের নিয়ম — তালিকার প্রতিটা নাম নিজের ফন্টে, প্রতিটা রঙের ঘর নিজের রঙে।
     * ⓘ পাতার `<style @nonce>`-এ যায়, তাই Blade-এ রং বা inline style নেই।
     */
    public static function sampleRules(): string
    {
        $out = self::allFaces();
        foreach (array_keys(self::fonts()) as $id) {
            $out .= '[data-font-row][data-value="'.$id.'"] [data-font-sample]{font-family:'.self::stack($id).'}';
        }
        foreach (self::PRESETS as $colour) {
            $out .= '[data-swatch][data-value="'.$colour.'"]{background:'.$colour.'}';
        }

        return $out;
    }

    /**
     * তালিকার সারিগুলো — আগে বাংলা, তারপর লাতিন, প্রতিটা নামের ক্রমে।
     *
     * @return array<string, list<array{id: string, family: string, alias: string, stack: string}>>
     */
    public static function groups(): array
    {
        $groups = ['bengali' => [], 'latin' => []];
        foreach (self::fonts() as $id => $font) {
            $groups[$font['script'] === 'bengali' ? 'bengali' : 'latin'][] = [
                'id' => (string) $id, 'family' => (string) $font['family'], 'alias' => self::alias((string) $id), 'stack' => self::stack((string) $id),
            ];
        }
        foreach ($groups as &$rows) {
            usort($rows, fn (array $a, array $b): int => strcasecmp($a['family'], $b['family']));
        }
        unset($rows);

        return $groups;
    }
}
