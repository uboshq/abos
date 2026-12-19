<?php

declare(strict_types=1);

namespace App\Core\Contracts;

use Illuminate\Database\Eloquent\Model;

/**
 * ⭐ অনলাইনে নেওয়া টাকার খাতা — কমার্স হিসাব (Accounts) চেনে না, এই চুক্তি চেনে (Service Mgt-এর রিভিউ, ১৯ ডিসেম্বর ২০২৬; BoundariesTest)।
 *
 * ⓘ বাস্তবায়ন হিসাবের ([[App\Modules\Accounts\Services\AccountsOnlineMoneyBooks]]); হিসাব মডিউল না থাকলে
 *    [[App\Core\Services\NoOnlineMoneyBooks]] — খাতা নেই, কমার্সের নিজের টাকার সারিই খাতা।
 * ⓘ ভাউচার কাউন্টারের মতোই (origin counter), গ্রাহকের পাওনা খাতের বিপরীতে; সই বা পোস্টের নিয়ম হিসাবের নিজের।
 * ⓘ `$head` = ভাউচারের মাথা (trx_date, branch_id, party_type, party_id, instrument, instrument_no, narration, against_type, against_id)।
 */
interface OnlineMoneyBooks
{
    /** খাতা রাখার মডিউল আছে কি না (সুইচ নয় — সুইচ কমার্স নিজে দেখে) */
    public function isAvailable(): bool;

    /** ⛔ টাকার খাত (নগদ/ব্যাংক/MFS) না হলে ValidationException `payment_method_id`-এ */
    public function assertMoneyAccount(int $accountId): void;

    /**
     * ⓘ The company's cash-in-hand account (the first active one under cash in hand), null when there is none - for a new
     *   company whose cash payment method has no account yet (the demo businesses, 20 Dec 2026).
     */
    public function cashAccountId(): ?int;

    /** রসিদ: টাকার খাত ডেবিট, গ্রাহকের পাওনা ক্রেডিট — বসানো ভাউচার ফেরায় */
    public function receipt(array $head, int $moneyAccountId, string $amount, string $narration): Model;

    /** ফেরতের পরিশোধ: গ্রাহকের পাওনা ডেবিট, টাকার খাত ক্রেডিট */
    public function payment(array $head, int $moneyAccountId, string $amount, string $narration): Model;

    /**
     * একটা রসিদের টাকার লাইন (পাওনা খাত বাদে প্রথম ডেবিট) — ফেরত সেখান থেকেই।
     *
     * @return array{account_id: int, branch_id: int, instrument: ?string}|null
     */
    public function receiptMoneyLine(int $voucherId): ?array;
}
