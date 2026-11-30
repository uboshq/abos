<?php

declare(strict_types=1);

namespace App\Core\Support;

/**
 * ⭐ F&O রূপ (Dynamics 365 Finance and Operations) চালু কি না — হোমের ড্যাশবোর্ড ([[shell.fno.dashboard]]) এটা দেখে আঁকা হয়।
 *
 * ⓘ প্রিভিউ আর নিজের বানানো রূপও তার মূল রূপ ধরে ([[LookRegistry::lookFor()]]) — [[DynamicLook::on()]]-এর একই নিয়ম।
 */
final class FnoLook
{
    public const KEY = 'fno';

    public static function on(): bool
    {
        return LookRegistry::lookFor(LookPreview::orChosen(auth()->user()?->ui)) === self::KEY;
    }
}
