<?php

declare(strict_types=1);

namespace App\Modules\Crm\Services;

use RuntimeException;

/** ক্যালেন্ডার না বলল ([[CalendarSync]]) — `lostKey` হলে জোড়া বন্ধ, মানুষকে আবার জুড়তে হবে */
final class CalendarRefused extends RuntimeException
{
    public function __construct(string $message, public readonly bool $lostKey = false)
    {
        parent::__construct($message);
    }
}
