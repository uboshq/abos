<?php

declare(strict_types=1);

namespace App\Modules\Commerce\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Commerce\Models\Storefront;
use App\Modules\Commerce\Services\ShopTheme;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;

/**
 * ⭐ গ্যাপ ৭৪ — কর্মী দোকানের রং, লোগো আর ব্যানার বসান/সরান ([[ShopTheme]])। চাবি `commerce.shop.manage`; দোকান দেখা শাখার হতে হবে।
 */
final class ShopThemeController extends Controller implements HasMiddleware
{
    public function __construct(private readonly ShopTheme $theme) {}

    public static function middleware(): array
    {
        return [new Middleware('can:commerce.shop.manage')];
    }

    public function update(Request $request, Storefront $shop): RedirectResponse
    {
        abort_unless(Storefront::viewedIds()->whereKey($shop->id)->exists(), 404);
        $max = intdiv(ShopTheme::MAX_BYTES, 1024);
        $request->validate([
            'theme_accent' => ['nullable', 'string', 'max:7'],
            'logo' => ['nullable', 'file', 'max:'.$max],
            'banner' => ['nullable', 'file', 'max:'.$max],
        ]);

        $this->theme->setAccent($shop, $request->input('theme_accent'));
        foreach (array_keys(ShopTheme::ENTITIES) as $kind) {
            if ($request->hasFile($kind)) {
                $this->theme->upload($shop, $kind, $request->file($kind), $request->user()?->id);
            }
        }

        return back()->with('saved', __('commerce::theme.saved'));
    }

    public function destroy(Storefront $shop, string $kind): RedirectResponse
    {
        abort_unless(Storefront::viewedIds()->whereKey($shop->id)->exists(), 404);
        $this->theme->remove($shop, $kind);

        return back()->with('saved', __('commerce::theme.removed'));
    }
}
