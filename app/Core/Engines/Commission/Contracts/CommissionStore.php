<?php

declare(strict_types=1);

namespace App\Core\Engines\Commission\Contracts;

use Carbon\CarbonImmutable;

/**
 * ⭐ কমিশন ইঞ্জিনের ডাটা-দরজা — ইঞ্জিন Core-এ, পরিকল্পনা আর সারি মডিউলে (বিউটি: bw_commission_plans, bw_pay_terms, bw_commission_lines;
 *   টিপ bw_tips থেকে)। মডিউল `module.php`-র `bindings`-এ বাস্তবায়ন দেয়। সারি লেখা কেবল ইঞ্জিনের ডাকে।
 */
interface CommissionStore
{
    /**
     * কর্মীর পাওনার ধরন (staff | chair_rental | freelance) আর নিয়ম; কর্মী না থাকলে null।
     *
     * @return array{model: string, rules: array<string, mixed>, rent_amount: ?string, freelance_percent: ?string}|null
     */
    public function terms(int $professionalId): ?array;

    /**
     * একটা সারি — একই (কর্মী, উৎস, উৎসের সূত্র) আগে থাকলে কিছু না করে false।
     *
     * @param array{branch_id: ?int, professional_id: int, source: string, source_ref: string, base: string, amount: string, period: string, note?: ?string} $line
     */
    public function addLine(array $line): bool;

    /** এক উৎস-সূত্রের সব সারি (উল্টো সারি বানাতে)। @return list<array{professional_id: int, branch_id: ?int, source: string, base: string, amount: string, period: string}> */
    public function linesByRef(string $sourceRef): array;

    /** কর্মীর মাসের এক উৎসের ভিত্তি আর টাকার যোগ। @return array{base: string, amount: string} */
    public function sums(int $professionalId, string $period, string $source): array;

    /** মাসে যাঁদের সারি আছে বা ধরন বসানো আছে। @return list<int> */
    public function professionals(string $period): array;

    /** মাসে কর্মীর আবার-বুকিং (গ্রাহক যাওয়ার আগেই পরের বুকিং) কয়টা। */
    public function rebookings(int $professionalId, CarbonImmutable $from, CarbonImmutable $to): int;

    /** শাখার এক দিনের পুলের টিপ (কর্মী না বাছা টিপ), মোট। */
    public function pooledTips(int $branchId, CarbonImmutable $day): string;

    /** মাসে কোন শাখার কোন দিনে পুলের টিপ আছে। @return list<array{branch_id: int, day: string}> */
    public function poolDays(string $period): array;

    /** মাসের নাম-ধরা টিপ (কর্মী বাছা), প্রতিটা আলাদা। @return list<array{ref: string, branch_id: ?int, professional_id: int, amount: string}> */
    public function directTips(string $period): array;

    /** শাখায় সেদিন কে কত মিনিট কাজ করলেন (পুল ভাগের জন্য)। @return array<int, int> */
    public function minutesWorked(int $branchId, CarbonImmutable $day): array;

    /** মাসের খোলা সারি, তালা দিয়ে। @return list<int> */
    public function lockOpen(string $period, ?int $professionalId): array;

    /** @param list<int> $ids */
    public function markApproved(array $ids, ?int $by): void;

    /** কর্মচারীর (HR) এক মাসের অনুমোদিত, বেতনে না যাওয়া সারি — বেতনভুক্ত ধরন কেবল। @return array{commission: string, tips: string, ids: list<int>} */
    public function payable(int $employeeId, string $period): array;

    /** @param list<int> $ids */
    public function markPaid(array $ids, string $payrollRef): void;
}
