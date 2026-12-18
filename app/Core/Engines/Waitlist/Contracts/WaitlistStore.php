<?php

declare(strict_types=1);

namespace App\Core\Engines\Waitlist\Contracts;

use Carbon\CarbonImmutable;

/**
 * ⭐ অপেক্ষার তালিকার ডাটা-দরজা — [[\App\Core\Engines\Waitlist\WaitlistEngine]] কেবল এটা দিয়ে পড়ে-লেখে; মডিউল (বিউটি) বাঁধে।
 *
 * সারির আকার (entry): {id, branch_id, customer_id, service_id, professional_id, wanted_from, wanted_to (UTC), state}
 * খালি ঘর (slot): {booking_id, branch_id, from, to (UTC), lines: list<{service_id, professional_id}>}
 */
interface WaitlistStore
{
    /** @param array<string, mixed> $row @return int নতুন সারির id */
    public function create(array $row): int;

    /** লক করে একটা সারি @return array<string, mixed>|null */
    public function lockedFind(int $id): ?array;

    /** @param array<string, mixed> $changes */
    public function update(int $id, array $changes): void;

    /** বাতিল বা না-আসা বুকিংয়ের ঘর @return array{booking_id: int, branch_id: int, from: CarbonImmutable, to: CarbonImmutable, lines: list<array{service_id: int, professional_id: ?int}>}|null */
    public function freedSlot(int $bookingId): ?array;

    /** শাখার এখনো অপেক্ষায় থাকা সারি, পুরোনোটা আগে, যাদের পরিসর ঘরটা ছোঁয় @return list<array<string, mixed>> */
    public function waiting(int $branchId, CarbonImmutable $from, CarbonImmutable $to): array;

    /** এই ঘরের খবর এই জনকে দেওয়া হলো — আগে দেওয়া থাকলে false (একজনকে একবারই) @param array<string, mixed> $slot */
    public function recordOffer(int $entryId, array $slot, ?int $professionalId): bool;

    /** গ্রাহককে SMS — ফোন না থাকলে false @param array<string, mixed> $entry @param array<string, mixed> $slot */
    public function announce(array $entry, array $slot): bool;
}
