<?php

declare(strict_types=1);

namespace App\Core\Contracts;

use Illuminate\Database\Eloquent\Model;

/**
 * ⭐ বিক্রির কোটেশন, CRM-এর চোখে — অনলাইন উত্তরের লিংক, গ্রাহকের রাজি/না আর জেতা চুক্তি (CRM রিভিউ ৫; fc20-এর ছাঁচ)।
 *
 * ⚠️ কোটেশন বিক্রয়ের; CRM তার মডেলের নাম জানে না — রেকর্ড আসে সাধারণ `Model` হয়ে, অবস্থা আর কাজ এই চুক্তি দিয়ে।
 * ⭐ ইঞ্জিন একটাই: রাজি/না আর আদেশ বিক্রয়ের নিজের কোটেশন-সেবায়; এখানে নতুন করে লেখা নয়।
 * বিক্রয় বন্ধ থাকলে কোরের [[NoCustomerQuotations]] — কোটেশন নেই, কাজ চাইলে না বলে।
 */
interface CustomerQuotations
{
    /** @param  list<string>  $with */
    public function find(int $id, array $with = []): ?Model;

    /** অতিথির পাতা — কোম্পানি-প্রসঙ্গ ছাড়া। @param  list<string>  $with */
    public function findForGuest(int $id, array $with = []): ?Model;

    /** সব শাখা জুড়ে; `lock` হলে চলতি লেনদেনে সারিটা আটকে */
    public function findAcrossBranches(int $id, bool $lock = false): ?Model;

    /** অনুমোদিত বা পাঠানো — গ্রাহক উত্তর দিতে পারে (মেয়াদ আলাদা দেখা হয়) */
    public function isOpen(Model $quotation): bool;

    public function isExpired(Model $quotation): bool;

    public function isAccepted(Model $quotation): bool;

    public function accept(Model $quotation, string $note): void;

    public function reject(Model $quotation, string $note): void;

    /** কোটেশন থেকে বিক্রি আদেশ (থাকলে সেটাই)। @throws \Illuminate\Validation\ValidationException বিক্রয় আদেশ নিতে না পারলে */
    public function orderOf(Model $quotation): int;
}
