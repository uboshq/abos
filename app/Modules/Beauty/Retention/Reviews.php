<?php

declare(strict_types=1);

namespace App\Modules\Beauty\Retention;

use App\Core\Services\DataScope;
use App\Core\Services\NotificationService;
use App\Models\User;
use App\Modules\Beauty\Models\Review;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * ⭐ বিউটি B4 — ভিজিটের পরে মতামত: গ্রাহক লিংক খুলে ১–৫ তারা আর মন্তব্য দেন, একবারই।
 * ⓘ খারাপ মতামত ([[Review::BAD_AT_MOST]] বা কম) সেই শাখার মতামত-দেখার চাবিওয়ালা ম্যানেজারদের নোটিশে (beauty.bad_review),
 *   প্রতি মতামতে একবার (চাবি); ⛔ গ্রাহকের ফোন নোটিশে যায় না।
 */
final class Reviews
{
    public const VIEW_KEY = 'beauty.review.view';

    public function __construct(private readonly NotificationService $notices) {}

    public function answer(Review $review, int $rating, ?string $comment): Review
    {
        if ($rating < 1 || $rating > 5) {
            throw ValidationException::withMessages(['rating' => __('beauty::retention.rating_bad')]);
        }

        return DB::transaction(function () use ($review, $rating, $comment): Review {
            /** @var Review $locked */
            $locked = Review::acrossBranches()->lockForUpdate()->findOrFail($review->id);
            if ($locked->answered_at !== null) {
                throw ValidationException::withMessages(['rating' => __('beauty::retention.already_answered')]);
            }
            $comment = $comment !== null ? trim(mb_substr($comment, 0, 1000)) : null;
            $locked->forceFill(['rating' => $rating, 'comment' => $comment !== '' ? $comment : null, 'answered_at' => now()])->save();

            if ($rating <= Review::BAD_AT_MOST) {
                $this->warn($locked);
            }

            return $locked;
        });
    }

    private function warn(Review $review): void
    {
        $title = __('beauty::retention.bad_title', ['stars' => $review->rating]);
        $url = route('beauty.review.index', ['bad' => 1]);
        foreach (User::query()->whereHas('companies', fn ($q) => $q->whereKey($review->company_id))->where('is_active', true)->get() as $user) {
            if (! $user->can(self::VIEW_KEY) || ! $this->seesBranch($user, (int) $review->branch_id)) {
                continue;
            }
            $this->notices->send($user, 'beauty.bad_review', $title, $review->comment, $url,
                key: 'beauty.bad_review:'.$review->id, about: $review);
        }
    }

    /** শাখার দেয়াল — নিজের শাখায় বাঁধা কর্মী অন্য শাখার মতামত পান না */
    private function seesBranch(User $user, int $branchId): bool
    {
        return app(DataScope::class)->allows($user, \App\Models\UserDataScope::BRANCH, $branchId);
    }
}
