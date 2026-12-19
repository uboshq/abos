<?php

declare(strict_types=1);

namespace App\Modules\Beauty\Http\Controllers\Retention;

use App\Core\Support\CompanyContext;
use App\Http\Controllers\Controller;
use App\Models\Company;
use App\Modules\Beauty\Models\Appointment;
use App\Modules\Beauty\Models\Review;
use App\Modules\Beauty\Retention\Reviews;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * ⭐ বিউটি B4 — গ্রাহকের মতামতের পাতা, লগইন ছাড়া ([[\App\Modules\Beauty\TokenDoors\BeautyReviewDoor]] দরজা খোলে, কোম্পানি বসায়)।
 * ⓘ দেখায় কেবল দোকানের নাম আর ভিজিটের দিন — নাম, ফোন, সেবা নয়।
 */
final class ReviewPageController extends Controller
{
    public function show(string $token): View
    {
        $review = $this->reviewOf($token);

        return view('beauty::retention.review', [
            'review' => $review,
            'token' => $token,
            'shop' => (string) Company::query()->find(CompanyContext::id())?->name(),
            'visit' => Appointment::query()->withoutGlobalScopes()->whereKey($review->appointment_id)->value('starts_at'),
            // ⭐ শাখার গুগল রিভিউর লিংক — মতামত দেওয়ার পরে, ⛔ তারা যা-ই দিন সবাইকে (কেবল খুশিদের দেখানো = "review gating", গুগলের নিয়মে নিষেধ)
            'google' => $review->answered_at === null ? null : \App\Modules\Beauty\Models\BranchProfile::query()->withoutGlobalScopes()
                ->where('company_id', CompanyContext::id())->where('branch_id', $review->branch_id)->value('google_review_url'),
        ]);
    }

    public function answer(Request $request, string $token, Reviews $reviews): RedirectResponse
    {
        $review = $this->reviewOf($token);
        $data = $request->validate([
            'rating' => ['required', 'integer', 'between:1,5'],
            'comment' => ['nullable', 'string', 'max:1000'],
        ]);
        $reviews->answer($review, (int) $data['rating'], $data['comment'] ?? null);

        return redirect()->route('beauty.public.review', $token);
    }

    /** দরজা কোম্পানি খুলেছে; সারি এখানে আবার, তার ভেতরে খোঁজা */
    private function reviewOf(string $token): Review
    {
        $review = Review::forToken($token);
        abort_if($review === null || (int) $review->company_id !== CompanyContext::id(), 404);

        return $review;
    }
}
