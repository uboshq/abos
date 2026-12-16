<?php

declare(strict_types=1);

namespace App\Core\Support;

/**
 * ⭐ কোন সংস্করণে চলছে — `config('abos.edition')` (abos = ABOS/আদি/ডেমো, managio = Managio)।
 * ⓘ মেনুর সারির `shown_when`-এ লাগে: একই সারি এক সংস্করণে দেখায়, অন্যটায় নয় (মালিক, ১৬ ডিসেম্বর ২০২৬: "সরাসরি গুডস রিসিভ
 *   আদি কর্পোরেশনে, সরাসরি ক্রয় ম্যানেজিওতে — দুই জায়গায় দুই রকম")।
 */
final class Edition
{
    public static function is(string $edition): bool
    {
        return config('abos.edition') === $edition;
    }

    public static function isNot(string $edition): bool
    {
        return ! self::is($edition);
    }
}
