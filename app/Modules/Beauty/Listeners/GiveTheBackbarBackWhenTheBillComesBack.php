<?php

declare(strict_types=1);

namespace App\Modules\Beauty\Listeners;

use App\Core\Engines\Backbar\BackbarEngine;
use App\Modules\Sales\Events\SalesReturnConfirmed;
use App\Modules\Sales\Models\SalesReturn;

/** ⭐ বিল ফেরত হলে সেই সেবার খরচ-হওয়া মাল উল্টো সারিতে মজুদে ([[BackbarEngine::salesReturn()]]) */
final class GiveTheBackbarBackWhenTheBillComesBack
{
    public function __construct(private readonly BackbarEngine $backbar) {}

    public function handle(SalesReturnConfirmed $event): void
    {
        $return = SalesReturn::query()->where('public_id', $event->publicId)->first(['id']);
        if ($return !== null) {
            // ⓘ ফেরত আগেই খাতায় — মালের ভুলে কাউন্টার থামে না, খবর লগে
            try {
                $this->backbar->salesReturn((int) $return->id);
            } catch (\Throwable $e) {
                report($e);
            }
        }
    }
}
