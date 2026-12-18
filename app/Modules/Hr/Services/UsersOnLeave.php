<?php

declare(strict_types=1);

namespace App\Modules\Hr\Services;

use App\Core\Contracts\PeopleOnLeave;
use App\Modules\Hr\Models\LeaveApplication;

/**
 * ⭐ কে কোন দিন ছুটিতে — অনুমোদিত ছুটির আবেদন, দিনটা শুরু আর শেষের মধ্যে, কর্মীর সারির `user_id` ধরে ([[PeopleOnLeave]])।
 * ⓘ কোম্পানির দেয়াল মডেলেই ([[BelongsToCompany]])। অপেক্ষমাণ, বাতিল বা ফেরানো আবেদন ছুটি নয়।
 */
final class UsersOnLeave implements PeopleOnLeave
{
    public function onLeave(array $userIds, string $date): array
    {
        if ($userIds === []) {
            return [];
        }

        return LeaveApplication::query()
            ->where('hr_leave_applications.status', LeaveApplication::APPROVED)
            ->whereDate('hr_leave_applications.from_date', '<=', $date)
            ->whereDate('hr_leave_applications.to_date', '>=', $date)
            ->join('hr_employees as e', 'e.id', '=', 'hr_leave_applications.employee_id')
            ->whereIn('e.user_id', $userIds)
            ->distinct()->pluck('e.user_id')->map(fn ($id) => (int) $id)->values()->all();
    }
}
