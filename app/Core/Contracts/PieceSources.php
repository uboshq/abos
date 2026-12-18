<?php

declare(strict_types=1);

namespace App\Core\Contracts;

/**
 * ⭐ সিরিয়ালের পিসটা কোন কেনার কাগজে এসেছিল — বিক্রয় ক্রয় চেনে না (ক্রয়ই বিক্রয়ের উপর দাঁড়ানো), চুক্তি চেনে (fc20, BoundariesTest)।
 * ⓘ বাস্তবায়ন ক্রয়ের ([[App\Modules\Purchase\Services\PurchasePieceSources]]); ক্রয় বন্ধ থাকলে [[App\Core\Services\NoPieceSources]] — উৎস জানা নেই।
 */
interface PieceSources
{
    /**
     * `$type` = মজুদের in_source_type, `$id` = কাগজের id; কেনার কাগজ না হলে বা না পেলে null।
     *
     * @return array{supplier: string, doc: string}|null
     */
    public function sourceOf(string $type, int $id): ?array;
}
