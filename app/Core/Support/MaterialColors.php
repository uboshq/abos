<?php

declare(strict_types=1);

namespace App\Core\Support;

use App\Models\User;

/**
 * ⭐ Material রূপের রঙের ধাঁচ — মানুষের নিজের বাছাই (মালিক, ৩ ডিসেম্বর ২০২৬: "ম্যাটেরিয়ালের ডিফল্ট কালার হচ্ছে বেগুনি …
 * বেগুনি, নীল, গুগলের যে কালারগুলো আছে সবগুলোই যাতে দেওয়া যায়, এটার জন্য একটা সিস্টেম রাখবা")।
 *
 * ⓘ প্রতিটা ধাঁচের পুরো M3 রঙের ভূমিকা (primary, surface, on-surface … আলো ও অন্ধকার) [[material-colors.css]]-এ, Google-এর
 *   material-color-utilities দিয়ে বানানো (scripts/material-colors.mjs)। এখানে কেবল নামের তালিকা আর কে কোনটা বেছেছে।
 * ⛔ তালিকা আর CSS-এর ব্লক একই হতে হবে — পরীক্ষা মেলায় ([[MaterialColorsTest]])।
 */
final class MaterialColors
{
    public const DEFAULT = 'purple';

    /** ক্রম = বাছাইয়ের ক্রম: বেগুনি (M3 baseline) প্রথমে, তারপর Google নীল, তারপর রংধনুর ক্রমে */
    public const ALL = ['purple', 'blue', 'indigo', 'cyan', 'teal', 'green', 'yellow', 'orange', 'red', 'pink', 'brown',
        // ⭐ পাঁচটা সবুজ (মালিক, ২০ ডিসেম্বর ২০২৬) — ভূমিকাগুলো scripts/material-colors.mjs বানায়
        'emerald', 'royal_emerald', 'jade', 'royal_green', 'mint'];

    /** ⭐ মেনু খোলার ধরন (মালিক, ৩ ডিসেম্বর ২০২৬: "২টার ব্যবস্থায় রাখবা, যে যেটা পছন্দ করে") — push: পাতা সরিয়ে পাশে বসে (ডিফল্ট);
     *  overlay: M3-এর modal expanded rail — পাতার উপরে ভাসে, পিছনে scrim, বাইরে চাপলে বা পাতা বাছলে বন্ধ */
    public const RAIL_MODES = ['push', 'overlay'];

    public static function railOf(?User $user): string
    {
        $saved = (string) (((array) ($user?->getAttribute('look_prefs') ?? []))['m3_rail'] ?? '');

        return in_array($saved, self::RAIL_MODES, true) ? $saved : 'push';
    }

    public static function chosen(?User $user): string
    {
        $saved = (string) (((array) ($user?->getAttribute('look_prefs') ?? []))['m3'] ?? '');

        return in_array($saved, self::ALL, true) ? $saved : self::DEFAULT;
    }
}
