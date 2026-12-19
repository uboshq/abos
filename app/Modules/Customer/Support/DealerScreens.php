<?php

declare(strict_types=1);

namespace App\Modules\Customer\Support;

use App\Core\Services\SettingsService;

/**
 * ⭐ The dealer screens - dealer list, dealer bindings, field force - belong to a depot (CO, 20 Dec 2026: a restaurant's menu
 *   showed them and they opened).
 *
 * The switch is the company's setting [[SETTING]] (on by default: a company without a business kind, or an old one, sees
 * everything as before). Picking a business kind sets it from the kind's family ([[\App\Modules\SystemAdmin\Support\BusinessKindSetup]]):
 * off in a shop, on in a depot and in full access.
 *
 * ⛔ Not only hidden: the bindings and field force rows name the setting in module.php, so [[\App\Http\Middleware\RefuseSwitchedOffScreens]]
 *   answers their addresses (and their POSTs) with 404 exactly when the menu hides them. The dealer list row opens the one
 *   customer list every shop uses (customer.index), so only its "dealer" row leaves the menu ([[on()]] as its shown_when) - the
 *   list itself stays open under its own name.
 */
final class DealerScreens
{
    public const SETTING = 'customer.dealer_screens';

    public static function on(): bool
    {
        return (bool) app(SettingsService::class)->get(self::SETTING, true);
    }

    /** ডিলারের পর্দা বন্ধ — মেনুতে তখন একই তালিকা "সব গ্রাহক" নামে */
    public static function off(): bool
    {
        return ! self::on();
    }
}
