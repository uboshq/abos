<?php

declare(strict_types=1);

namespace App\Core\Contracts;

/**
 * ⭐ কাউন্টারের ব্যবসার ধরন (প্যাক) — বিক্রয় আর মজুদ Pos চেনে না, চুক্তি চেনে (fc20, BoundariesTest)।
 * ⓘ বাস্তবায়ন Pos-এর ([[App\Modules\Pos\Services\PosCounterKinds]]); Pos বন্ধ থাকলে [[App\Core\Services\NoCounterKinds]] — কোনো ধরন চালু নয়।
 */
interface CounterKinds
{
    /** শাখায় (বা ঐ টিলে) ফার্মেসির ধরন চালু কি না */
    public function isPharmacy(?int $branchId, ?int $tillId = null): bool;
}
