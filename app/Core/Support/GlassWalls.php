<?php

declare(strict_types=1);

namespace App\Core\Support;

use App\Models\User;

/**
 * ⭐ লিকুইড গ্লাসের পটভূমির ছবি — মালিকের অনুমোদিত নমুনার তালিকা, একই ক্রমে (NEXUS, "রূপ — লিকুইড গ্লাস ও মেটেরিয়াল, চূড়ান্ত নমুনা
 * (২ ডিসেম্বর ২০২৬)"; ABOS-এ Navy-র জায়গায়, মালিক ২ ডিসেম্বর ২০২৬)।
 *
 * ⓘ `light` — হালকা ছবি; তাতে লেখা কালো #1d1d1f আর চিহ্ন নীল #0071e3 (iOS-এর মতো, [[glass-look.css]] `data-glass-light`)।
 * ⓘ ছবিগুলো `public/looks/glass/`-এ; উৎস iOS/iPadOS 27 "Celosia"। ⛔ live-এ যাওয়ার আগে মালিকের হ্যাঁ লাগবে (Apple-এর আঁকা)।
 * ⓘ বাছাই ব্যবহারকারী ধরে সার্ভারে — `users.look_prefs.wall` ([[GlassPrefs]], প্রোফাইল মেনুর "কাচ" অংশ)।
 */
final class GlassWalls
{
    public const DEFAULT = 'iph';

    /** @return array<string, array{file: string, label: string, light: bool}> */
    public static function all(): array
    {
        return [
            'iph' => ['file' => 'purple-iphone.jpg', 'label' => 'বেগুনি (iPhone)', 'light' => false],
            'purple' => ['file' => 'Purple.jpg', 'label' => 'বেগুনি', 'light' => false],
            'dark' => ['file' => 'iOS27_Default_Dark.jpg', 'label' => 'রাত', 'light' => false],
            'darkw' => ['file' => 'iPadOS27_Default_Dark_Landscape.jpg', 'label' => 'রাত চওড়া', 'light' => false],
            'dark-ink' => ['file' => 'Dark-Ink.jpg', 'label' => 'কালি গাঢ়', 'light' => false],
            'ink' => ['file' => 'Ink.jpg', 'label' => 'কালি', 'light' => false],
            'dark-blue' => ['file' => 'Dark-Blue.jpg', 'label' => 'গাঢ় নীল', 'light' => false],
            'blue' => ['file' => 'iOS27_Blue.jpg', 'label' => 'নীল', 'light' => false],
            'teal' => ['file' => 'Teal.jpg', 'label' => 'সবুজাভ', 'light' => false],
            'red' => ['file' => 'Red.jpg', 'label' => 'লাল', 'light' => false],
            'pink' => ['file' => 'iOS27_Pink.jpg', 'label' => 'গোলাপি', 'light' => false],
            'dark-brown' => ['file' => 'Dark-Brown.jpg', 'label' => 'গাঢ় বাদামি', 'light' => false],
            'brown' => ['file' => 'Brown.jpg', 'label' => 'বাদামি', 'light' => true],
            'mud' => ['file' => 'Mud.jpg', 'label' => 'মাটি', 'light' => true],
            'gold' => ['file' => 'Gold.jpg', 'label' => 'সোনা', 'light' => true],
            'orange' => ['file' => 'iOS27_Orange.jpg', 'label' => 'সোনালি', 'light' => true],
            'gray' => ['file' => 'Stale-Gray.jpg', 'label' => 'ধূসর', 'light' => true],
            'day' => ['file' => 'iOS27_Default_Light.jpg', 'label' => 'দিন', 'light' => true],
            'dayw' => ['file' => 'iPadOS27_Default_Light_Landscape.jpg', 'label' => 'দিন চওড়া', 'light' => true],
        ];
    }

    /** @return array{key: string, file: string, label: string, light: bool} */
    public static function chosen(?User $user): array
    {
        $all = self::all();
        $key = (string) (((array) ($user?->getAttribute('look_prefs') ?? []))['wall'] ?? self::DEFAULT);
        $key = isset($all[$key]) ? $key : self::DEFAULT;

        return ['key' => $key, ...$all[$key]];
    }

    /** হালকা ছবি কি না — কেবল লিকুইড গ্লাস রূপে (Navy-র চাবি) */
    public static function lightFor(?User $user): bool
    {
        $look = LookRegistry::lookFor(LookPreview::orChosen($user?->ui));

        return $look === 'navy' && self::chosen($user)['light'];
    }
}
