<?php

declare(strict_types=1);

namespace App\Core\Contracts;

/**
 * ⭐ বিক্রয়ের কাগজে অফার — প্রশ্ন আর বসানো, এক জানালায় (অডিট §১১, ২৯ সেপ্টেম্বর ২০২৬)।
 *
 * ── ⓘ কেন কোরের চুক্তি ─────────────────────────────────────────────────
 * Sales অফার চেনে না, আর চেনা উচিতও নয় — Promotion মডিউল বন্ধ থাকলেও বিক্রি চলে।
 * ⛔ Sales সরাসরি Promotion ডাকলে মডিউলটা বন্ধ করার দিনে প্রতিটা চালান ৫০০ দিত।
 * ⭐ তাই Sales এই চুক্তি ডাকে; Promotion বাঁধে ([[PromotionSalesOffers]]), আর বন্ধ
 * থাকলে খালি উত্তর আসে ([[NoSalesOffers]]) — প্যানেলটাই আঁকা হয় না।
 *
 * ⓘ স্পেক §১০: সিস্টেম নিজে থেকে কিছু বসায় না — `suggest()` কেবল দেখায়, `apply()`
 * ডাকে মানুষের চাপা বোতাম।
 *
 * ⓘ "সারি" মানে ইঞ্জিনের সারি-প্রসঙ্গ: `customer_id`, `party_type_id`, `location_id`,
 * `branch_id`, `warehouse_id`, `product_id`, `category_id`, `brand_id`, `qty`, `value`।
 */
interface SalesOffers
{
    /** অফারের ব্যবস্থা চালু কি না — না হলে পর্দা প্যানেলটাই আঁকে না। */
    public function enabled(): bool;

    /**
     * এই সারিতে কী খাটে, আর কী প্রায় খাটে।
     *
     * ⓘ `billable` = টাকার ছাড় (শতাংশ বা নির্দিষ্ট টাকা) — বিলের সারিতে বসে।
     * ⚠️ বাকিগুলো (মাল, পয়েন্ট, জমা) দেখানো হয় কিন্তু এখান থেকে বসে না।
     *
     * @param  array<string, mixed>  $line
     * @return array{eligible: list<array{id: int, code: string, name: string, kind: string, kind_label: string, worth: string, billable: bool}>, almost: list<array{id: int, code: string, name: string, short_by: string}>}
     */
    public function suggest(array $line): array;

    /**
     * একটা অফার একটা কাগজের সারিতে বসাও — আর কত টাকার ছাড় বসল, তা ফেরাও।
     *
     * ⛔ অফার আর না খাটলে, ছাদ শেষ হলে, বা একই সারিতে আগেই বসানো থাকলে
     * `ValidationException`। ⛔ টাকার ছাড় না হলেও থামে।
     *
     * @param  array<string, mixed>  $line
     */
    public function apply(int $offerId, array $line, string $sourceType, int $sourceId, int $sourceLineId): string;

    /**
     * ⭐ বান্ডল/কম্বো — গোটা বিল দেখে যে অফার খাটে (Retail, ১৮ ডিসেম্বর ২০২৬)।
     *
     * ⓘ প্রতিটা সারি [[suggest()]]-এর সারির আকারে, সাথে `line_id` (বিলের ভিতরের চাবি)।
     * ⓘ ফেরত: `[['id', 'code', 'name', 'worth', 'billable', 'spread' => [line_id => অঙ্ক]]]` — spread-এর যোগফল ঠিক worth।
     *
     * @param  list<array<string, mixed>>  $lines
     * @return list<array{id: int, code: string, name: string, worth: string, billable: bool, spread: array<int|string, string>}>
     */
    public function billSuggest(array $lines): array;

    /**
     * ⭐ একটা বান্ডল বিলে বসাও — প্রতিটা সারিতে তার ভাগ লেখা হয়; ফেরত `line_id => বসা অঙ্ক`।
     *
     * ⛔ আর না খাটলে, ছাদ শেষ হলে, আগেই বসানো থাকলে, বা টাকার ছাড় না হলে `ValidationException`।
     *
     * @param  list<array<string, mixed>>  $lines
     * @param  array<int|string, int>  $sourceLineIds  line_id → কাগজের সারির id
     * @return array<int|string, string>
     */
    public function applyBill(int $offerId, array $lines, string $sourceType, int $sourceId, array $sourceLineIds): array;

    /**
     * ⭐ ক্যাশব্যাক — বিল পাকা হওয়ার পরে সারিতে খাটা স্টোর-ক্রেডিটের অফার খাতায় বসাও; ফেরত মোট টাকা।
     * ⓘ টাকাটা ক্রেতার কার্ডে তোলে বিক্রয় ([[CounterOffers::earnOn()]] → [[GiftCardService::cashback()]])।
     *
     * @param  array<string, mixed>  $line
     */
    public function earnCashback(array $line, string $sourceType, int $sourceId, int $sourceLineId): string;

    /**
     * ⭐ স্ট্যাম্প কার্ড — বিল পাকা হলে মেলা অফারে স্ট্যাম্প, উপহারের বিলে আগেরগুলো খরচ ([[CustomerGates::earnStamps()]])।
     *
     * @param  list<array<string, mixed>>  $lines
     */
    public function earnStamps(array $lines, int $customerId, string $sourceType, int $sourceId): void;

    /**
     * ⭐ রেফারেল — এই বিলে খাটা রেফারেল-অফারে "যিনি নিয়ে এলেন" কত স্টোর ক্রেডিট পাবেন।
     *
     * @return list<array{promotion_id: int, amount: string}>
     */
    public function referralRewards(string $sourceType, int $sourceId): array;

    /**
     * ⭐ আজ চালু রেফারেল-অফারে "যিনি নিয়ে এলেন" কত স্টোর-ক্রেডিট পান — কাউন্টারের বাইরের বিলের জন্য (বিউটি, পরিকল্পনার সারি ৪৫,
     *   [[\App\Modules\Beauty\Customers\GuestReferrals]]); কোনো চালু অফার না থাকলে বা প্রচার বন্ধ হলে '0'।
     */
    public function liveReferralReward(): string;

    /**
     * ⭐ রেফার হয়ে আসা নতুন অতিথির নিজের ছাড় — আজ চালু রেফারেল-কুপনের অফার থেকে তাঁর নামে একবারের কুপন (বিউটি, পরিকল্পনা ৪৫;
     *   [[\App\Modules\Beauty\Customers\GuestReferrals::welcome()]]); প্রচার বন্ধ বা এমন অফার না থাকলে null।
     *
     * @return array{code: string, promotion_id: int}|null
     */
    public function issueReferralCoupon(int $customerId): ?array;

    /** একটা সারি থেকে একটা অফার তোলা — কাগজটা খসড়া থাকতেই। */
    public function remove(int $offerId, string $sourceType, int $sourceId, int $sourceLineId): void;

    /**
     * কাগজে বসানো অফারগুলো — উল্টানো বাদে।
     *
     * @return list<array{offer_id: int, line_id: int|null, code: string, name: string, worth: string}>
     */
    public function appliedOn(string $sourceType, int $sourceId): array;

    /** কাগজের সব অফার উল্টানো — বাতিলে, আর খসড়া বদলালে (সারিগুলো নতুন করে বসে)। */
    public function reverseAll(string $sourceType, int $sourceId): void;

    /**
     * ⭐ আদেশে কাটা টাকার কুপন — আদেশের বিল পাকা হলে সেই বিলে (পুরো-ERP পুনঃঅডিট, ৯ অক্টোবর ২০২৬, প্রমোশন ১৮)।
     *
     * ⓘ বিল পাকা করার **একই লেনদেনে** ডাকা হয়, বিল খাতায় বসার পরে; ছাড়টা বসে [[CouponPapers::redeemed()]] দিয়ে, বিলের অঙ্কের
     * বেশি নয় (`$room`)।
     *
     * @param  list<int>  $orderIds  বিলটা যে আদেশগুলোর মাল বিল করল
     */
    public function carryOrderCoupons(array $orderIds, int $invoiceId, string $room): void;

    /**
     * ⭐ কাউন্টারের F7 কুপন — কোডটা কোন অফারের (কেবল খোঁজা; খাটানোর সব পাহারা [[redeemCoupon()]]-এ)।
     *
     * ⓘ ইঞ্জিনের সারি-প্রশ্নে এই আইডি `coupon_promotion_ids`-এ গেলে তবেই কুপনের অফার দেখা যায় — কোড না জানলে ছাড় নয়।
     *
     * @return array{id: int, name: string}|null চালু কুপন না পেলে null (অন্য কোম্পানির কোডও null — অস্তিত্ব আঁচ নয়)
     */
    public function couponOffer(string $code): ?array;

    /**
     * ⭐ কুপন একটা বিলের সারিতে খাটানো — কুপনের সব পাহারা (মেয়াদ, সীমা, কার জন্য, একই বিলে দুইবার নয়), তালা, আর ব্যবহার লেখা।
     *
     * @param  array<string, mixed>  $line
     * @return string বসা টাকার ছাড়
     */
    public function redeemCoupon(string $code, array $line, string $sourceType, int $sourceId, int $sourceLineId): string;

    /**
     * ⭐ E6 — ফেলে যাওয়া কার্টের শেষ ধাপে পাঠানোর মতো কুপন (কেবল খোঁজা, কিছু খাটায় না)।
     *
     * ⛔ মালিকের নিয়ম: ছাড়ে সই লাগে — তাই কেবল আগে থেকে সই হয়ে আজ চালু অফারের কুপন; সবার জন্য খোলা (এক গ্রাহকের নয়),
     * নিজের মেয়াদের ভেতরে, ব্যবহার বাকি। খাটানোর সব পাহারা পরে বিলে [[redeemCoupon()]]।
     *
     * @return list<array{code: string, name: string}>
     */
    public function shareableCoupons(?string $code = null, int $limit = 50): array;

    /**
     * ⭐ ক্রেতার পয়েন্ট — নমুনার "1,240 পয়েন্ট = ৳124"।
     *
     * ⓘ `tier` — সদস্যপদের স্তরের নাম (না থাকলে ফাঁকা), কাউন্টারের "সদস্য:" ঘরে ([[MemberTiers]], ১৯ ডিসেম্বর ২০২৬)।
     *
     * @return array{points: string, worth: string, tier?: string}
     */
    public function pointsOf(int $customerId): array;

    /** কয় পয়েন্টে কত টাকা — কোম্পানির সেটিং ধরে */
    public function pointsWorth(string $points): string;

    /**
     * ⭐ পয়েন্ট খরচ একটা কাগজে — ব্যালান্সের বেশি নয়, একই কাগজে একবার, তালা ক্রেতার সারিতে ([[LoyaltyLedger::redeem()]])।
     *
     * @return string খরচের টাকার মূল্য
     */
    public function redeemPoints(int $customerId, string $points, string $sourceType, int $sourceId): string;

    /**
     * ⭐ ফেরতে খরচ করা পয়েন্ট ফেরত — যে কাগজে খরচ হয়েছিল (বিল, বা অনলাইনের আদেশ), তার `$fraction` ভাগ; এক ফেরতে একবার,
     * সব ফেরত মিলে খরচের বেশি নয় ([[LoyaltyLedger::giveBack()]])। ⓘ ফেরত দেওয়া পয়েন্ট; প্রচার বন্ধ থাকলে "0"।
     */
    public function givePointsBack(string $sourceType, int $sourceId, string $fraction, string $returnType, int $returnId): string;

    /**
     * ⭐ সারিতে খাটা পয়েন্টের অফারগুলো বসানো — পয়েন্ট জমে খাতায় ([[PromotionDesk::apply()]] → [[LoyaltyLedger::earn()]])।
     * ⓘ বিলের টাকায় কিছু বদলায় না।
     *
     * @param  array<string, mixed>  $line
     * @return string জমা পয়েন্ট
     */
    public function earnPoints(array $line, string $sourceType, int $sourceId, int $sourceLineId): string;

    /**
     * এই সারিতে কত পয়েন্ট জমবে — কেবল দেখানো (নমুনার "এই বিলে পয়েন্ট জমবে +164")।
     *
     * @param  array<string, mixed>  $line
     */
    public function pointsToEarn(array $line): string;

    /**
     * ⭐ বিলের নিজের পয়েন্ট — অফার ছাড়াই, সেটিংয়ের হারে; এক্সট্রা ছাড় সীমা ছাড়ালে শূন্য (মালিক, ১৫ ডিসেম্বর ২০২৬)।
     *
     * ⓘ `$customerId` দিলে সদস্যপদের স্তরের গুণ খাটে (সিলভার ১.৫x …; [[MemberTiers::multiplierFor()]])।
     *
     * @return array{points: string, over_cap: bool}
     */
    public function billPointsToEarn(string $net, string $gross, string $extraDiscount, ?int $customerId = null): array;

    /** ⭐ ঐ পয়েন্ট খাতায় — বিলে একবারই; বিল বাতিলে [[reverseAll()]] ফেরায়। @return string জমা পয়েন্ট */
    public function earnBillPoints(int $customerId, string $net, string $gross, string $extraDiscount, string $sourceType, int $sourceId): string;

    /**
     * ⭐ পয়েন্ট নেই এমন ক্যাটাগরি — এই ক্যাটাগরির সারির টাকায় বিলের পয়েন্ট নয় (রিওয়ার্ড পয়েন্ট, CO/মালিক ২০ ডিসেম্বর ২০২৬;
     * Smile.io/Square-এর "excluded collections")। @return list<int>
     */
    public function pointsExcludedCategories(): array;

    /**
     * ⭐ বিল ফেরত হলে ফেরতের ভাগে বিলের পয়েন্ট কাটা — `$fraction` = ফেরতের টাকা ÷ বিলের টাকা; একটা ফেরতে একবারই।
     *
     * @return string কাটা পয়েন্ট
     */
    public function takeBackBillPoints(int $customerId, string $fraction, string $billSourceType, int $billId, int $returnId): string;

    /** ⛔ পয়েন্ট খরচের সীমা — কমপক্ষে কত পয়েন্ট, বিলের সর্বোচ্চ কত % */
    public function checkPointsSpend(string $points, string $worth, string $bill): void;

    /**
     * ⭐ ক্রেতার দিকের ডিসপ্লেতে দেখানোর মতো চলমান অফার (মালিক, ১২ ডিসেম্বর ২০২৬, ক্রেতার ডিসপ্লের নমুনা "ওকে")।
     * ⛔ কেবল যা এই শাখার সবার জন্য খোলা — নির্দিষ্ট ক্রেতা, ক্রেতার ধরন বা এলাকার অফার পাশের লোককে দেখানো যায় না;
     * অন্য শাখার অফারও নয়। ⓘ বন্ধ থাকলে খালি তালিকা — ডিসপ্লে কেবল দোকানের নাম দেখায়।
     *
     * @return list<array{name: string, summary: string|null, ends_on: string}>
     */
    public function showcase(int $branchId, int $limit = 3): array;

    /**
     * ⭐ কয়েকজন ক্রেতার জমা পয়েন্ট একসাথে — কাউন্টারের গ্রাহক-খোঁজার তালিকায় (fc20: বিক্রয় লয়্যালটির খাতা চেনে না)।
     *
     * @param  list<int>  $customerIds
     * @return array<int, string> customer_id => পয়েন্ট
     */
    public function pointsOfMany(array $customerIds): array;

    /**
     * ⭐ একটা কাগজে পয়েন্ট — কত পেলেন আর কত খরচ করলেন, উল্টানো সারি বাদে (রিটেলের রসিদের "পয়েন্ট" লাইন, ২৫ ডিসেম্বর ২০২৬)।
     *
     * @return array{earned: string, spent: string} দুটোই শূন্য বা ধনাত্মক
     */
    public function pointsOnPaper(string $sourceType, int $sourceId): array;

    /**
     * ⭐ কম্বোর "ফোনে লাগিয়ে দেওয়া" উপাদান — অফার প্রতি পণ্যের তালিকা (fc20)।
     *
     * @param  list<int>  $promotionIds
     * @return array<int, list<int>> promotion_id => product_id-এর তালিকা
     */
    public function fittedItems(array $promotionIds): array;
}
