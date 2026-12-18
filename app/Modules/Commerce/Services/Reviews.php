<?php

declare(strict_types=1);

namespace App\Modules\Commerce\Services;

use App\Core\Support\CompanyContext;
use App\Modules\Commerce\Models\Review;
use App\Modules\Commerce\Models\Storefront;
use App\Modules\Commerce\Support\OnlineOrderStatus;
use App\Modules\Customer\Models\Customer;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * ⭐ D6ক (26 Dec 2026) — রিভিউ ও রেটিং।
 *
 * ── ⛔ কে লিখতে পারেন ───────────────────────────────────────────
 * - কেবল লগইন করা ক্রেতা, কেবল যে পণ্য এই দোকানের অর্ডারে হাতে পেয়েছেন (HANDED_OVER) — "যাচাই করা ক্রেতা"।
 * - পণ্যপ্রতি একটা (ইউনিক); প্রকাশের আগে বদলানো যায়, প্রকাশের পরে বদলালে আবার অপেক্ষায়।
 *
 * ── ⛔ কী দেখা যায় ─────────────────────────────────────────────
 * - কর্মী ([[commerce.review.moderate]]) প্রকাশ বা লুকান, উত্তর দেন; দোকানে কেবল প্রকাশিত — ভালো-মন্দ দুটোই (রেটিং দেখে বাছাই নয়)।
 * - নাম কেবল প্রথম নাম + আদ্যক্ষর; ফোন কখনো নয়।
 */
final class Reviews
{
    public const MAX_BODY = 1000;

    /** @return array<int, int> product_id => online_order_id (হাতে পাওয়া, এখনো রিভিউ নেই) */
    public function reviewable(Storefront $shop, Customer $buyer): array
    {
        $done = Review::query()->where('storefront_id', $shop->id)->where('customer_id', $buyer->id)->pluck('product_id')->all();

        return DB::table('sal_order_lines as l')
            ->join('commerce_orders as o', 'o.sales_order_id', '=', 'l.sales_order_id')
            ->where('o.company_id', CompanyContext::id())
            ->where('o.storefront_id', $shop->id)
            ->where('o.customer_id', $buyer->id)
            ->where('o.status', OnlineOrderStatus::HANDED_OVER->value)
            ->whereNotIn('l.product_id', $done)
            ->groupBy('l.product_id')
            ->selectRaw('l.product_id, MAX(o.id) as order_id')
            ->limit(100)
            ->pluck('order_id', 'l.product_id')
            ->map(fn ($id) => (int) $id)->all();
    }

    public function write(Storefront $shop, Customer $buyer, int $productId, int $rating, ?string $body): Review
    {
        if ($rating < 1 || $rating > 5) {
            throw ValidationException::withMessages(['rating' => __('commerce::review.refuse.rating')]);
        }

        $body = $body !== null ? trim(mb_substr($body, 0, self::MAX_BODY)) : null;

        return DB::transaction(function () use ($shop, $buyer, $productId, $rating, $body): Review {
            $mine = Review::query()->where('storefront_id', $shop->id)->where('customer_id', $buyer->id)->where('product_id', $productId)
                ->lockForUpdate()->first();

            if ($mine !== null) {
                // ⓘ বদলালে আবার কর্মীর চোখে
                $mine->forceFill(['rating' => $rating, 'body' => $body === '' ? null : $body, 'status' => Review::PENDING, 'decided_by' => null, 'decided_at' => null])->save();

                return $mine;
            }

            $orderId = $this->reviewable($shop, $buyer)[$productId] ?? null;

            if ($orderId === null) {
                throw ValidationException::withMessages(['rating' => __('commerce::review.refuse.not_bought')]);
            }

            return Review::query()->create([
                'company_id' => CompanyContext::id(), 'storefront_id' => $shop->id, 'product_id' => $productId, 'customer_id' => $buyer->id,
                'online_order_id' => $orderId, 'rating' => $rating, 'body' => $body === '' ? null : $body, 'status' => Review::PENDING,
            ]);
        });
    }

    public function decide(Review $review, string $status, ?string $reply, int $userId): Review
    {
        if (! in_array($status, [Review::PUBLISHED, Review::HIDDEN], true)) {
            throw ValidationException::withMessages(['status' => __('commerce::review.refuse.status')]);
        }

        $review->forceFill([
            'status' => $status,
            'reply' => $reply !== null && trim($reply) !== '' ? trim(mb_substr($reply, 0, self::MAX_BODY)) : $review->reply,
            'decided_by' => $userId, 'decided_at' => now(),
        ])->save();

        return $review;
    }

    /**
     * @param  list<int>  $productIds
     * @return array<int, array{avg: string, count: int}> গড় এক দশমিকে, SQL-এর ROUND থেকে (ক-৬, float নয়)
     */
    public function summary(Storefront $shop, array $productIds): array
    {
        if ($productIds === []) {
            return [];
        }

        return Review::query()->where('storefront_id', $shop->id)->where('status', Review::PUBLISHED)->whereIn('product_id', $productIds)
            ->groupBy('product_id')->selectRaw('product_id, ROUND(AVG(rating), 1) as avg_rating, COUNT(*) as n')->get()
            ->mapWithKeys(fn ($r) => [(int) $r->product_id => ['avg' => (string) $r->avg_rating, 'count' => (int) $r->n]])->all();
    }
}
