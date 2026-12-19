<?php

declare(strict_types=1);

namespace App\Modules\Beauty\Services\Digital;

/**
 * WCAG 2.2 1.4.11 (non-text contrast) on the brand's own pages: the brand's accent draws the chosen day's border and the
 * like, on the white card. It is used only when it is a plain #rrggbb with at least 3:1 against white; otherwise the
 * theme's own accent stays (the brand still sees its name and icon).
 */
final class AccentContrast
{
    public const MIN_RATIO = 3.0;

    public static function usable(mixed $hex): bool
    {
        return is_string($hex) && preg_match('/^#[0-9a-fA-F]{6}$/', $hex) === 1 && self::ratioOnWhite($hex) >= self::MIN_RATIO;
    }

    public static function ratioOnWhite(string $hex): float
    {
        $l = self::luminance($hex);

        return (1.0 + 0.05) / ($l + 0.05);
    }

    /** WCAG relative luminance of #rrggbb */
    private static function luminance(string $hex): float
    {
        $c = array_map(function (string $h): float {
            $v = hexdec($h) / 255;

            return $v <= 0.03928 ? $v / 12.92 : (($v + 0.055) / 1.055) ** 2.4;
        }, str_split(substr($hex, 1), 2));

        return 0.2126 * $c[0] + 0.7152 * $c[1] + 0.0722 * $c[2];
    }
}
