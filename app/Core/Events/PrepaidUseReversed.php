<?php

declare(strict_types=1);

namespace App\Core\Events;

/**
 * ⭐ আগাম জিনিসের একটা ব্যবহার উল্টানো হয়েছে ([[\App\Core\Engines\Prepaid\PrepaidEngine::reverse()]]) — লেনদেন পাকা হওয়ার পরে।
 *
 * ⓘ কেন: প্যাকেজের সেশনে কমিশন সেশনের মূল্যে, ব্যবহারের দিনে (CO-র সিদ্ধান্ত, বিশ্বমান Zenoti/Phorest)। ব্যবহার ফিরলে আগে লেখা
 *   কমিশনও ফেরে — কিন্তু ইঞ্জিন কোরের, কমিশন মডিউলের; ⛔ কোর মডিউলকে চেনে না ([[BoundariesTest]]), তাই কেবল ঘোষণা।
 * ⓘ `use_id` = যে ব্যবহারটা ফিরল; `reversal_id` = উল্টো সারি; `source_type`/`source_id` = ব্যবহারটা কোথা থেকে (যেমন বুকিংয়ের লাইন);
 *   `value` = দায় থেকে যত টাকা আয়ে গিয়েছিল (ধনাত্মক, ৪ দশমিক)।
 */
final class PrepaidUseReversed extends DomainEvent
{
    public static function of(int $useId, int $reversalId, ?string $sourceType, ?int $sourceId, string $value, int $companyId, ?int $actorId): self
    {
        return new self(
            publicId: 'prepaid-use:'.$useId,
            payload: [
                'use_id' => $useId,
                'reversal_id' => $reversalId,
                'source_type' => $sourceType,
                'source_id' => $sourceId,
                'value' => $value,
            ],
            companyId: $companyId,
            actorId: $actorId,
        );
    }
}
