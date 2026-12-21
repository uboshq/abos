<?php

declare(strict_types=1);

namespace App\Modules\Inventory\Support;

use App\Core\Services\SettingsService;
use App\Core\Support\Edition;

/**
 * ⭐ Inventory's own "serial numbers" row — in Managio the Retail menu carries the same page ("IMEI / serial lookup") while
 *   the device screens are on, so this row steps aside then; elsewhere, or with the device screens off, it stays
 *   (deep audit, 21 Dec 2026: one page, one place in the shop's menu). ⓘ Reads the setting by its key — Inventory does not
 *   know the Pos module's classes.
 */
final class SerialRow
{
    public static function shown(): bool
    {
        return Edition::isNot('managio') || ! (bool) app(SettingsService::class)->get('pos.device_screens', true);
    }
}
