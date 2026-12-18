<?php

declare(strict_types=1);

namespace App\Modules\Beauty\TokenDoors;

use App\Core\Contracts\OpensByToken;
use App\Core\Support\TokenDoorKey;
use App\Modules\Beauty\Models\Review;

/**
 * ⭐ বিউটি B4 — ভিজিটের পরে মতামতের লিংকের দরজা ([[\App\Http\Middleware\TokenDoor]]): চাবি লিংকের এলোমেলো ৪০ অক্ষরের টোকেন,
 *   খাতায় কেবল sha256। চাওয়ার ৩০ দিন পরে আর খোলে না; দেওয়া হয়ে গেলেও খোলে, কেবল "ধন্যবাদ" দেখাতে।
 */
final class BeautyReviewDoor implements OpensByToken
{
    public const OPEN_DAYS = 30;

    public function module(): string
    {
        return 'beauty';
    }

    public function tokenParameter(): string
    {
        return 'token';
    }

    public function shape(): string
    {
        return '/^[A-Za-z0-9]{40}$/';
    }

    public function reason(): string
    {
        return 'Beauty visit review link - shows only the shop name and the visit date, takes 1-5 stars and a comment once; no customer data shown';
    }

    public function open(string $token): ?TokenDoorKey
    {
        $review = Review::forToken($token);

        if ($review === null || ($review->answered_at === null && $review->asked_at->lt(now()->subDays(self::OPEN_DAYS)))) {
            return null;
        }

        return new TokenDoorKey((int) $review->company_id, (int) $review->branch_id, $review);
    }
}
