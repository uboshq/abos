<?php

declare(strict_types=1);

namespace App\Modules\Commerce\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Commerce\Models\Storefront;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\View\View;

/**
 * ⭐ D1 - the shop as an app on the buyer's phone (PWA; CO 20 Dec 2026, on Beauty D8's pattern [[\App\Modules\Beauty\Http\Controllers\Digital\PwaController]]):
 * the manifest (name, colour, start page), a letter icon in the shop's colour, the worker and its offline page - all under
 * /store/<shop>/ behind [[OpensTheShopDoor]], so a draft, closed or switched-off shop has no app either.
 * ⛔ Nothing personal is kept on the phone: the worker is network-first and stores only the offline page; checkout, pay,
 *    account and every POST pass straight through ([[Resources/pwa/worker.js]]).
 */
final class ShopAppController extends Controller
{
    /** bump when the worker changes - the old caches of this shop are dropped */
    public const VERSION = 'shop-pwa-1';

    /** the colour when the shop has none of its own (the app's own accent, as a number - no #hex in views) */
    private const FALLBACK = '#0f766e';

    public function manifest(Request $request): JsonResponse
    {
        $shop = $this->shop($request);
        $base = '/store/'.$shop->public_id;
        /*
         * ⛔ ফোনের অ্যাপের নাম দোকানের নিজের ভাষায় — ব্রাউজার manifest আনে ক্রেতার বেছে নেওয়া ভাষা ছাড়াই, তাই অ্যাপের চলতি ভাষায়
         *    ইংরেজি দোকানও বাংলা নামে বসত (rt22b)। অর্ডারের SMS, ফিড আর দামের খবরের মতোই `default_locale` ([[OrderTexts]])।
         */
        $locale = $shop->default_locale === 'bn' ? 'bn' : 'en';
        $name = $locale === 'bn' && filled($shop->name_bn) ? (string) $shop->name_bn : (string) $shop->name_en;

        return response()->json([
            'id' => $base,
            'name' => $name,
            'short_name' => mb_substr($name, 0, 12),
            'description' => __('commerce::pwa.description', ['shop' => $name], $locale),
            'lang' => $locale,
            'start_url' => $base.'?src=pwa',
            'scope' => $base,
            'display' => 'standalone',
            'orientation' => 'portrait',
            'background_color' => 'white',
            'theme_color' => $this->accent($shop),
            'icons' => [
                ['src' => $base.'/icon.svg', 'sizes' => 'any', 'type' => 'image/svg+xml', 'purpose' => 'any'],
                ['src' => $base.'/icon.svg?maskable=1', 'sizes' => 'any', 'type' => 'image/svg+xml', 'purpose' => 'maskable'],
            ],
            'shortcuts' => [
                ['name' => __('commerce::pwa.browse', [], $locale), 'url' => $base.'/browse?src=pwa'],
                ['name' => __('commerce::account.my_account', [], $locale), 'url' => $base.'/login?src=pwa'],
            ],
        ], 200, ['Content-Type' => 'application/manifest+json', 'Cache-Control' => 'public, max-age=3600']);
    }

    public function icon(Request $request): Response
    {
        $shop = $this->shop($request);
        $letter = htmlspecialchars(mb_strtoupper(mb_substr(trim((string) $shop->name_en) ?: 'S', 0, 1)), ENT_XML1);
        $radius = $request->query('maskable') === '1' ? 0 : 96;
        $svg = '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 512 512">'
            .'<rect width="512" height="512" rx="'.$radius.'" fill="'.$this->accent($shop).'"/>'
            .'<text x="256" y="256" dy=".35em" text-anchor="middle" font-family="system-ui,-apple-system,Segoe UI,sans-serif" '
            .'font-size="260" font-weight="700" fill="white">'.$letter.'</text></svg>';

        return response($svg, 200, ['Content-Type' => 'image/svg+xml', 'Cache-Control' => 'public, max-age=86400', 'X-Content-Type-Options' => 'nosniff']);
    }

    public function worker(Request $request): Response
    {
        $shop = $this->shop($request);
        $base = '/store/'.$shop->public_id;
        $js = (string) file_get_contents(dirname(__DIR__, 2).'/Resources/pwa/worker.js');
        $js = str_replace(['__VERSION__', '__OFFLINE__', '__SHOP__', '__BASE__'],
            [self::VERSION.'-'.$shop->public_id, $base.'/offline', (string) $shop->public_id, $base], $js);

        return response($js, 200, [
            'Content-Type' => 'application/javascript; charset=utf-8',
            'Cache-Control' => 'no-cache',
            // ⓘ the shop's front page is /store/<shop> (no slash), above the worker's own folder - so the scope is widened to it.
            //   A public id is a fixed-length UUID, so no other shop's address starts with this one.
            'Service-Worker-Allowed' => $base,
        ]);
    }

    public function offline(Request $request): View
    {
        return view('commerce::storefront.offline', ['shop' => $this->shop($request)]);
    }

    /** the shop's own colour (gap 74, already checked against white text), or null - the layout's theme-color reads it too */
    public static function shopColour(Storefront $shop): ?string
    {
        $hex = strtolower((string) $shop->theme_accent);

        return preg_match('/^#[0-9a-f]{6}$/', $hex) === 1 ? $hex : null;
    }

    private function accent(Storefront $shop): string
    {
        return self::shopColour($shop) ?? self::FALLBACK;
    }

    private function shop(Request $request): Storefront
    {
        /** @var Storefront $shop */
        $shop = $request->attributes->get('commerce_shop');

        return $shop;
    }
}
