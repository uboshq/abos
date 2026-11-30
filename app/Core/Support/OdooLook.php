<?php

declare(strict_types=1);

namespace App\Core\Support;

/**
 * ⭐ "Apps" রূপ (Odoo 17 Enterprise) চালু কি না — হোমের অ্যাপের মেনু ([[shell.apps.home-menu]]) এটা দেখে আঁকা হয়।
 *
 * ⓘ প্রিভিউ আর নিজের বানানো রূপও তার মূল রূপ ধরে ([[LookRegistry::lookFor()]]) — [[DynamicLook::on()]]-এর একই নিয়ম।
 */
final class OdooLook
{
    public const KEY = 'apps';

    public static function on(): bool
    {
        return LookRegistry::lookFor(LookPreview::orChosen(auth()->user()?->ui)) === self::KEY;
    }
}
