<?php

declare(strict_types=1);

namespace App\Modules\Beauty\Listeners;

use App\Modules\Beauty\Prepaid\PrepaidReturns;
use App\Modules\Sales\Events\SalesReturnConfirmed;
use App\Modules\Sales\Models\SalesReturn;

/** ⭐ বিল ফেরত হলে আগাম থেকে দেওয়া সেবার সেশন বা টাকা ফেরে, আয় উল্টায় ([[PrepaidReturns]]) */
final class GivePrepaidBackWhenTheBillComesBack
{
    public function __construct(private readonly PrepaidReturns $returns) {}

    public function handle(SalesReturnConfirmed $event): void
    {
        $return = SalesReturn::query()->where('public_id', $event->publicId)->first();
        if ($return !== null) {
            // ⓘ ফেরত আগেই খাতায় — আগামের ভুলে কাউন্টার থামে না, খবর লগে
            try {
                $this->returns->salesReturn($return);
            } catch (\Throwable $e) {
                report($e);
            }
        }
    }
}
