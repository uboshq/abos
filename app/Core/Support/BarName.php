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
 * ⛔ রং কেবল #rrggbb বা তালিকার ধাতব নাম 'metal:gold' (যাচাই [[validColour()]]); ফন্ট কেবল তালিকার চাবি — CSS-এ বাইরের লেখা ঢোকে না।
 */
final class BarName
{
    public const FONT = 'system_admin.bar_name.font';

    public const COLOUR = 'system_admin.bar_name.colour';

    /** ⭐ শাখার পিলের লেখার রং (মালিক, ২০ ডিসেম্বর ২০২৬) — কেবল #rrggbb; খালি = সাদা */
    public const BRANCH_COLOUR = 'system_admin.bar_name.branch_colour';

    /** শাখার রং — কেবল #rrggbb (ধাতব ঢাল ছোট পিলের লেখায় নয়); অচেনা হলে খালি */
    public static function branchColour(string $colour): string
    {
        $colour = trim($colour);

        return preg_match('/^#[0-9a-fA-F]{6}$/', $colour) === 1 ? strtolower($colour) : '';
    }

    /**
     * ⭐ রঙের ঘর চার দলে (মালিক, ২০ ডিসেম্বর ২০২৬: "৪০–৫০টা রং, গাঢ় আর হালকা; সাদা, ছাই, হলুদ, সোনালি, মেটালিক গোল্ড") —
     *   গাঢ়, হালকা, ধাতব, ধূসর-সাদা-কালো। "রং নেই" (খালি মান) = রূপের নিজের রং, ঘরের তালিকার বাইরে নিজের বোতাম।
     * ⓘ ধাতব রং রাখা হয় নামে ('metal:gold'), বাকিগুলো #rrggbb — যা বাছা হয়েছে হুবহু সেটাই।
     */
    public const COLOURS = [
        'strong' => [
            // ⭐ পাঁচটা সবুজ — Emerald · Royal Emerald · Jade · Deep Royal Green · Mint Fresh (মালিক, ২০ ডিসেম্বর ২০২৬; প্রতিটা রং বাছার জায়গায়)
            '#10b981', '#009b77', '#00a86b', '#0b7a55', '#34d399',
            '#0b1f33', '#1e3a8a', '#1d4ed8', '#0369a1', '#0e7490', '#0f766e', '#047857', '#15803d',
            '#a16207', '#b8860b', '#d4af37', '#b45309', '#c2410c', '#b91c1c', '#9f1239', '#be185d', '#7e22ce', '#4338ca',
        ],
        'light' => [
            '#ffd700', '#facc15', '#fde047', '#fef08a', '#fcd34d', '#fdba74', '#fca5a5', '#f9a8d4', '#f0abfc', '#c4b5fd',
            '#a5b4fc', '#93c5fd', '#7dd3fc', '#67e8f9', '#5eead4', '#86efac',
        ],
        'metallic' => ['metal:gold', 'metal:silver', 'metal:rose-gold', 'metal:bronze'],
        'neutral' => ['#ffffff', '#f1f5f9', '#e5e7eb', '#d1d5db', '#b2beb5', '#9ca3af', '#6b7280', '#4b5563', '#374151', '#1f2937', '#000000'],
    ];

    /** ⓘ ধাতব রঙের ঢাল — লেখার উপর আলো-ছায়া (background-clip: text), উপরে-নিচে গাঢ়, মাঝে ঝিলিক */
    public const METALS = [
        'gold' => 'linear-gradient(180deg,#8a6a1f 0%,#f6e27a 32%,#d4a83a 50%,#fff3b0 66%,#9c7a24 100%)',
        'silver' => 'linear-gradient(180deg,#5b6470 0%,#eef1f4 32%,#9aa3ad 50%,#ffffff 66%,#4b5563 100%)',
        'rose-gold' => 'linear-gradient(180deg,#8f5444 0%,#f6c9b8 32%,#c98a78 50%,#fde3d8 66%,#8a4b3d 100%)',
        'bronze' => 'linear-gradient(180deg,#5c3a17 0%,#e0a96d 32%,#a8692f 50%,#f3c890 66%,#4a2c10 100%)',
    ];

    /**
     * ⓘ #rrggbb রংগুলো (গাঢ়, হালকা, ধূসর) এক তালিকায় — আগের পাঠকদের জন্য
     *
     * @return list<string>
     */
    public static function presets(): array
    {
        return [...self::COLOURS['strong'], ...self::COLOURS['light'], ...self::COLOURS['neutral']];
    }

    /** 'metal:gold' → 'gold'; ধাতব নয় বা অচেনা হলে null */
    public static function metal(string $colour): ?string
    {
        if (! str_starts_with($colour, 'metal:')) {
            return null;
        }
        $key = substr($colour, 6);

        return isset(self::METALS[$key]) ? $key : null;
    }

    /** ⓘ Fontsource-এর ভাগের অক্ষর-সীমা — বাংলা নামে লাতিন ফন্টে বাংলা অক্ষর পরের ফন্টে (Hind Siliguri) যায় */
    private const RANGES = [
        'latin' => 'U+0000-00FF,U+0131,U+0152-0153,U+02BB-02BC,U+02C6,U+02DA,U+02DC,U+0304,U+0308,U+0329,U+2000-206F,U+20AC,U+2122,U+2191,U+2193,U+2212,U+2215,U+FEFF,U+FFFD',
        'bengali' => 'U+0951-0952,U+0964-0965,U+0980-09FE,U+1CD0,U+1CD2,U+1CD5-1CD6,U+1CD8,U+1CE1,U+1CEA,U+1CED,U+1CF2,U+1CF5-1CF7,U+200C-200D,U+20B9,U+25CC,U+A8F1',
    ];

    /** @return array<string, array{family: string, script: string, style?: string, weight: int, files: array<string, string>}> */
    public static function fonts(): array
    {
        return (array) config('bar_fonts.fonts', []);
    }

    /** @return list<string> সেটিংয়ের বৈধ মান — খালি (রূপের নিজের) আর তালিকার চাবি */
    public static function fontOptions(): array
    {
        return ['', ...array_keys(self::fonts())];
    }

    /** রঙের ঘরের নাম (পর্দা-পাঠক আর ইঙ্গিতে) — ধাতব হলে তার নাম, নইলে hex */
    public static function swatchLabel(string $colour): string
    {
        $metal = self::metal($colour);

        return $metal === null ? $colour : (string) __('system_admin::bar_name.metal_'.str_replace('-', '_', $metal));
    }

    /** ⛔ কেবল #rrggbb বা তালিকার ধাতব নাম — CSS-এ বাইরের লেখা ঢোকে না */
    public static function validColour(string $colour): bool
    {
        return preg_match('/^#[0-9a-fA-F]{6}$/', $colour) === 1 || self::metal($colour) !== null;
    }

    /** রাখার আগে এক ধাঁচে — hex ছোট হাতে, ধাতব নাম যেমন আছে */
    public static function cleanColour(string $colour): string
    {
        $colour = trim($colour);
        if (! self::validColour($colour)) {
            return '';
        }

        return self::metal($colour) !== null ? $colour : strtolower($colour);
    }

    /** একটা রঙের CSS ভেরিয়েবল — ধাতব হলে লেখা স্বচ্ছ আর ঢালটা লেখায় কাটা */
    public static function colourVars(string $colour): string
    {
        $metal = self::metal($colour);
        if ($metal !== null) {
            return '--bar-name-colour:transparent;--bar-name-fill:'.self::METALS[$metal];
        }

        return self::validColour($colour) ? '--bar-name-colour:'.strtolower($colour) : '';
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
                $chosen = ['font' => (string) $settings->get(self::FONT, ''), 'colour' => (string) $settings->get(self::COLOUR, ''),
                    'branch' => (string) $settings->get(self::BRANCH_COLOUR, '')];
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
            $vars[] = self::colourVars($colour);
        }
        $branch = self::branchColour((string) ($chosen['branch'] ?? ''));
        if ($branch !== '') {
            $vars[] = '--bar-branch-colour:'.$branch;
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
        foreach (self::presets() as $colour) {
            $out .= ':is([data-swatch],[data-branch-swatch])[data-value="'.$colour.'"]{background:'.$colour.'}';
        }
        // ⓘ ধাতব: ঘরে ঢাল — নমুনা আর আসল বার ঢালটা এই ঘর থেকেই পড়ে ([[bar-name.js]] metalFill())
        foreach (self::METALS as $key => $gradient) {
            $out .= '[data-swatch][data-value="metal:'.$key.'"]{background:'.$gradient.'}';
        }

        return $out;
    }

    /** ⓘ তালিকার দল, এই ক্রমে — বাংলা আগে, তারপর লাতিন ফন্ট ধাঁচ ধরে ('style', [[config/bar_fonts.php]]) */
    public const GROUPS = ['bengali', 'display', 'script', 'serif', 'sans'];

    /**
     * তালিকার সারিগুলো — দল ধরে ([[GROUPS]]), প্রতিটা দলে নামের ক্রমে।
     *
     * @return array<string, list<array{id: string, family: string, alias: string, stack: string}>>
     */
    public static function groups(): array
    {
        $groups = array_fill_keys(self::GROUPS, []);
        foreach (self::fonts() as $id => $font) {
            $group = $font['script'] === 'bengali' ? 'bengali' : (string) ($font['style'] ?? 'sans');
            $groups[isset($groups[$group]) ? $group : 'sans'][] = [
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
