<?php

declare(strict_types=1);

namespace App\Modules\Commerce\Http\Controllers;

use App\Modules\Commerce\Models\Storefront;
use App\Modules\Commerce\Models\StorefrontProduct;
use App\Modules\Commerce\Services\RelatedPicks;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;

/**
 * ⭐ গ্যাপ ৩৯ — অনলাইন পণ্যের তালিকা থেকে এক পণ্যের "এগুলোও দেখুন" ([[RelatedPicks]])।
 * ⛔ হেডারের শাখার বাইরের দোকান নয়; চাবি তালিকা সাজানোর (commerce.listing.manage)।
 */
final class RelatedPickController implements HasMiddleware
{
    public static function middleware(): array
    {
        return [new Middleware('can:commerce.listing.manage')];
    }

    public function update(Request $request, StorefrontProduct $listing, RelatedPicks $picks): RedirectResponse
    {
        abort_unless(Storefront::viewedIds()->whereKey($listing->storefront_id)->exists(), 404);

        $data = $request->validate(['related' => ['nullable', 'string', 'max:500']]);
        $ids = $picks->save($listing, (string) ($data['related'] ?? ''));

        return back()->with('saved', __('commerce::related.saved', ['n' => count($ids)]));
    }
}
