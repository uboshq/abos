<?php

declare(strict_types=1);

namespace App\Modules\Pos\Support;

use App\Core\Services\SettingsService;

/**
 * ⭐ The device screens' switch (pos.device_screens) for a row Pos borrows from another module - the serial lookup is
 *   Inventory's page, so the row may not name a pos.* setting (ModuleDefinition: a guest row answers by its owner's setting);
 *   it only leaves the Retail menu through this shown_when, and the page stays open in Inventory (CO, 20 Dec 2026).
 */
final class DeviceScreens
{
    public const SETTING = 'pos.device_screens';

    public static function on(): bool
    {
        return (bool) app(SettingsService::class)->get(self::SETTING, true);
    }
}
