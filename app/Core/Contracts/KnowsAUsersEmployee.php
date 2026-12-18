<?php

declare(strict_types=1);

namespace App\Core\Contracts;

/**
 * ⭐ কোন ব্যবহারকারী কোন কর্মী — HR জানে, কোর নয় (স্থায়ী সম্পদ ধাপ ৪, ১০ অক্টোবর ২০২৬)।
 *
 * ⓘ সম্পদের দায়িত্বে থাকা কর্মী নিজের সম্পদগুলো দেখেন আর বুঝে নিয়েছেন বলে স্বীকার করেন। তার জন্য জানতে হয় লগইন করা
 * মানুষটা কোন কর্মী। ⚠️ হিসাবের মডিউল HR-এর মডেল সরাসরি ছোঁয় না — উত্তরটা এই চুক্তি দিয়ে আসে। HR বন্ধ থাকলে কেউই কর্মী নন।
 */
interface KnowsAUsersEmployee
{
    /** এই কোম্পানিতে ব্যবহারকারীর কর্মী-আইডি, না থাকলে null */
    public function employeeIdOf(int $userId): ?int;

    /**
     * ⭐ কাউন্টারের "নিজের ঘর" — পদের নাম আর কর্মী নম্বর; কর্মী না হলে দুটোই ফাঁকা (fc20: বিক্রয় HR-এর মডেল ছোঁয় না)।
     *
     * @return array{role: string, code: string}
     */
    public function badgeOf(int $userId): array;
}
