<?php

declare(strict_types=1);

namespace App\Core\Support;

use App\Models\User;

/**
 * ⭐ লিকুইড গ্লাসের নিয়ন্ত্রণ — স্বচ্ছতা (--ga), চকচকে (--gs), ঝাপসা (--gb), বাঁকানো আলো (লেন্সের scale) আর পটভূমির ছবি;
 * ব্যবহারকারী ধরে সার্ভারে (`users.look_prefs`)। মান নমুনার চূড়ান্ত পরিকল্পনা থেকে (মালিক, ২ ডিসেম্বর ২০২৬)।
 *
 * ⓘ তিন প্রস্তুত ধাঁচ — খুব স্বচ্ছ · স্বাভাবিক · ঘোলা কাচ। ⛔ সীমার বাইরের মান সার্ভার নেয় না ([[clean()]])।
 */
final class GlassPrefs
{
    /** @var array{ga: float, gs: float, gb: int, lens: int} */
    public const DEFAULTS = ['ga' => 0.03, 'gs' => 1.0, 'gb' => 6, 'lens' => 60];

    /** @var array<string, array{ga: float, gs: float, gb: int, lens: int}> */
    public const PRESETS = [
        'clear' => ['ga' => 0.0, 'gs' => 1.0, 'gb' => 2, 'lens' => 60],
        'normal' => self::DEFAULTS,
        'frosted' => ['ga' => 0.18, 'gs' => 0.8, 'gb' => 22, 'lens' => 30],
    ];

    /** @var array<string, array{0: float, 1: float}> নিয়ন্ত্রণের সীমা */
    public const RANGES = ['ga' => [0.0, 0.4], 'gs' => [0.0, 1.5], 'gb' => [0.0, 40.0], 'lens' => [0.0, 120.0]];

    /** @return array{wall: string, ga: float, gs: float, gb: int, lens: int} */
    public static function of(?User $user): array
    {
        $saved = (array) ($user?->getAttribute('look_prefs') ?? []);

        return ['wall' => GlassWalls::chosen($user)['key'], ...self::clean($saved)];
    }

    /**
     * @param  array<string, mixed>  $input
     * @return array{ga: float, gs: float, gb: int, lens: int}
     */
    public static function clean(array $input): array
    {
        $out = self::DEFAULTS;
        foreach (self::RANGES as $key => [$min, $max]) {
            if (isset($input[$key]) && is_numeric($input[$key])) {
                $value = max($min, min($max, (float) $input[$key]));
                $out[$key] = in_array($key, ['gb', 'lens'], true) ? (int) round($value) : round($value, 3);
            }
        }

        return $out;
    }

    /** `<html style>`-এর ঘর — কেবল লিকুইড গ্লাস রূপে */
    public static function style(?User $user): string
    {
        if (LookRegistry::lookFor(LookPreview::orChosen($user?->ui)) !== 'glass') {
            return '';
        }

        $p = self::of($user);

        return ";--ga:{$p['ga']};--gs:{$p['gs']};--gb:{$p['gb']}px";
    }
}
