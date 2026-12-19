<?php

declare(strict_types=1);

namespace App\Core\Contracts;

/**
 * ⭐ কে কোন দিন ছুটিতে — HR-এর কথা, অন্য মডিউলের জন্য (CRM পঞ্চম ফাঁক ৩৭: লিড বণ্টনে ছুটির মানুষ বাদ)।
 *
 * ⓘ HR চালু থাকলে অনুমোদিত ছুটির আবেদন থেকে ([[\App\Modules\Hr\Services\UsersOnLeave]]); HR বন্ধ থাকলে [[\App\Core\Services\NoPeopleOnLeave]] —
 *   কেউ ছুটিতে নেই, তাই বণ্টন আগের মতোই চলে, ভাঙে না।
 */
interface PeopleOnLeave
{
    /**
     * এই মানুষদের মধ্যে যাঁরা `$date` দিনে অনুমোদিত ছুটিতে
     *
     * @param  list<int>  $userIds
     * @return list<int>
     */
    public function onLeave(array $userIds, string $date): array;
}
