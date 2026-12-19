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
    /**
     * ⭐ Several kinds in one company (owner, 20 Dec 2026: a mobile shop that is also a gadget shop) - one plan, the union:
     *   modules, counter kinds, roles and "+" items together; seats the largest; family depot if any kind is a depot, full access
     *   (no family) if any kind is full access, else shop; settings - a switch that opens screens is on if any kind turns it on,
     *   any other value the first kind's that names it.
     * ⓘ A full-access kind (modules null) opens every module; a kind with no counter list (a depot) adds no counter kinds.
     *
     * @param  list<string>  $kinds
     * @return array{family: ?string, modules: ?list<string>, pos: ?list<string>, seats: int, roles: list<string>, settings: array<string, mixed>, plus: list<string>}
     */
    public static function merged(array $kinds): array
    {
        $kinds = self::normalise($kinds);
        if (count($kinds) === 1) {
            return self::get($kinds[0]);
        }

        $specs = array_map(self::get(...), $kinds);
        $families = array_map(fn (array $s): ?string => $s['family'], $specs);
        $modules = in_array(null, array_column($specs, 'modules'), true) ? null
            : array_values(array_unique(array_merge(...array_map(fn (array $s): array => (array) $s['modules'], $specs))));
        $pos = array_values(array_filter(array_column($specs, 'pos'), fn ($p): bool => $p !== null));

        $settings = [];
        foreach ($specs as $spec) {
            foreach ($spec['settings'] as $key => $value) {
                if (! array_key_exists($key, $settings)) {
                    $settings[$key] = $value;
                } elseif (is_bool($value) && $value) {
                    $settings[$key] = true;
                }
            }
        }

        return [
            'family' => in_array('depot', $families, true) ? 'depot' : (in_array(null, $families, true) ? null : 'shop'),
            'modules' => $modules,
            'pos' => $pos === [] ? null : array_values(array_unique(array_merge(...$pos))),
            'seats' => max(array_column($specs, 'seats')),
            'roles' => array_values(array_unique(array_merge(...array_column($specs, 'roles')))),
            'settings' => $settings,
            'plus' => array_values(array_unique(array_merge(...array_column($specs, 'plus')))),
        ];
    }

    /**
     * ⓘ A list of kinds as one clean list: known kinds only, each once, in the order given; full access alone stands for "all", so
     *   it swallows the rest. An empty list is full access.
     *
     * @param  list<string>|string  $kinds
     * @return list<string>
     */
    public static function normalise(array|string $kinds): array
    {
        $out = [];
        foreach ((array) $kinds as $kind) {
            $kind = strtolower(trim((string) $kind));
            if (self::exists($kind) && ! in_array($kind, $out, true)) {
                $out[] = $kind;
            }
        }

        return $out === [] || in_array(self::FULL, $out, true) ? [self::FULL] : $out;
    }

    /** @param  list<string>  $kinds  the family of several kinds together ([[merged()]]) */
    public static function familyOf(array $kinds): ?string
    {
        $known = array_values(array_filter($kinds, self::exists(...)));

        return $known === [] ? null : self::merged($known)['family'];
    }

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
