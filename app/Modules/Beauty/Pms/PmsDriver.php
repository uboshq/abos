<?php

declare(strict_types=1);

namespace App\Modules\Beauty\Pms;

use App\Modules\Beauty\Models\PmsLink;

/**
 * ⭐ হোটেলের PMS-এর সাথে কথা বলার চুক্তি (পরিকল্পনার সারি 95) — Opera বা অন্য যেকোনো PMS একটা ড্রাইভার।
 *
 * ⓘ দুটো আছে: [[Drivers\ManualPmsDriver]] (PMS-এর সাথে যোগ নেই — হোটেলের ডেস্ক হাতে বসায়, এখানে হাতে মেলানো) আর
 *   [[Drivers\HttpPmsDriver]] (সাধারণ HTTP: JSON-এ পাঠানো, HMAC-চিহ্নসহ, Idempotency-Key)। নতুন PMS = নতুন ড্রাইভার, [[PmsDrivers]]-এ এক সারি।
 * ⛔ একই চার্জ দুবার পাঠালে PMS-এ দুবার বসবে না — চাবি ([[RoomChargePayload::$key]]) প্রতিটা চেষ্টায় একই।
 */
interface PmsDriver
{
    /**
     * রুম আর অতিথির নাম মেলে কিনা — true মেলে, false মেলে না (বিল রুমে যায় না), null যাচাই করা গেল না (হাতে মেলানো, বা PMS সাড়া দেয়নি)।
     */
    public function verifyGuest(PmsLink $link, string $room, string $guest): ?bool;

    public function post(PmsLink $link, RoomChargePayload $charge): PmsResult;
}
