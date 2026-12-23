<?php

declare(strict_types=1);

namespace App\Core\Contracts;

use Illuminate\Database\Eloquent\Model;

/**
 * ⭐ অনলাইন অর্ডারে গিফট কার্ড আর স্টোর ক্রেডিট — কমার্স খুচরা বিক্রি (Pos) চেনে না, এই চুক্তি চেনে
 *    (Service Mgt-এর রিভিউ, ১৯ ডিসেম্বর ২০২৬; BoundariesTest)।
 *
 * ⓘ বাস্তবায়ন Pos-এর ([[App\Modules\Pos\Services\PosOnlineGiftCards]], ভেতরে কাউন্টারের একই GiftCardService); Pos না থাকলে
 *    [[App\Core\Services\NoOnlineGiftCards]] — কার্ড নেই। ⓘ `$customer` = গ্রাহক, `$invoice` = বিক্রয় বিল (মডিউলের মডেল)।
 * ⛔ তালা, মেয়াদ, "স্টোর ক্রেডিট কেবল নিজের", একই `$ref`-এ একবারই — সব কার্ডের ইঞ্জিনে।
 */
interface OnlineGiftCards
{
    public function isAvailable(): bool;

    /** কার্ডের ব্যালান্স (কেবল পড়া); অচেনা নম্বরে null */
    public function balanceOf(string $code): ?string;

    /**
     * ⛔ কার্ডের গোপন কোড — কাউন্টারের একই গোনা আর তালা; গোপন কোড ছাড়া কার্ডে কিছু চায় না। ভুল হলে `gift_card.pin`-এ থামে।
     * ⓘ খরচের লেনদেনের আগে ডাকা — ভুলের গোনা লেনদেনের সাথে মুছে যায় না।
     */
    public function assertPin(string $code, ?string $pin): void;

    /**
     * অর্ডারে খরচ — ডেবিট কার্ডের দায় / ক্রেডিট ক্রেতার অগ্রিম।
     *
     * @return array{move_id: int, card_id: int, amount: string}
     */
    public function redeemForOrder(string $code, string $amount, Model $customer, int $branchId, string $orderNo, string $ref): array;

    /** বাতিল অর্ডারের খরচ কার্ডে ফেরত — নতুন চলনের id */
    public function restoreForOrder(int $spentMoveId, Model $customer, int $branchId, string $ref): int;

    /** রেফারেল বা ক্যাশব্যাকের স্টোর ক্রেডিট — কার্ডের id */
    public function cashback(Model $customer, string $amount, Model $invoice, string $why = 'cashback'): int;

    /** @return array{code: string, kind: string}|null */
    public function cardFacts(int $cardId): ?array;
}
