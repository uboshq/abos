<?php

declare(strict_types=1);

namespace App\Modules\Commerce\Services;

use App\Modules\Commerce\Models\OnlineOrder;
use App\Modules\Commerce\Models\OrderNote;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * ⭐ গ্যাপ ২৬ — অনলাইন অর্ডারে কর্মীদের ভেতরের নোট (Shopify-র order timeline comment-এর মতো)।
 *
 * ⓘ অর্ডারের পাতায় নতুনটা আগে, কে আর কখন; ⛔ কেবল যোগ — বদলানো বা মোছা নয়; এক অর্ডারে বড়জোর [[MAX_PER_ORDER]]টা
 *    (অর্ডারের সারি তালা দিয়ে গোনা); ক্রেতার কোনো পাতা, বার্তা, webhook বা CSV-তে যায় না।
 */
final class OrderNotes
{
    public const MAX_PER_ORDER = 200;

    public function add(OnlineOrder $order, string $body, ?int $userId): OrderNote
    {
        $body = trim($body);

        if ($body === '') {
            throw ValidationException::withMessages(['body' => __('commerce::order_note.refuse.empty')]);
        }

        return DB::transaction(function () use ($order, $body, $userId): OrderNote {
            OnlineOrder::query()->whereKey($order->id)->lockForUpdate()->firstOrFail();

            if (OrderNote::query()->where('online_order_id', $order->id)->count() >= self::MAX_PER_ORDER) {
                throw ValidationException::withMessages(['body' => __('commerce::order_note.refuse.too_many', ['max' => self::MAX_PER_ORDER])]);
            }

            return OrderNote::query()->create([
                'company_id' => $order->company_id,
                'online_order_id' => $order->id,
                'body' => $body,
                'created_by' => $userId,
            ]);
        });
    }
}
