<?php

declare(strict_types=1);

namespace App\Core\Contracts;

use App\Models\User;

/**
 * ⭐ CRM তৃতীয় ফাঁক ১৭ — সুযোগ আর তার পণ্য-সারি, CRM-এর আয়ের কিস্তির জন্য ([[RevenueSchedules]])।
 *
 * ⓘ সুযোগ বিক্রয়ের জিনিস — পড়ে বিক্রয় ([[SalesDealLines]]); CRM কেবল জিজ্ঞেস করে। বিক্রয় বন্ধ থাকলে [[NoDealLines]] — কিছু নেই।
 * ⓘ `branch_id` — সুযোগের নিজের শাখা নেই, তাই গ্রাহকের (নইলে লিডের)।
 * ⛔ কেবল যে সুযোগ মানুষটি দেখেন (শাখার দেয়াল, দল); `may_edit` বিক্রয়ের নিজের নিয়মে।
 */
interface DealLines
{
    /**
     * একটা সুযোগ আর তার সারি — না দেখলে বা বিক্রয় না থাকলে `null`
     *
     * @return array{id: int, document_no: string, title: string, state: string, may_edit: bool, branch_id: ?int, lines: list<array{id: int, product: string, value: string}>}|null
     */
    public function deal(User $user, int $id): ?array;

    /**
     * অনেক সুযোগের নাম আর অবস্থা (open, won, lost) — কেবল যেগুলো দেখেন
     *
     * @param  list<int>  $ids
     * @return array<int, array{document_no: string, title: string, state: string, lines: array<int, string>}> lines = সারি => টাকা
     */
    public function deals(User $user, array $ids): array;

    /** কাগজের নম্বর থেকে সুযোগ (OP-…) — দেখেন এমনটা হলে id, নইলে `null` */
    public function idOf(User $user, string $documentNo): ?int;
}
