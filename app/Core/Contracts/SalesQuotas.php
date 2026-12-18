<?php

declare(strict_types=1);

namespace App\Core\Contracts;

/**
 * ⭐ CRM ষষ্ঠ তালিকা ৪৫ — বিক্রয়কর্মীর মাসের লক্ষ্য (quota) আর অর্জন, অন্য মডিউলের চোখে।
 *
 * ⓘ লক্ষ্য বিক্রির নিজের খাতা (sal_targets), অর্জন বিক্রির বিল − ফেরত, নিট ([[SalesTargetService::achievedByUser()]]) —
 *   CRM এখানে দিয়ে পড়ে, বিক্রির ক্লাস সরাসরি নয়। বিক্রি বন্ধ = null ([[NoSalesQuotas]])।
 * ⛔ শাখার দেয়াল: $branchIds দিলে কেবল সেই শাখার লক্ষ্য আর বিল; null = সব শাখা।
 */
interface SalesQuotas
{
    /**
     * @param  string  $month  মাসের ১ তারিখ (Y-m-d)
     * @param  list<int>|null  $branchIds
     * @return array<int, array{quota: ?string, achieved: string}>|null  জন → লক্ষ্য (না দেওয়া = null) আর অর্জন
     */
    public function month(string $month, ?array $branchIds): ?array;
}
