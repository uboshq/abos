<?php

declare(strict_types=1);

namespace App\Modules\Beauty\Pms\Drivers;

use App\Modules\Beauty\Models\PmsLink;
use App\Modules\Beauty\Pms\PmsDriver;
use App\Modules\Beauty\Pms\PmsResult;
use App\Modules\Beauty\Pms\RoomChargePayload;

/**
 * ⭐ "হাতে মেলানো" — PMS-এর সাথে যন্ত্রের যোগ নেই। চার্জ "পাঠানো" মানে হোটেলের ফ্রন্ট ডেস্কের জন্য তালিকায় ওঠা; তাঁরা ফোলিওতে বসিয়ে
 *   নম্বর দিলে দিন-শেষের তালিকা থেকে "গৃহীত" ([[\App\Modules\Beauty\Pms\RoomCharges::markAccepted()]])। রুম-অতিথি যাচাই এখানে হয় না।
 */
final class ManualPmsDriver implements PmsDriver
{
    public function verifyGuest(PmsLink $link, string $room, string $guest): ?bool
    {
        return null;
    }

    public function post(PmsLink $link, RoomChargePayload $charge): PmsResult
    {
        return PmsResult::sent();
    }
}
