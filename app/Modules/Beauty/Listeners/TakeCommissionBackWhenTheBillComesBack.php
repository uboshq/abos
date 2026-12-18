<?php

declare(strict_types=1);

namespace App\Modules\Beauty\Listeners;

use App\Modules\Beauty\Commission\BeautyCommissionFeed;
use App\Modules\Sales\Events\SalesReturnConfirmed;
use App\Modules\Sales\Models\SalesReturn;

/** ⭐ বিল ফেরত হলে সেই লাইনের কমিশন উল্টো সারিতে ([[BeautyCommissionFeed::salesReturn()]]) */
final class TakeCommissionBackWhenTheBillComesBack
{
    public function __construct(private readonly BeautyCommissionFeed $feed) {}

    public function handle(SalesReturnConfirmed $event): void
    {
        $return = SalesReturn::query()->where('public_id', $event->publicId)->first();
        if ($return !== null) {
            $this->feed->salesReturn($return);
        }
    }
}
