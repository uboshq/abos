<?php

declare(strict_types=1);

namespace App\Modules\Beauty\Pms;

use App\Modules\Beauty\Models\PmsLink;
use App\Modules\Beauty\Pms\Drivers\HttpPmsDriver;
use App\Modules\Beauty\Pms\Drivers\ManualPmsDriver;

/** শাখার সংযোগ → তার ড্রাইভার; অজানা নাম হলে হাতে মেলানো (কিছুই বাইরে যায় না) */
final class PmsDrivers
{
    public function for(PmsLink $link): PmsDriver
    {
        return match ($link->driver) {
            PmsLink::HTTP => app(HttpPmsDriver::class),
            default => app(ManualPmsDriver::class),
        };
    }
}
