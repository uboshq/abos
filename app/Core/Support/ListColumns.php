<?php

declare(strict_types=1);

namespace App\Core\Support;

use App\Core\Services\SettingsService;
use Throwable;

/**
 * ⭐ তালিকার কোন কলাম লুকানো — স্থায়ী (মালিক, ২০ ডিসেম্বর ২০২৬: "একবার সেট আপ করে থাকে … পার্মানেন্ট এগুলাই শো করলো")।
 *
 * <p>ক্রম:
 *   ১. ঠিকানায় `hide` থাকলে সেটাই (ফাঁকা = সব দেখাও) — পাঠানো লিংকে সহকর্মী ঠিক একই কলাম দেখেন, আগের মতোই;
 *   ২. নইলে কোম্পানির রাখা পছন্দ (`list.hidden_columns`: পর্দা → লুকানো কলাম) — মালিক/অ্যাডমিন "সবার জন্য রাখুন" চাপলে;
 *   ৩. নইলে ব্যবসার ধরনের শুরুর নিয়ম ([[DEFAULTS]]) — দোকানে রিজার্ভ/হোল্ড/ফ্রি/বসানো-হয়নি লাগে না।
 * <p>ⓘ সেটিং কোম্পানির ([[SettingsService]] কোম্পানি ধরে), তাই এক কোম্পানির পছন্দ আরেকটায় যায় না।
 */
final class ListColumns
{
    public const SETTING = 'list.hidden_columns';

    /** পর্দা → ব্যবসার ধারা → শুরুতে লুকানো কলাম */
    public const DEFAULTS = [
        'inventory.stock.index' => [
            'shop' => ['reserved', 'hold', 'free', 'free_available', 'unplaced', 'unplaced_free'],
        ],
    ];

    /** এই অনুরোধের পর্দার চাবি — দৃশ্য সংরক্ষণের একই ([[ScreenAddress::of()]]) */
    public static function screen(): string
    {
        return (string) (ScreenAddress::of(request()->route()) ?? '');
    }

    /** @return list<string> */
    public static function hidden(?string $screen = null): array
    {
        if (request()->has('hide')) {
            return self::parse(PhoneInput::posted(request(), 'hide'));
        }

        $screen ??= self::screen();

        return $screen === '' ? [] : (self::saved($screen) ?? self::kindDefault($screen));
    }

    /** কোম্পানির রাখা পছন্দ — না থাকলে null (তখন শুরুর নিয়ম) */
    public static function saved(string $screen): ?array
    {
        try {
            $all = app(SettingsService::class)->get(self::SETTING);
        } catch (Throwable) {
            return null;
        }

        $all = is_string($all) ? json_decode($all, true) : $all;

        return is_array($all) && array_key_exists($screen, $all) ? self::parse((string) $all[$screen]) : null;
    }

    /** কোম্পানির পছন্দ রাখা; [$hidden] ফাঁকা = সব দেখাও (শুরুর নিয়মও নয়) */
    public static function save(string $screen, array $hidden): void
    {
        $settings = app(SettingsService::class);
        $all = $settings->get(self::SETTING);
        $all = is_string($all) ? (json_decode($all, true) ?: []) : (is_array($all) ? $all : []);
        $all[$screen] = implode(',', self::parse(implode(',', $hidden)));
        $settings->set(self::SETTING, $all);
    }

    /** @return list<string> */
    private static function kindDefault(string $screen): array
    {
        $byKind = self::DEFAULTS[$screen] ?? [];
        if ($byKind === []) {
            return [];
        }

        try {
            $kind = app(CreateMenu::class)->kind();
        } catch (Throwable) {
            return [];
        }

        return $byKind[$kind] ?? [];
    }

    /** @return list<string> */
    private static function parse(string $raw): array
    {
        return array_values(array_unique(array_filter(array_map(
            fn (string $k) => trim($k),
            explode(',', $raw),
        ), fn (string $k) => $k !== '' && preg_match('/^[a-z0-9_.]{1,60}$/', $k) === 1)));
    }
}
