<?php

declare(strict_types=1);

namespace App\Modules\Commerce\Http\Controllers;

use App\Core\Engines\Attachment\AttachmentEngine;
use App\Http\Controllers\Controller;
use App\Models\Attachment;
use App\Modules\Commerce\Models\Storefront;
use App\Modules\Commerce\Models\StorefrontProduct;
use App\Modules\Commerce\Services\ListingPhotos;
use App\Modules\Commerce\Services\ProductFeed;
use App\Modules\Commerce\Services\ProductPages;
use App\Modules\Commerce\Services\ShopTheme;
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

    /** ⭐ গ্যাপ ৬৭ — একই ফিড CSV-তে; চাবি না মিললে 404 */
    public function feedCsv(Request $request, string $shop, string $token): Response
    {
        $store = $this->shop($request);
        abort_unless($store->feed_token !== null && hash_equals((string) $store->feed_token, $token), 404);

        return response(app(ProductFeed::class)->csv($store), 200, [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Content-Disposition' => 'inline; filename="feed.csv"',
            'Cache-Control' => 'public, max-age=3600',
            'X-Robots-Tag' => 'noindex',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    /**
     * ⭐ E1 — sitemap.xml: দোকানের পাতা আর যেসব প্রকাশিত পণ্যের নিজের পাতা আছে।
     * ⓘ দোকান সার্চে না চাইলে (noindex) 404 — sitemap দিলে নিজের কথাই উল্টে যেত।
     */
    public function sitemap(Request $request, string $shop): Response
    {
        $store = $this->shop($request);
        abort_if((bool) $store->noindex, 404);

        $xml = '<?xml version="1.0" encoding="UTF-8"?>'."\n".'<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">'."\n";

        foreach (app(ProductPages::class)->sitemap($store) as $url) {
            $xml .= '  <url><loc>'.htmlspecialchars($url['loc'], ENT_XML1 | ENT_QUOTES, 'UTF-8').'</loc>'
                .($url['lastmod'] !== null ? '<lastmod>'.$url['lastmod'].'</lastmod>' : '')."</url>\n";
        }

        return response($xml.'</urlset>'."\n", 200, ['Content-Type' => 'application/xml; charset=UTF-8', 'Cache-Control' => 'public, max-age=3600']);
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

        [$bytes, $type] = self::forFeeds($engine->contents($file), (string) $file->mime_type);

        return response($bytes, 200, [
            'Content-Type' => $type,
            'Cache-Control' => 'public, max-age=86400',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    /**
     * ⭐ এই পথটাই Facebook ক্যাটালগের `image_link` আর `og:image` — WebP সেখানে চলে কি না Meta নিশ্চিত করে না (JPEG/PNG নিরাপদ),
     *   তাই WebP হয়ে জমা ছবি এখানে JPEG হয়ে যায় (স্টোরেজ, ২০ ডিসেম্বর ২০২৬: সংযুক্তির ছবি এখন WebP)। ⓘ GD খুলতে না পারলে যেমন ছিল।
     *
     * @return array{0: string, 1: string}
     */
    public static function forFeeds(string $bytes, string $mime): array
    {
        if (strtolower($mime) !== 'image/webp') {
            return [$bytes, $mime];
        }

        $image = @imagecreatefromstring($bytes);
        if ($image === false) {
            return [$bytes, $mime];
        }

        // ⓘ JPEG-এ স্বচ্ছতা নেই — সাদা পটে বসানো, নইলে ফাঁকা অংশ কালো হত
        $flat = imagecreatetruecolor(imagesx($image), imagesy($image));
        imagefill($flat, 0, 0, (int) imagecolorallocate($flat, 255, 255, 255));
        imagecopy($flat, $image, 0, 0, 0, 0, imagesx($image), imagesy($image));

        ob_start();
        imagejpeg($flat, null, 85);

        return [(string) ob_get_clean(), 'image/jpeg'];
    }

    /**
     * ⭐ গ্যাপ ১১ — পণ্যের পাতার বাড়তি ছবি: কেবল এই দোকানে প্রকাশিত পণ্যের, কেবল ওই পণ্যের `web_photo`, কেবল ছবির ধরন।
     */
    public function photo(Request $request, string $shop, int $product, int $photo): Response
    {
        $store = $this->shop($request);
        abort_unless(StorefrontProduct::query()->where('storefront_id', $store->id)->where('product_id', $product)->where('published', true)->exists(), 404);

        $file = app(ListingPhotos::class)->find($product, $photo);
        abort_if($file === null, 404);

        $engine = app(AttachmentEngine::class);
        abort_unless($engine->exists($file), 404);

        return response($engine->contents($file), 200, [
            'Content-Type' => (string) $file->mime_type,
            'Cache-Control' => 'public, max-age=86400',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    /** ⭐ গ্যাপ ৭৪ — দোকানের লোগো/ব্যানার: কেবল এই দোকানের চলতি ছবি, কেবল ছবির ধরন */
    public function brand(Request $request, string $shop, string $kind): Response
    {
        $file = app(ShopTheme::class)->image($this->shop($request), $kind);
        abort_if($file === null || ! array_key_exists(strtolower((string) $file->mime_type), ShopTheme::KINDS), 404);

        $engine = app(AttachmentEngine::class);
        abort_unless($engine->exists($file), 404);

        return response($engine->contents($file), 200, [
            'Content-Type' => (string) $file->mime_type,
            'Cache-Control' => 'public, max-age=3600',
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
