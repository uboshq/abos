<?php

declare(strict_types=1);

namespace App\Core\Platform;

/**
 * ⭐ Reads the one list of business kinds ([[config/business_kinds.php]], owner's order 20 Dec 2026).
 *   The platform's picker, the "+" menu, the module preset and [[\App\Core\Contracts\SetsUpABusinessKind]] all read it here.
 */
final class BusinessKinds
{
    /** the kind a company with no (or an unknown) type reads as */
    public const FULL = 'full';

    /** @return list<string> every key a company may carry, the old ones too (for validation) */
    public static function keys(): array
    {
        return array_map('strval', array_keys(self::all()));
    }

    /** @return list<string> the keys the picker offers, in order */
    public static function offered(): array
    {
        return array_values(array_map('strval', array_keys(array_filter(self::all(), fn (array $k): bool => ($k['offered'] ?? true) !== false))));
    }

    public static function exists(string $kind): bool
    {
        return isset(self::all()[$kind]);
    }

    /** @return array{family: ?string, modules: ?list<string>, pos: ?list<string>, seats: int, roles: list<string>, settings: array<string, mixed>, plus: list<string>} */
    public static function get(string $kind): array
    {
        $row = self::all()[$kind] ?? self::all()[self::FULL] ?? [];

        return [
            'family' => isset($row['family']) && is_string($row['family']) ? $row['family'] : null,
            'modules' => isset($row['modules']) && is_array($row['modules']) ? array_values($row['modules']) : null,
            'pos' => isset($row['pos']) && is_array($row['pos']) ? array_values($row['pos']) : null,
            'seats' => max(1, (int) ($row['seats'] ?? 1)),
            'roles' => array_values((array) ($row['roles'] ?? [])),
            'settings' => (array) ($row['settings'] ?? []),
            'plus' => array_values((array) ($row['plus'] ?? [])),
        ];
    }

    /** 'shop', 'depot', or null when the edition decides */
    public static function family(string $kind): ?string
    {
        return self::exists($kind) ? self::get($kind)['family'] : null;
    }

    /** @return list<string> permissions of a role no module template starts, [] when unknown */
    public static function madeRole(string $name): array
    {
        return array_values((array) (config('business_kinds.made_roles')[$name] ?? []));
    }

    /** @return array<string, array<string, mixed>> */
    private static function all(): array
    {
        $all = config('business_kinds.kinds');

        return is_array($all) ? $all : [];
    }
}
