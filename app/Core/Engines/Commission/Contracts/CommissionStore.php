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
     * কর্মীর পাওনার ধরন (staff | chair_rental | freelance) আর নিয়ম — পরিকল্পনার নিয়মের ওপরে কর্মীর নিজের নিয়ম মেলানো
     *   (per_service চাবি ধরে মেলে); কর্মী না থাকলে null।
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

    /** Fill a sale row written at nothing - only while open, not accrued and not paid; @return bool whether a row changed */
    public function fillZeroLine(string $sourceRef, int $professionalId, string $source, string $base, string $amount): bool;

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

    /**
     * শাখার এক দিনের পুল যা আগে ভাগ হয়েছে (তালা দিয়ে): কর্মী ধরে যোগ, আর কয়বার ভাগ হলো।
     *
     * @return array{shares: array<int, string>, rounds: int}
     */
    public function poolShares(int $branchId, CarbonImmutable $day): array;

    /** মাসের খোলা সারি, তালা দিয়ে। @return list<int> */
    public function lockOpen(string $period, ?int $professionalId): array;

    /** @param list<int> $ids */
    public function markApproved(array $ids, ?int $by): void;

    /** কর্মচারীর (HR) এক মাসের অনুমোদিত, বেতনে না যাওয়া সারি — বেতনভুক্ত ধরন কেবল। @return array{commission: string, tips: string, ids: list<int>} */
    public function payable(int $employeeId, string $period): array;

    /** @param list<int> $ids */
    public function markPaid(array $ids, string $payrollRef): void;

    /** ফ্রিল্যান্সারের নিষ্পত্তির পালা: per_job | daily | weekly | monthly (সেটিং)। */
    public function freelanceCadence(): string;

    /** ফ্রিল্যান্সারের পাওনায় উৎসে করের হার % (সেটিং, ডিফল্ট '0')। */
    public function freelanceWhtPercent(): string;

    /** কর্মীর নিষ্পত্তি না হওয়া ফ্রিল্যান্স সারি (সময় পর্যন্ত), তালা দিয়ে। @return array{ids: list<int>, gross: string} */
    public function lockFreelanceDue(int $professionalId, CarbonImmutable $upTo): array;

    /**
     * টাকা দেওয়ার ভাউচার (ডেবিট প্রাপ্য মোট / ক্রেডিট টাকার খাত নিট, উৎসে কর) আর সারিগুলো "দেওয়া"। @param list<int> $ids
     * @return string সূত্র (payout:<ভাউচার>)
     */
    public function payout(int $professionalId, string $gross, string $wht, string $net, int $moneyAccountId, array $ids, ?int $by): string;

    /** মাসের খাতায় না তোলা ফ্রিল্যান্স সারি আর যোগ। @return array{ids: list<int>, total: string} */
    public function unaccruedFreelance(string $period): array;

    /** মাসের পাওনা খাতায় (ডেবিট ফি / ক্রেডিট প্রাপ্য; ঋণাত্মক হলে উল্টো) আর সারিতে সূত্র। @param list<int> $ids */
    public function postAccrual(string $period, string $total, array $ids): void;

    /** মাসের খাতায় না তোলা চেয়ার-ভাড়ার সারি (তালা দিয়ে); total ঋণাত্মক। @return array{ids: list<int>, total: string} */
    public function unaccruedRent(string $period): array;

    /** @param list<int> $ids ভাড়ার পাওনা খাতায় (ডেবিট ভাড়া প্রাপ্য / ক্রেডিট ভাড়া আয়) */
    public function postRentCharge(string $period, string $owed, array $ids): void;

    /** খাতায় তোলা ভাড়ার যা এখনো আদায় হয়নি (তালা দিয়ে) — ধনাত্মক মানে পাওনা */
    public function lockRentDue(int $professionalId): string;

    /** আদায়ের রসিদ আর আদায়ের সারি। @return string সূত্র */
    public function rentReceipt(int $professionalId, string $amount, int $moneyAccountId, ?int $by): string;
}
