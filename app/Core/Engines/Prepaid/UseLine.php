<?php

declare(strict_types=1);

namespace App\Core\Engines\Prepaid;

/**
 * ⭐ ব্যবহারের খাতার এক সারি — শুধু নতুন সারি বসে, কখনো বদলায় না বা মোছে না (নকশা §1.3 "insert-only")।
 *
 * ⓘ ফেরানো = উল্টো চিহ্নের আরেকটা সারি (`reversalOf`), আগেরটা যেমন ছিল তেমন। সময়ের আয় (সদস্যপদ) আর মেয়াদের breakage-ও
 * এই খাতারই সারি (`reason`), তাই "দায় থেকে কত গেল" প্রশ্নের উত্তর এক জায়গায়।
 */
final class UseLine
{
    public const USE = 'use';

    public const REVERSAL = 'reversal';

    public const ACCRUAL = 'accrual';

    public const BREAKAGE = 'breakage';

    public function __construct(
        public readonly string $kind,
        public readonly int $holdingId,
        public readonly string $reason,
        public readonly int $customerId,
        public readonly int $branchId,
        public readonly int $revenueBranchId,
        public readonly int $units,
        public readonly string $value,
        public readonly string $idempotencyKey,
        public readonly ?int $serviceId = null,
        public readonly ?string $sourceType = null,
        public readonly ?int $sourceId = null,
        public readonly ?int $reversalOf = null,
        public readonly ?int $voucherId = null,
        public readonly ?int $by = null,
        public readonly ?string $note = null,
        // ⓘ অঙ্কের ভ্যাট-ভাগ, ব্যবহারের দিনে যেমন বসল (ওয়ালেট থেকে সেবা); উল্টানো ঠিক এই অঙ্কই উল্টায়, আজকের হারে নয়
        public readonly ?string $net = null,
        public readonly ?string $vat = null,
        public readonly ?int $vatAccountId = null,
        // ⭐ প্যাকেজের পণ্য-সারি থেকে দেওয়া পণ্য (সেবার বদলে) — জিনিসের চাবি "p<id>"
        public readonly ?int $productId = null,
    ) {}
}
