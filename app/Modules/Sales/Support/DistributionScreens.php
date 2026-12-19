<?php

declare(strict_types=1);

namespace App\Modules\Sales\Support;

use App\Core\Services\SettingsService;

/**
 * ⭐ A depot's distribution screens - routes, dealer targets, schemes, dealer commission, deposit notices and their matching,
 *   gate passes, delivery cost - leave a shop's menu (CO, 20 Dec 2026: a pharmacy's and a cosmetics shop's menu carried them).
 *
 * The switch is the company's setting [[SETTING]] (on by default: a company with no business kind, or an old one, sees everything
 * as before). Picking a business kind sets it ([[\App\Modules\SystemAdmin\Support\BusinessKindSetup]]): off in a shop, on in a
 * depot, a wholesaler and full access.
 *
 * ⛔ Not only hidden: the rows name the setting in module.php, so [[\App\Http\Middleware\RefuseSwitchedOffScreens]] answers their
 *   addresses with 404 exactly when the menu hides them. The one exception is dealer commission: the counter's staff commission
 *   row opens the same address, so that row only leaves the Sales menu ([[on()]] as its shown_when) and the address stays open.
 */
final class DistributionScreens
{
    public const SETTING = 'sales.distribution_screens';

    public static function on(): bool
    {
        return (bool) app(SettingsService::class)->get(self::SETTING, true);
    }
}
