<?php

declare(strict_types=1);

namespace App\Core\Engines\Queue\Contracts;

use Carbon\CarbonImmutable;

/**
 * ⭐ লাইন ইঞ্জিনের ডাটার দরজা — টোকেনের সারি কোথায় থাকে, কর্মী কারা, ডাক এলে কীভাবে জানানো হয়, তা মডিউল জানে।
 * ⓘ ইঞ্জিন ([[\App\Core\Engines\Queue\QueueEngine]]) কোনো মডিউলের নাম জানে না; মডিউল এটা বাস্তবায়ন করে module.php-র 'bindings'-এ বাঁধে।
 *
 * এক টোকেনের আকার (array): id, branch_id, number, state, priority, phone, station, professional_id, created_at, called_at,
 * serving_at, done_at, left_at, eta_min, service_ids (list<int>), requested (bool) — সময়গুলো CarbonImmutable|null।
 */
interface QueueStore
{
    /** শাখা + দিনের সবচেয়ে বড় নম্বর, সারিতে তালা দিয়ে (ট্রানজ্যাকশনের ভেতরে ডাকা হয়) */
    public function lockedMaxNumber(int $branchId, CarbonImmutable $day): int;

    /** @param array<string, mixed> $row  @return int নতুন সারির id */
    public function create(array $row): int;

    /** @return array<string, mixed>|null তালা দিয়ে */
    public function lockedFind(int $id): ?array;

    /** @param array<string, mixed> $changes */
    public function update(int $id, array $changes): void;

    /** @return list<array<string, mixed>> শাখার আজকের সব টোকেন */
    public function day(int $branchId, CarbonImmutable $day): array;

    /** আজ এই ফোনে কয়টা টোকেন (বাইরে থেকে লাইন ভরানো ঠেকাতে) */
    public function countForPhone(int $branchId, CarbonImmutable $day, string $phone): int;

    /** @return list<int> শাখার কর্মীরা (যাঁরা লাইনের সেবা দেন) — পালার ক্রমে বাছতে */
    public function professionals(int $branchId): array;

    /**
     * ⭐ পালার দক্ষতা (সারি 25) — এই সেবাগুলো সবকটা যাঁরা করতে পারেন। সেবা না থাকলে null = কোনো বাধা নেই।
     *
     * @param  list<int>  $serviceIds
     * @return list<int>|null
     */
    public function canServe(int $branchId, array $serviceIds, CarbonImmutable $at): ?array;

    /**
     * যাঁদের এই সময়ের মধ্যে বুকিং আছে (বা বুকিংয়ের অতিথি এখন চেয়ারে) — ওয়াক-ইনে পালা পান না, বুকিং আগে।
     *
     * @return list<int>
     */
    public function bookedNear(int $branchId, CarbonImmutable $from, CarbonImmutable $to): array;

    /** কাজের সময় অজানা হলে এক সেবার গড় মিনিট */
    public function defaultServiceMinutes(): int;

    /** কর্মীর হিসাব না পেলে কয়টা চেয়ার ধরা */
    public function defaultChairs(): int;

    /** @param array<string, mixed> $ticket  ডাক এলো — SMS ইত্যাদি মডিউলের কাজ */
    public function announceCalled(array $ticket): void;

    /**
     * শাখার শেষ-হওয়া টোকেন, যার ধরে রাখা বিল পরে ফেলা হয়েছে (বাতিল বা মোছা), আর টোকেনের ইতিহাসে এখনো লেখা হয়নি।
     *
     * @return list<array{id: int, bill: string}>
     */
    public function droppedBills(int $branchId): array;

    /** টোকেনের ইতিহাসে "বিল ফেলা হয়েছে, মাল খরচ হয়েছে" — একবারই; লেখা হলে true */
    public function noteDroppedBill(int $ticketId, string $bill): bool;
}
