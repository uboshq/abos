<?php

declare(strict_types=1);

namespace App\Core\Contracts;

use Illuminate\Contracts\Database\Query\Builder;

/**
 * গ্রাহকের তালিকার বিক্রি-নির্ভর ছাঁকনি — মালিক, ১ অক্টোবর ২০২৬ (টপ/বটম, ভালো কাস্টমার)।
 *
 * ⓘ গ্রাহক মডিউল বিক্রয়কে চেনে না (`depends_on`-এ নেই), অথচ "কে কত কিনেছে" আর "কার বিল মেয়াদ পেরিয়ে পড়ে আছে"
 * কেবল বিক্রয়ই জানে। ⓘ তাই [[CustomerTrade]]-এর ধাঁচে: কোর প্রশ্নটা রাখে, বিক্রয় উত্তর দেয়; বিক্রয় বন্ধ থাকলে
 * [[NoCustomerSalesFilters]] — কেউ কেনেনি, কারও বিল পড়ে নেই।
 *
 * প্রতিটা উত্তর `customers.id` ধরে জোড়া — তালিকার কোয়েরির ভেতরে বসে, সারিপ্রতি আলাদা কোয়েরি নয়।
 */
interface CustomerSalesFilters
{
    /** এক গ্রাহকের পাকা বিলের মোট, দুই তারিখের মধ্যে, হেডারে বাছা শাখায় — `null` মানে বিক্রয় নেই */
    public function salesTotal(string $from, string $to): ?Builder;

    /** যাঁরা দুই তারিখের মধ্যে অন্তত একটা পাকা বিল পেয়েছেন */
    public function boughtBetween(Builder $customers, string $from, string $to): Builder;

    /** যাঁদের কোনো পাকা বিল নিজের বাকির দিন (খালি হলে ৩০) পেরিয়ে অপরিশোধিত পড়ে নেই */
    public function noOverdueBill(Builder $customers): Builder;

    /*
     * ⭐ গ্রাহকের ড্যাশবোর্ডের বিক্রি-নির্ভর তিন প্রশ্ন — মালিকের ড্যাশবোর্ড নকশা, ৫ অক্টোবর ২০২৬।
     * ⓘ একই নিয়ম: পাকা বিল, হেডারে বাছা শাখায়; `null` মানে বিক্রয় মডিউলই নেই (মিথ্যা শূন্য নয়, চার্টই নেই)।
     */

    /**
     * দুই তারিখের মধ্যে পাকা বিলের সংখ্যা আর মোট টাকা (`total`, বিলের মোট), আর নিট বিক্রি (`net` — বিল − ফেরত, VAT আর
     * গাড়িভাড়া বাদে, ফেরত নিজের তারিখে; fe, ২১ অক্টোবর ২০২৬)
     *
     * ⓘ `returned` — একই সময়ের পাকা ফেরতের নিট (CRM পঞ্চম ফাঁক ৩৫); পুরনো জোগানদার না দিলে `0` ধরা।
     *
     * @return array{count: int, total: string, net: string, returned?: string}|null
     */
    public function billsBetween(string $from, string $to): ?array;

    /**
     * দুই তারিখের মধ্যে সবচেয়ে বেশি কেনা গ্রাহক, নিট বিক্রি ধরে (`total` = বিল − ফেরত, VAT ও গাড়িভাড়া বাদে), বড়টা আগে
     *
     * @return list<array{customer_id: int, total: string}>|null
     */
    public function topBuyers(string $from, string $to, int $limit): ?array;

    /**
     * মেয়াদ (বিলের `due_on`, না থাকলে বিলের দিন) `$today`-র আগে পেরিয়েছে অথচ শোধ হয়নি — গ্রাহক ধরে, বড়টা আগে
     *
     * @param  list<int>|null  $customerIds
     * @return list<array{customer_id: int, bills: int, amount: string}>|null
     */
    /* ⓘ `$customerIds` দিলে কেবল তাঁদের (গ্রাহকের পাতা — গোটা কোম্পানির বকেয়া মেলাতে হয় না; abos-64, ১৯ ডিসেম্বর ২০২৬) */
    public function overdueByCustomer(string $today, ?array $customerIds = null): ?array;

    /**
     * ⭐ CRM তৃতীয় ফাঁক ১৫ — কে কোন পণ্য-শ্রেণিতে কত কিনেছেন (ক্রস-সেলের ফাঁকা ঘর): পাকা বিলের সারি, দুই তারিখের মধ্যে,
     * হেডারে বাছা শাখায়; শ্রেণিহীন পণ্য বাদ। টাকা সারির `amount` (bcmath স্ট্রিং)।
     * ⓘ `$customerIds` খালি হলে সবার; `null` মানে বিক্রয় মডিউলই নেই।
     *
     * @param  list<int>  $customerIds
     * @return list<array{customer_id: int, category_id: int, name_en: string, name_bn: ?string, amount: string}>|null
     */
    public function categoriesBought(string $from, string $to, array $customerIds = []): ?array;

    /**
     * ⭐ CRM পঞ্চম ফাঁক ৩২ — একটা পণ্য-শ্রেণিতে প্রতিটা গ্রাহকের শেষ কেনার দিন (দুই তারিখের মধ্যে, পাকা বিল) — আবার কেনার মনে করানো।
     * ⓘ শাখা বাছা হয় না (রাতের ঘড়ি ডাকে); গ্রাহকের সারিই তাঁর শাখার, তাই শাখা মেশে না। `null` মানে বিক্রয় মডিউলই নেই।
     *
     * @return list<array{customer_id: int, last_on: string}>|null
     */
    public function lastBoughtInCategory(int $categoryId, string $from, string $to): ?array;

    /**
     * ⭐ CRM পঞ্চম ফাঁক ৩৩ — প্রতিটা গ্রাহকের শেষ পাকা বিলের দিন (দুই তারিখের মধ্যে, হেডারে বাছা শাখায়) — দোকানের CRM-এর "চুপ" তালিকা।
     * ⓘ `$customerIds` খালি হলে সবার; `null` মানে বিক্রয় মডিউলই নেই।
     *
     * @param  list<int>  $customerIds
     * @return list<array{customer_id: int, last_on: string}>|null
     */
    public function lastBought(string $from, string $to, array $customerIds = []): ?array;

    /**
     * ⭐ CRM পঞ্চম ফাঁক ৩৪ — কোহর্ট: দুই তারিখের মধ্যে কোন গ্রাহক কোন কোন মাসে কিনেছেন (`Y-m`), আর তাঁদের প্রথম পাকা বিলের দিন
     *   (সব সময়ের, শুধু এই সময়কালের নয় — পুরনো ক্রেতা নতুন দলে ঢোকেন না)। হেডারে বাছা শাখায়। `null` মানে বিক্রয় মডিউলই নেই।
     *
     * @return array{months: list<array{customer_id: int, month: string}>, first: array<int, string>}|null
     */
    public function monthsBought(string $from, string $to): ?array;
}
