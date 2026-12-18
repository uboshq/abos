<?php

declare(strict_types=1);

namespace App\Modules\Commerce\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Commerce\Models\Storefront;
use App\Modules\Commerce\Models\StorefrontProduct;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Illuminate\Validation\Rule;

/**
 * ⭐ গ্যাপ ৬৫ — দোকানের পণ্যে প্রি-অর্ডার/ব্যাক-অর্ডার আর আসার দিন ([[ShopShelf]], [[OnlineOrders::place()]])।
 * ⓘ কেবল দেখা শাখার দোকান; বদল অডিটে (দোকানের পণ্য IsAudited)।
 */
final class ListingAdvanceController extends Controller implements HasMiddleware
{
    public static function middleware(): array
    {
        return [new Middleware('can:commerce.listing.manage')];
    }

    public function update(Request $request, StorefrontProduct $listing): RedirectResponse
    {
        abort_unless(Storefront::viewedIds()->whereKey($listing->storefront_id)->exists(), 404);

        $data = $request->validate([
            'advance_mode' => ['nullable', Rule::in(StorefrontProduct::ADVANCE_MODES)],
            'available_on' => ['nullable', 'date', 'after_or_equal:today', 'before:+2 years'],
        ]);

        $mode = $data['advance_mode'] ?? null;
        $listing->forceFill(['advance_mode' => $mode, 'available_on' => $mode === null ? null : ($data['available_on'] ?? null)])->save();

        return back()->with('saved', __('commerce::advance.saved'));
    }
}
