<?php

declare(strict_types=1);

namespace App\Modules\Beauty\Support;

use App\Core\Services\DataScope;
use App\Models\User;

/**
 * ⭐ বিউটির শাখার দেয়াল — বুকিং (Appointment) মডেলে শাখার scope নেই (ক্যালেন্ডার আর অনলাইন বুকিং সব শাখা দেখে),
 * তাই এক-একটা সারি খোলার পথে এখানে মেলানো: ব্যবহারকারী যে শাখাগুলো দেখেন তার বাইরে হলে ৪০৪ (Tab3-এর review, ১৯ ডিসেম্বর ২০২৬)।
 * ⓘ [[DataScope::viewBranchIds()]] null = সব শাখা।
 */
final class BranchWall
{
    public static function allows(?User $user, int|string|null $branchId): bool
    {
        if (! $user instanceof User) {
            return false;
        }
        $ids = app(DataScope::class)->viewBranchIds($user);
        if ($ids === null) {
            return true;
        }

        return $branchId !== null && in_array((int) $branchId, array_map('intval', $ids), true);
    }

    /** অন্য শাখার হলে ৪০৪ — আছে কি না তাও বলা নয় */
    public static function guard(?User $user, int|string|null $branchId): void
    {
        abort_unless(self::allows($user, $branchId), 404);
    }
}
