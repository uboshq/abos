<?php

declare(strict_types=1);

namespace App\Core\Contracts;

use Illuminate\Database\Eloquent\Model;

/**
 * ⭐ কাউন্টারের গিফট কার্ড / স্টোর ক্রেডিট / ক্যাশব্যাক — বিক্রয় Pos চেনে না, চুক্তি চেনে (fc20, BoundariesTest)।
 * ⓘ বাস্তবায়ন Pos-এর ([[App\Modules\Pos\Services\PosGiftCards]]); Pos বন্ধ থাকলে [[App\Core\Services\NoCounterGiftCards]] — কার্ড নেই।
 * ⓘ `$customer` = গ্রাহক, `$invoice` = বিক্রয় বিল (মডিউলের মডেল, Core নাম জানে না)।
 */
interface CounterGiftCards
{
    /** কার্ডের নম্বরে ব্যালান্স — কেবল পড়ে; উত্তর = কাউন্টারের JSON (ok, balance, kind, customer_id, message) */
    public function counterBalance(string $code, string $pin): array;

    /** ⛔ নম্বর, মেয়াদ, ব্যালান্স, গোপন কোড — না মিললে ValidationException */
    public function assertCanRedeem(string $code, string $amount, ?Model $customer, ?string $pin = null): void;

    public function redeem(string $code, string $amount, Model $customer, Model $invoice): void;

    /** বিল বাতিল/ফেরত — ঐ বিলের ক্যাশব্যাক/রেফারেলের ক্রেডিট `$fraction` ভাগে ফেরত */
    public function clawback(Model $invoice, string $ref, string $fraction): void;

    public function cashback(Model $customer, string $amount, Model $invoice, string $why = 'cashback'): void;

    /** ক্রেডিট আগেই খরচ হয়ে গেলে `$ref`-এর ঘাটতি */
    public function shortfall(string $ref): string;
}
