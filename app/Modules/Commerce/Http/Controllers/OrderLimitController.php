<?php

declare(strict_types=1);

namespace App\Modules\Commerce\Http\Controllers;

use App\Modules\Commerce\Models\Storefront;
use App\Modules\Commerce\Models\StorefrontProduct;
use App\Modules\Commerce\Services\OrderLimits;
use App\Modules\Inventory\Models\Product;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Illuminate\Validation\ValidationException;

/**
 * ⭐ E9 (6 Jan 2028) — অনলাইন পণ্যের তালিকা থেকে দোকানের এক পণ্যের অর্ডারপ্রতি কম আর বেশির সীমা ([[OrderLimits]])।
 * ⓘ প্রকাশের বোতাম ([[ListingController::update()]]) আলাদা — এই ফর্ম প্রকাশ বা সময় ছোঁয় না।
 * ⛔ হেডারের শাখার বাইরের দোকান নয়; একক ভগ্নাংশ না নিলে পূর্ণ সংখ্যা; সর্বোচ্চ সর্বনিম্নের কম নয়।
 */
final class OrderLimitController implements HasMiddleware
{
    public static function middleware(): array
    {
        return [new Middleware('can:commerce.listing.manage')];
    }

    public function update(Request $request, StorefrontProduct $listing): RedirectResponse
    {
        abort_unless(Storefront::viewedIds()->whereKey($listing->storefront_id)->exists(), 404);

        $data = $request->validate([
            'min_qty' => ['nullable', 'numeric', 'gt:0', 'max:100000'],
            'max_qty' => ['nullable', 'numeric', 'gt:0', 'max:100000'],
            // ⭐ গ্যাপ ৪৫ — ক্রেতাপিছু সব অর্ডার মিলিয়ে ([[OrderLimits::perBuyer()]])
            'max_per_buyer' => ['nullable', 'numeric', 'gt:0', 'max:100000'],
        ]);

        $min = isset($data['min_qty']) ? (string) $data['min_qty'] : null;
        $max = isset($data['max_qty']) ? (string) $data['max_qty'] : null;
        $each = isset($data['max_per_buyer']) ? (string) $data['max_per_buyer'] : null;
        $whole = ! (bool) (Product::query()->with('unit')->find($listing->product_id)?->unit?->allows_fraction ?? false);
        $errors = [];

        foreach (['min_qty' => $min, 'max_qty' => $max, 'max_per_buyer' => $each] as $field => $value) {
            if ($value !== null && $whole && bccomp($value, bcadd($value, '0', 0), 4) !== 0) {
                $errors[$field] = __('commerce::limits.refuse.whole');
            }
        }

        if ($min !== null && $max !== null && bccomp($max, $min, 4) < 0) {
            $errors['max_qty'] = __('commerce::limits.refuse.max_below_min');
        }

        // ⓘ ক্রেতাপিছু মোট এক অর্ডারের কমের চেয়ে ছোট হলে কেউ কিনতেই পারেন না
        if ($min !== null && $each !== null && bccomp($each, $min, 4) < 0) {
            $errors['max_per_buyer'] = __('commerce::limits.refuse.each_below_min');
        }

        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }

        $listing->fill(['min_qty' => $min, 'max_qty' => $max, 'max_per_buyer' => $each])->save();

        return back()->with('saved', __('commerce::limits.saved', [
            'min' => $min === null ? '—' : OrderLimits::show($min),
            'max' => $max === null ? '—' : OrderLimits::show($max),
            'each' => $each === null ? '—' : OrderLimits::show($each),
        ]));
    }
}
