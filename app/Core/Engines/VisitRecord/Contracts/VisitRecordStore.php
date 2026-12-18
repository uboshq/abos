<?php

declare(strict_types=1);

namespace App\Core\Engines\VisitRecord\Contracts;

/**
 * ⭐ সেবার পরের নোট আর ছবির ([[\App\Core\Engines\VisitRecord\VisitRecordEngine]]) ডাটা-দরজা — মডিউল লেখে (বিউটিতে BeautyVisitRecordStore),
 *   module.php-র 'bindings'-এ বাঁধা।
 */
interface VisitRecordStore
{
    /** @return array{id: int, state: string, customer_id: ?int}|null সেবার লাইন আর তার বুকিংয়ের অবস্থা */
    public function line(int $lineId): ?array;

    /** গ্রাহক ছবি তোলার সম্মতি দিয়েছেন কি না — সবচেয়ে নতুন কথা; না বলা = না */
    public function photoAllowed(int $customerId): bool;

    public function writeNote(int $lineId, ?string $note, ?int $by): void;

    /** এই লাইনের এই দিকের (আগে/পরে) কয়টা ছবি আছে */
    public function photoCount(int $lineId, string $side): int;

    /** সংযুক্তির মডিউল-নাম (AttachmentEngine-এর পথে বসে) */
    public function module(): string;
}
