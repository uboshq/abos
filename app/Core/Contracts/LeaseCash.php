<?php

declare(strict_types=1);

namespace App\Core\Contracts;

/** ইজারার (IFRS 16) ভাড়ায় এই সময়ে কত টাকা গেছে — নগদ প্রবাহের বিবরণী অর্থায়নের ভাগে দেখায়; মডিউল না থাকলে শূন্য */
interface LeaseCash
{
    public function cashPaid(string $from, string $to, ?int $branchId): string;
}
