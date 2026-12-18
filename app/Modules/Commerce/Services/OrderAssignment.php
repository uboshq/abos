<?php

declare(strict_types=1);

namespace App\Modules\Commerce\Services;

use App\Models\User;
use App\Modules\Commerce\Models\OnlineOrder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * ⭐ গ্যাপ ৫০ — অর্ডার একজন কর্মীকে দেওয়া।
 * ⓘ কেবল এই কোম্পানির চালু ব্যবহারকারী, যাঁর কমার্স দেখার চাবি আছে; খালি = কাউকে নয়।
 * ⓘ বদল অর্ডারের অডিটেই ধরা পড়ে (IsAudited) — আলাদা খাতা নয়।
 */
final class OrderAssignment
{
    public const MAX_STAFF = 300;

    /** @return Collection<int, User> */
    public function staff(int $companyId): Collection
    {
        return User::query()->where('is_active', true)
            ->whereHas('companies', fn ($q) => $q->whereKey($companyId))
            ->orderBy('name')->limit(self::MAX_STAFF)->get()
            ->filter(fn (User $u) => $u->can('commerce.view'))->values();
    }

    public function assign(OnlineOrder $order, ?int $userId): OnlineOrder
    {
        if ($userId !== null && ! $this->staff((int) $order->company_id)->contains('id', $userId)) {
            throw ValidationException::withMessages(['assigned_to' => __('commerce::order_assign.refuse.not_staff')]);
        }

        return DB::transaction(function () use ($order, $userId) {
            $fresh = OnlineOrder::query()->whereKey($order->id)->lockForUpdate()->firstOrFail();

            if ($fresh->assigned_to === $userId) {
                return $fresh;
            }

            $fresh->update(['assigned_to' => $userId, 'assigned_at' => $userId === null ? null : now()]);

            return $fresh;
        });
    }
}
