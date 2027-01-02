<?php

declare(strict_types=1);

namespace App\Modules\Commerce\Http\Controllers;

use App\Core\ListFilter\Standard;
use App\Core\Services\MenuBuilder;
use App\Http\Controllers\Controller;
use App\Modules\Commerce\Models\Review;
use App\Modules\Commerce\Models\Storefront;
use App\Modules\Commerce\Services\Reviews;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * ⭐ D6ক (26 Dec 2026) — রিভিউয়ের সারি: অপেক্ষায় আগে; প্রকাশ, লুকানো, উত্তর ([[Reviews]])।
 */
final class ReviewController extends Controller implements HasMiddleware
{
    public function __construct(private readonly MenuBuilder $menu, private readonly Reviews $reviews) {}

    public static function middleware(): array
    {
        return [
            new Middleware('can:commerce.view'),
            new Middleware('can:commerce.review.moderate', except: ['index']),
        ];
    }

    public function index(Request $request): View
    {
        $filters = $request->validate([
            'status' => ['nullable', Rule::in([Review::PENDING, Review::PUBLISHED, Review::HIDDEN])],
            'rating' => ['nullable', 'integer', 'between:1,5'],
        ]);

        $rows = Review::query()->with(['customer', ...\App\Modules\Customer\Models\Customer::placeVia('customer'), 'product', 'storefront'])->whereIn('storefront_id', Storefront::viewedIds())
            ->when($filters['status'] ?? null, fn ($q, $v) => $q->where('status', $v))
            ->when($filters['rating'] ?? null, fn ($q, $v) => $q->where('rating', $v))
            ->orderByRaw("CASE status WHEN 'pending' THEN 0 ELSE 1 END")->latest('id')
            ->tap(Standard::on(dates: 'created_at', of: ['customer_id', 'product_id', 'storefront_id'], find: ['body', 'customer', 'product']))
            ->paginate(\App\Core\Support\PerPage::of())->withQueryString();

        return view('commerce::review.index', [
            'menu' => $this->menu->forUser($request->user()),
            'rows' => $rows,
            'filters' => $filters,
        ]);
    }

    public function decide(Request $request, Review $review): RedirectResponse
    {
        // ⛔ অন্য শাখার দোকানের রিভিউ — অস্তিত্বও জানানো হয় না (E8-এর সাথে সারানো)
        abort_unless(Storefront::viewedIds()->whereKey($review->storefront_id)->exists(), 404);

        $data = $request->validate([
            'status' => ['required', Rule::in([Review::PUBLISHED, Review::HIDDEN])],
            'reply' => ['nullable', 'string', 'max:'.Reviews::MAX_BODY],
        ]);

        $this->reviews->decide($review, $data['status'], $data['reply'] ?? null, (int) $request->user()->id);

        return back()->with('saved', __('commerce::review.decided.'.$data['status']));
    }
}
