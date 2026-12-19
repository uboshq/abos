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

    /** ⭐ সারি 97 — লাইনের সেবা ক্লিনিক্যাল আর ক্লিনিক্যাল সুইচ চালু */
    public function clinical(int $lineId): bool;

    /** লাইনের বুকিংয়ে সই-করা লিখিত সম্মতি আছে */
    public function treatmentConsent(int $lineId): bool;

    /** ব্যাচটা এই মালের */
    public function batchOf(int $batchId, int $productId): bool;

    /** @param list<array{zone: string, product_id: ?int, batch_id: ?int, amount: ?string, unit: ?string, note: ?string}> $points  লাইনের চার্ট বদলে লেখা */
    public function writeChart(int $lineId, array $points, ?int $by): void;

    /** সংযুক্তির মডিউল-নাম (AttachmentEngine-এর পথে বসে) */
    public function module(): string;
}
