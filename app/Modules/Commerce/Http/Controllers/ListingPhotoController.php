<?php

declare(strict_types=1);

namespace App\Modules\Commerce\Http\Controllers;

use App\Core\Engines\Attachment\AttachmentEngine;
use App\Core\Services\MenuBuilder;
use App\Http\Controllers\Controller;
use App\Modules\Commerce\Services\ListingPhotos;
use App\Modules\Inventory\Models\Product;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Illuminate\View\View;

/**
 * ⭐ গ্যাপ ১১ — পণ্যের পাতার বাড়তি ছবি: দেখা, তোলা, সরানো ([[ListingPhotos]])।
 *
 * ⓘ পণ্যের পাতার মতোই কোম্পানির পণ্য ধরে (সব দোকানে এক); প্রধান ছবি গুদামের পণ্যেই বদলায়, এখানে নয়।
 */
final class ListingPhotoController extends Controller implements HasMiddleware
{
    public function __construct(
        private readonly MenuBuilder $menu,
        private readonly ListingPhotos $photos,
    ) {}

    public static function middleware(): array
    {
        return [
            new Middleware('can:commerce.view'),
            new Middleware('can:commerce.listing.manage', except: ['index', 'show']),
        ];
    }

    public function index(Request $request, Product $product): View
    {
        return view('commerce::listing.photos', [
            'menu' => $this->menu->forUser($request->user()),
            'product' => $product,
            'photos' => $this->photos->of((int) $product->id),
            'max' => ListingPhotos::MAX,
        ]);
    }

    public function show(Product $product, int $photo): Response
    {
        $file = $this->photos->find((int) $product->id, $photo);
        abort_if($file === null, 404);

        $engine = app(AttachmentEngine::class);
        abort_unless($engine->exists($file), 404);

        return response($engine->contents($file), 200, [
            'Content-Type' => (string) $file->mime_type,
            'Cache-Control' => 'private, max-age=3600',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    public function store(Request $request, Product $product): RedirectResponse
    {
        $request->validate([
            'photo' => ['required', 'file', 'max:'.intdiv(ListingPhotos::MAX_BYTES, 1024)],
        ]);

        $this->photos->add($product, $request->file('photo'), $request->user()?->id);

        return back()->with('saved', __('commerce::listing_photos.added'));
    }

    public function destroy(Product $product, int $photo): RedirectResponse
    {
        $this->photos->remove($product, $photo);

        return back()->with('saved', __('commerce::listing_photos.removed'));
    }
}
