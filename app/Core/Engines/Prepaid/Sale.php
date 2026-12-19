<?php

declare(strict_types=1);

namespace App\Core\Engines\Prepaid;

/**
 * ⭐ একটা আগাম বিক্রি — প্যাকেজ, সদস্যপদ বা ওয়ালেটে টাকা ভরা ([[PrepaidEngine::issue()]]); খাতায় একবারই (চাবি)।
 * ⓘ `total` = গ্রাহক যা দেন; `net` = দায়ে যা বসে (পরে সেশন/দিন ধরে আয়); `vat` = বিক্রির দিনের ভ্যাট।
 */
final class Sale
{
    public function __construct(
        public readonly string $kind,
        public readonly ?int $planId,
        public readonly int $holdingId,
        public readonly int $customerId,
        public readonly int $branchId,
        public readonly string $net,
        public readonly string $vat,
        public readonly string $total,
        public readonly string $sourceType,
        public readonly int $sourceId,
        public readonly string $idempotencyKey,
        public readonly ?int $voucherId,
        public readonly ?int $by,
    ) {}
}
