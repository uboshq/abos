<?php

declare(strict_types=1);

namespace App\Modules\Commerce\Http\Controllers;

use App\Core\Engines\Attachment\AttachmentEngine;
use App\Http\Controllers\Controller;
use App\Models\Attachment;
use App\Modules\Commerce\Models\Storefront;
use App\Modules\Commerce\Models\StorefrontProduct;
use App\Modules\Commerce\Services\ProductFeed;
use App\Modules\Inventory\Models\Product;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/**
 * ⭐ D6খ (27 Dec 2026) — দোকানের পাবলিক ফিড আর পণ্যের ছবি (দরজা [[OpensTheShopDoor]] — চালু দোকান, চালু কমার্স)।
 */
final class ProductFeedController extends Controller
{
    /** ⓘ চাবি মিললে তবেই — না মিললে 404 (চাবি আছে কি না-ও বলা নয়) */
    public function feed(Request $request, string $shop, string $token): Response
    {
        $store = $this->shop($request);
        abort_unless($store->feed_token !== null && hash_equals((string) $store->feed_token, $token), 404);

        return response(app(ProductFeed::class)->xml($store), 200, [
            'Content-Type' => 'application/xml; charset=UTF-8',
            'Cache-Control' => 'public, max-age=3600',
            'X-Robots-Tag' => 'noindex',
        ]);
    }

    /**
     * ⓘ কেবল এই দোকানে প্রকাশিত পণ্যের প্রধান ছবি, কেবল ছবির ফাইল — অন্য সংযুক্তি (চালান, কাগজ) এই পথে কখনো নয়।
     */
    public function image(Request $request, string $shop, int $product): Response
    {
        $store = $this->shop($request);
        abort_unless(StorefrontProduct::query()->where('storefront_id', $store->id)->where('product_id', $product)->where('published', true)->exists(), 404);

        $imageId = Product::query()->whereKey($product)->value('primary_image_id');
        $file = $imageId !== null ? Attachment::query()->find($imageId) : null;
        abort_if($file === null || ! in_array(strtolower((string) $file->mime_type), ['image/jpeg', 'image/png', 'image/webp', 'image/gif'], true), 404);

        $engine = app(AttachmentEngine::class);
        abort_unless($engine->exists($file), 404);

        return response($engine->contents($file), 200, [
            'Content-Type' => (string) $file->mime_type,
            'Cache-Control' => 'public, max-age=86400',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    private function shop(Request $request): Storefront
    {
        /** @var Storefront $shop */
        $shop = $request->attributes->get('commerce_shop');

        return $shop;
    }
}
