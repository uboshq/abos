<?php

declare(strict_types=1);

namespace App\Core\Engines\Prepaid\Contracts;

use App\Core\Engines\Prepaid\Holding;
use App\Core\Engines\Prepaid\Sale;
use App\Core\Engines\Prepaid\UseLine;
use Carbon\CarbonImmutable;

/**
 * ⭐ আগাম-ইঞ্জিনের ডাটা-দরজা — ইঞ্জিন Core-এ, টেবিল মডিউলে (বিউটি: bw_*)। ইঞ্জিন কোনো মডিউলের নাম জানে না;
 * মডিউল `module.php`-র `bindings`-এ নিজের বাস্তবায়ন দেয় (নকশা §6, [[BookingStore]]-এর ছাঁচ)।
 */
interface PrepaidStore
{
    /** সারি তালাসহ — একই জিনিস দুজনে একসাথে খরচ করতে পারেন না। না পেলে ModelNotFoundException। */
    public function lockHolding(string $kind, int $id): Holding;

    /** একই চাবিতে আগে বসা সারির id (দ্বিতীয় চাপ বা নেটের পুনরায় পাঠানো একবারই গোনে)। */
    public function findUse(string $idempotencyKey): ?int;

    /**
     * এই সেবা কি এই জিনিসে ঢাকা, আর সেই সেবার সেশন কি বাকি (প্যাকেজ); ওয়ালেটে যেকোনো সেবা চলে।
     * ⭐ `$productId` দিলে প্যাকেজের পণ্য-সারি (চাবি "p<id>") — সেবার বদলে পণ্য; ওয়ালেট পণ্যে চলে না (ইঞ্জিন আগেই থামায়)।
     */
    public function covers(Holding $holding, ?int $serviceId, ?int $productId = null): bool;

    /** মালিক নিজে, বা তাঁর পরিবারের যাকে ব্যবহারের অনুমতি দেওয়া আছে। */
    public function mayUse(Holding $holding, int $customerId): bool;

    /** এই শাখায় কি চলে (প্যাকেজের শাখা-তালিকা; না থাকলে কোম্পানির সব শাখা)। */
    public function branchAllowed(Holding $holding, int $branchId): bool;

    /** খাতায় একটা সারি, আর একই লেনদেনে জিনিসটার জের (released, unitsLeft, state) — @return int নতুন সারির id */
    public function insertUse(UseLine $line): int;

    /**
     * ফেরানোর জন্য একটা সারি — তালাসহ।
     *
     * @return array{kind: string, holding_id: int, reason: string, customer_id: int, branch_id: int, revenue_branch_id: int, units: int, value: string, service_id: ?int, product_id?: ?int, reversed: bool, source_type?: ?string, source_id?: ?int, net?: ?string, vat?: ?string, vat_account_id?: ?int}
     */
    public function lockUse(int $useId): array;

    /**
     * ⭐ বিক্রির আগের দাম — পরিকল্পনার দাম আর বিক্রির দিনের ভ্যাট; পরিকল্পনা না থাকলে বা বন্ধ হলে null।
     *
     * @return array{net: string, vat: string, total: string, vat_account_id: ?int}|null
     */
    public function quote(string $kind, int $planId, int $branchId, ?int $customerId = null): ?array;

    /**
     * ⭐ প্যাকেজের এই সেবার এক সেশনের মূল্য — বিক্রির দিনে জিনিসে বসা ভাগ (সারির মূল্যমানের অনুপাতে, IFRS 15); না থাকলে null,
     *   তখন ইঞ্জিন সমান ভাগ নেয় ([[\App\Core\Engines\Prepaid\PrepaidEngine::shareOfOneSession()]])।
     */
    public function unitShare(Holding $holding, ?int $serviceId, ?int $productId = null): ?string;

    /** নতুন জিনিস বসানো (প্যাকেজ/সদস্যপদ পরিকল্পনা থেকে; ওয়ালেটে গ্রাহকের একটাই — জের বাড়ে); জিনিসের id */
    public function issueHolding(string $kind, ?int $planId, int $customerId, int $branchId, string $net, CarbonImmutable $today, ?int $by): int;

    /** এই চাবিতে আগে বিক্রি হয়েছে কি না — হলে জিনিসের id */
    public function findSale(string $idempotencyKey): ?int;

    /** বিক্রির সারি — চাবিতে একবারই (অনন্য) */
    public function insertSale(Sale $sale): void;

    /** ওয়ালেটে টাকা ভরা (বিক্রির বিল দায়টা বসায়; এখানে কেবল জের)। */
    public function addValue(string $kind, int $id, string $amount, ?string $sourceType, ?int $sourceId): void;

    /**
     * মেয়াদ পেরোনো চালু জিনিস, id-র ক্রমে, প্রতি ধরনে `$after[ধরন]`-এর পরের id থেকে (ইঞ্জিন সবগুলো না যাওয়া পর্যন্ত ডাকে)।
     *
     * @param  array<string, int>  $after
     * @return list<array{0: string, 1: int}> [ধরন, id]
     */
    public function dueToExpire(CarbonImmutable $today, int $limit, array $after = []): array;

    /** সময়ে আয় হয় এমন চালু জিনিস (সদস্যপদ), id-র ক্রমে, `$after`-এর পরের id থেকে। @return list<int> */
    public function accruing(CarbonImmutable $today, int $limit, int $after = 0): array;

    /** জিনিসটা এখনো খোলা কি (চালু, বা সব সেশন গিয়ে ফেরত এলে আবার চলবে এমন) — বন্ধ/মেশানো/মেয়াদে-বন্ধ হলে false। */
    public function stillOpen(Holding $holding): bool;

    public function close(string $kind, int $id, string $state): void;

    /** সেবা দিলে আয় কোন শাখার: 'served' (যে শাখা সেবা দিল) বা 'sold' (যে শাখা বেচেছিল)। */
    public function revenueBranchRule(): string;

    /** মেয়াদ গেলে বাকি দায়: 'on_expiry' (তখনই আয়ে) বা 'never' (দায়েই থাকে)। */
    public function breakageRule(): string;

    /** একজন গ্রাহক যা ব্যবহার করতে পারেন — নিজের আর পরিবারের অনুমতি-দেওয়া। @return list<Holding> */
    public function holdingsFor(int $customerId): array;
}
