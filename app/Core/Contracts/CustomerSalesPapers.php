<?php

declare(strict_types=1);

namespace App\Core\Contracts;

use App\Core\Support\SalesPaperRow;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;

/**
 * ⭐ গ্রাহকের বিক্রির কাগজ (বিল, আদায়, ফেরত) — CRM পড়ে, কিন্তু বিক্রির মডেলের নাম জানে না (CRM রিভিউ ৫; fc20-এর ছাঁচ)।
 *
 * বিক্রয় বাস্তবায়ন দেয় (`module.php`-র `bindings`); বিক্রয় বন্ধ থাকলে কোরের [[NoCustomerSalesPapers]] — কোনো কাগজ নেই,
 * কোনো ক্রেতা নেই, তাই CRM-এর পাতা বন্ধ মডিউলের ঠিকানায় পথ দেখায় না।
 * ⛔ সব খোঁজা গ্রাহক-ID ধরে — একই মানুষ অন্য শাখায় অন্য ID (মালিকের নিয়ম)।
 */
interface CustomerSalesPapers
{
    /** `since` থেকে পাকা বিলের ক্রেতার customer_id-এর উপ-প্রশ্ন (whereIn-এ বসে); বিক্রয় বন্ধ হলে null */
    public function buyersSince(int $companyId, string $since): ?Builder;

    /** @return array<int, int> `since` থেকে পাকা বিলের ক্রেতা: customer_id => শেষ শাখা */
    public function buyerBranchesSince(int $companyId, string $since): array;

    /** @return array<int, array{0: string, 1: int}> দেখা শাখার পাকা বিল, দুই দিনের মধ্যে: customer_id => [মোট টাকা, বিলের সংখ্যা] */
    public function billFigures(string $since, string $until, ?int $customerId = null): array;

    /**
     * টাইমলাইনের জন্য বিল, আদায় আর ফেরত — প্রতি ধরনে নতুন আগে, `limit`টা করে।
     *
     * @param  list<string>  $statuses
     * @return list<SalesPaperRow>
     */
    public function timeline(int $customerId, array $statuses, ?CarbonImmutable $from, ?CarbonImmutable $to, int $limit): array;

    /** এই গ্রাহকের, এই শাখার, নিশ্চিত বিল কি */
    public function isConfirmedBillOf(int $invoiceId, int $companyId, int $customerId, int $branchId): bool;

    /** @return list<SalesPaperRow> গ্রাহকের শেষ `limit`টা নিশ্চিত বিল, এই শাখায় */
    public function confirmedBills(int $companyId, int $customerId, int $branchId, int $limit = 50): array;

    public function billNo(int $invoiceId): ?string;

    /** এই গ্রাহকের, বাতিল নয় এমন ফেরত কি */
    public function isLiveReturnOf(int $returnId, int $companyId, int $customerId): bool;

    /**
     * @param  list<int>  $ids
     * @return list<SalesPaperRow>
     */
    public function returns(array $ids): array;

    /**
     * গ্রাহকের বাতিল নয় এমন ফেরত, `since`-এর পরে তৈরি, `taken` উপ-প্রশ্নের id বাদে।
     *
     * @return list<SalesPaperRow>
     */
    public function returnsSince(int $companyId, int $customerId, CarbonImmutable $since, Builder $taken, int $limit = 20): array;
}
