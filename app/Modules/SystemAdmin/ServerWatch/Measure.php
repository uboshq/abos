<?php

declare(strict_types=1);

namespace App\Modules\SystemAdmin\ServerWatch;

/**
 * ⓘ A server measurement as a number — CPU %, bytes, °C, seconds, Mbps. The one place the server watch turns text from
 *   `/proc`, `uapi`, Prometheus or the database into a float.
 *
 * ⛔ Never money and never a quantity of goods: nothing here reaches a ledger, a stock count or a bill
 *   ([[MoneyIsNeverAFloatTest]] lists this one file instead of every reader).
 */
final class Measure
{
    public static function of(mixed $value): float
    {
        return is_scalar($value) || $value === null ? (float) $value : 0.0;
    }
}
