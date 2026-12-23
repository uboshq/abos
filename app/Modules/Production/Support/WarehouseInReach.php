<?php

declare(strict_types=1);

namespace App\Modules\Production\Support;

use App\Modules\Inventory\Models\Warehouse;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

/**
 * ⛔ কারখানার ফর্মের গুদাম — ফর্ম যা দেখায় ঠিক তা-ই: এই কোম্পানির, এই মানুষের নাগালের ([[Warehouse]]-এর নিজের পাহারা, শাখা/গুদামের
 *   সীমা) আর চালু গুদাম। আগে কেবল কোম্পানি দেখা হত (প্রোডাকশন নিরীক্ষা, ২৩ ডিসেম্বর ২০২৬): নাগালের বাইরের গুদামের id হাতে বসালে
 *   আদেশ বসত, আর কাঁচামাল দিতে গেলে ৪০৪ — অন্য শাখার গুদামের নামে আদেশ ঝুলে থাকত।
 */
final class WarehouseInReach implements ValidationRule
{
    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (! is_numeric($value) || ! Warehouse::query()->active()->whereKey((int) $value)->exists()) {
            $fail(__('validation.exists', ['attribute' => __('production::field.warehouse')]));
        }
    }
}
