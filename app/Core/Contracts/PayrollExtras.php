<?php

declare(strict_types=1);

namespace App\Core\Contracts;

/**
 * ⭐ বেতনের বাড়তি আয়ের সারি — অন্য কাজের পাওনা যা মাসের বেতনে যায় (বিউটি: অনুমোদিত কমিশন আর টিপ, [[CommissionEngine]])।
 *   HR-এর বেতন কেবল এই দরজা ডাকে, কোনো ইঞ্জিন বা মডিউলের নাম জানে না। ডিফল্ট [[\App\Core\Services\NoPayrollExtras]] খালি — কারো বেতন এক টাকাও বদলায় না।
 * ⓘ খাতায় তোলে HR নিজের পোস্টিং দিয়ে: প্রতিটা সারির `account` খাতের কোড (কমিশন বেতন-খরচে, টিপ ২১৫৮-এর বিপরীতে — খরচে নয়)।
 */
interface PayrollExtras
{
    /**
     * কর্মচারীর এক মাসের বাড়তি সারি (মাস = সেই মাসের প্রথম দিন, YYYY-MM)।
     *
     * `$payrollRef` = বেতনের রান ("payroll:<id>") — দিলে খসড়ার দাগ রানের নামে, বাতিলে [[unsettled()]] সেটা খোলে।
     *
     * @return list<array{head: string, amount: string, label_en: string, label_bn: string, account: string}>
     */
    public function forMonth(int $employeeId, string $month, ?string $payrollRef = null): array;

    /** বেতন নিশ্চিত হলো — এই সারিগুলো আর দ্বিতীয়বার আসবে না। */
    public function settled(int $employeeId, string $month, string $payrollRef): void;

    /** নিশ্চিত বেতন বাতিল হলো — সারিগুলো আবার পাওনা। */
    public function unsettled(string $payrollRef): void;
}
