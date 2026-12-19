<?php

declare(strict_types=1);

namespace App\Core\Engines\Commission;

/**
 * ⭐ কমিশন ইঞ্জিন — বিক্রির এক সারির খবর (বিল থেকে): কে করলেন (ভাগাভাগি হলে কে কত %), সেবা না পণ্য, মোট, ছাড়, ভ্যাট।
 *   ভিত্তি = মোট − ছাড় − ভ্যাট (মালিকের পরিকল্পনা ৭/১২: ছাড়, ফেরত আর ভ্যাট বাদ দিয়ে)। টাকা string।
 *   মালের খরচ (সেবার রেসিপির, বিল যে দেয়) পরিকল্পনায় চালু থাকলে ভাগের আগে কাটে ([[CommissionEngine::accrueSale()]]); quantity = কয়টা কাজ।
 */
final class SaleFacts
{
    /** @param array<int, string> $shares কর্মীর id => ভাগ % (যোগ ১০০); এক জন হলে [id => '100'] */
    public function __construct(
        public readonly string $ref,
        public readonly ?int $branchId,
        public readonly string $period,
        public readonly string $kind,
        public readonly ?int $itemId,
        public readonly string $gross,
        public readonly string $discount,
        public readonly string $vat,
        public readonly array $shares,
        public readonly string $materialCost = '0',
        public readonly string $quantity = '1',
        // a session paid before (package, wallet) or given free (membership): gross is the session's value; a plan that says
        // "prepaid_sessions: zero" pays nothing on it (Abos CO, 19 Dec 2026)
        public readonly bool $prepaid = false,
    ) {}

    public function base(): string
    {
        $b = bcsub(bcsub($this->gross, $this->discount, 4), $this->vat, 4);

        return bccomp($b, '0', 4) < 0 ? '0.0000' : $b;
    }
}
