<?php

declare(strict_types=1);

namespace App\Core\Support;

/**
 * ⭐ নিজের রং — একটা রং থেকে পুরো ধাপের তালিকা (মালিক, ২০ ডিসেম্বর ২০২৬: চেহারায় "নিজের রং")।
 *
 * [[Accent]]-এর তালিকার রঙের মতোই একই আকার আর একই পাহারা — বোতামের লেখা (৬০০, ৭০০) নিজের কালিতে ≥ ৪.৫:১, গাঢ় থিমের ধাপ
 *   সবচেয়ে গাঢ় কার্ডে ≥ ৩:১ আর নিজের কালিতে ≥ ৪.৫:১, আর গাঢ় ধাপ একই রঙের উজ্জ্বলতর রূপ (hue অক্ষত)।
 * ⓘ ক্রম: বাছা রং সাদা বা কালো লেখায় AA পেলে ৫০০ = ৬০০ = বাছা রং, যেটায় বেশি পড়া যায় সেই কালি; না পেলে সাদা লেখা আর ৬০০ একই
 *   রঙে ধাপে ধাপে গাঢ় (`adjusted` — পাতা সতর্ক করে)। পর্দার নমুনা [[accent-ramp.js]] buildRamp() — একই হিসাব।
 */
final class AccentRamp
{
    private const WHITE = [255, 255, 255];

    private const DARK_INK = [26, 26, 26];

    /** দশটা রূপের সবচেয়ে গাঢ় কার্ড (Linear) — AppearanceTest-এর একই মাপ */
    private const DARKEST_CARD = [23, 24, 27];

    public static function valid(string $hex): bool
    {
        return preg_match('/^#[0-9a-fA-F]{6}$/', $hex) === 1;
    }

    /**
     * @return array{label: string, swatch: string, ink: string, dark: string, dark_600: string, dark_ink: string, scale: array<string, string>, adjusted: bool}
     */
    public static function fromHex(string $hex): array
    {
        $c = self::rgb($hex);
        [$h, $l, $s] = self::hls($c);

        $onWhite = self::contrast($c, self::WHITE);
        $onDark = self::contrast($c, self::DARK_INK);
        $adjusted = false;

        if (max($onWhite, $onDark) >= 4.5) {
            $ink = $onWhite >= $onDark ? self::WHITE : self::DARK_INK;
            $p600 = $c;
        } else {
            // ⓘ কোনো কালিতেই পড়া যায় না — সাদা লেখা, রংটা একই hue-তে ধাপে ধাপে গাঢ়
            $ink = self::WHITE;
            $p600 = $c;
            for ($step = 1; $step <= 90 && self::contrast($p600, $ink) < 4.5; $step++) {
                $p600 = self::fromHls($h, max(0.0, $l - $step / 100), $s);
            }
            $adjusted = true;
        }

        [$h6, $l6, $s6] = self::hls($p600);
        $p700 = $p600;
        for ($step = 1; $step <= 8; $step++) {
            $try = self::fromHls($h6, max(0.0, $l6 - $step / 100), $s6);
            if (self::contrast($try, $ink) < 4.6) {
                break;
            }
            $p700 = $try;
        }

        $dark = $c;
        if (! (self::contrast($dark, self::DARKEST_CARD) >= 3.0 && self::contrast($dark, self::DARK_INK) >= 4.5)) {
            for ($step = 1; $step <= 90; $step++) {
                $try = self::fromHls($h, min(1.0, $l + $step / 100), $s);
                if (self::contrast($try, self::DARKEST_CARD) >= 3.0 && self::contrast($try, self::DARK_INK) >= 4.5) {
                    $dark = $try;
                    break;
                }
            }
        }
        [$hd, $ld, $sd] = self::hls($dark);

        return [
            'label' => 'core.accent.custom',
            'swatch' => strtolower($hex),
            'ink' => self::str($ink),
            'dark' => self::str($dark),
            'dark_600' => self::str(self::fromHls($hd, min(0.85, $ld + 0.1), $sd)),
            'dark_ink' => self::str(self::DARK_INK),
            'scale' => [
                '50' => self::str(self::fromHls($h, 0.96, $s)),
                '100' => self::str(self::fromHls($h, 0.90, $s)),
                '500' => self::str($c),
                '600' => self::str($p600),
                '700' => self::str($p700),
                '900' => self::str(self::fromHls($h, 0.13, $s)),
            ],
            'adjusted' => $adjusted,
        ];
    }

    /** @param array{0: int, 1: int, 2: int} $a @param array{0: int, 1: int, 2: int} $b */
    public static function contrast(array $a, array $b): float
    {
        $la = self::luminance($a);
        $lb = self::luminance($b);

        return (max($la, $lb) + 0.05) / (min($la, $lb) + 0.05);
    }

    /** @return array{0: int, 1: int, 2: int} */
    private static function rgb(string $hex): array
    {
        $hex = ltrim($hex, '#');

        return [hexdec(substr($hex, 0, 2)), hexdec(substr($hex, 2, 2)), hexdec(substr($hex, 4, 2))];
    }

    /** @param array{0: int, 1: int, 2: int} $c */
    private static function str(array $c): string
    {
        return $c[0].' '.$c[1].' '.$c[2];
    }

    /** @param array{0: int, 1: int, 2: int} $c */
    private static function luminance(array $c): float
    {
        $ch = function (int $v): float {
            $v /= 255;

            return $v <= 0.03928 ? $v / 12.92 : (($v + 0.055) / 1.055) ** 2.4;
        };

        return 0.2126 * $ch($c[0]) + 0.7152 * $ch($c[1]) + 0.0722 * $ch($c[2]);
    }

    /**
     * Python-এর colorsys-এর একই HLS — h, l, s সব ০–১।
     *
     * @param  array{0: int, 1: int, 2: int}  $c
     * @return array{0: float, 1: float, 2: float}
     */
    private static function hls(array $c): array
    {
        [$r, $g, $b] = [$c[0] / 255, $c[1] / 255, $c[2] / 255];
        $max = max($r, $g, $b);
        $min = min($r, $g, $b);
        $l = ($max + $min) / 2;
        if ($max === $min) {
            return [0.0, $l, 0.0];
        }
        $d = $max - $min;
        $s = $l <= 0.5 ? $d / ($max + $min) : $d / (2.0 - $max - $min);
        $rc = ($max - $r) / $d;
        $gc = ($max - $g) / $d;
        $bc = ($max - $b) / $d;
        $h = match (true) {
            $r === $max => $bc - $gc,
            $g === $max => 2.0 + $rc - $bc,
            default => 4.0 + $gc - $rc,
        };
        $h = fmod($h / 6.0, 1.0);
        if ($h < 0) {
            $h += 1.0;
        }

        return [$h, $l, $s];
    }

    /** @return array{0: int, 1: int, 2: int} */
    private static function fromHls(float $h, float $l, float $s): array
    {
        if ($s === 0.0) {
            $v = (int) round($l * 255);

            return [$v, $v, $v];
        }
        $m2 = $l <= 0.5 ? $l * (1.0 + $s) : $l + $s - $l * $s;
        $m1 = 2.0 * $l - $m2;
        $v = function (float $hue) use ($m1, $m2): float {
            $hue = fmod($hue, 1.0);
            if ($hue < 0) {
                $hue += 1.0;
            }
            if ($hue < 1 / 6) {
                return $m1 + ($m2 - $m1) * $hue * 6.0;
            }
            if ($hue < 0.5) {
                return $m2;
            }
            if ($hue < 2 / 3) {
                return $m1 + ($m2 - $m1) * (2 / 3 - $hue) * 6.0;
            }

            return $m1;
        };

        return [(int) round($v($h + 1 / 3) * 255), (int) round($v($h) * 255), (int) round($v($h - 1 / 3) * 255)];
    }
}
