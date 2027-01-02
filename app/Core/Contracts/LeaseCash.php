<?php

declare(strict_types=1);

namespace App\Core\Contracts;

/** ইজারার (IFRS 16) যে অঙ্ক অন্য বিবরণী চায় — ভাড়ায় যাওয়া টাকা (নগদ প্রবাহ) আর কোনো দিনের জের (বিলম্বিত কর); মডিউল না থাকলে শূন্য */
interface LeaseCash
{
    public function cashPaid(string $from, string $to, ?int $branchId): string;

    /** @return array{asset: string, liability: string}  গোটা কোম্পানির, ঐ দিনের খাতার জের */
    public function carryingOn(string $on): array;
}
