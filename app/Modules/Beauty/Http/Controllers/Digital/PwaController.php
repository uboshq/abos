<?php

declare(strict_types=1);

namespace App\Modules\Beauty\Http\Controllers\Digital;

use App\Http\Controllers\Controller;
use App\Modules\Beauty\Models\Brand;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\View\View;

/**
 * Beauty digital D8 (19 Dec 2026) - the brand's booking pages install as an app on the customer's phone (PWA).
 * One manifest and one service worker per brand, under /book/{brand}/ (so each brand is its own app, scope = its pages).
 * The worker is network-first and keeps only the offline page: bookings, codes, balances and payments always come from the
 * server, nothing personal is stored on the phone. Behind the brand door like every other brand page.
 */
final class PwaController extends Controller
{
    /** bump when the worker's code changes - the old cache is dropped on activate */
    public const VERSION = 'bw-pwa-2';

    public function manifest(Request $request): JsonResponse
    {
        $brand = $this->brandOf($request);
        $name = app()->getLocale() === 'bn' && filled($brand->name_bn) ? (string) $brand->name_bn : (string) $brand->name_en;
        $base = '/book/'.$brand->booking_slug;

        return response()->json([
            'id' => $base.'/',
            'name' => $name,
            'short_name' => mb_substr($name, 0, 12),
            'description' => __('beauty::pwa.description', ['brand' => $name]),
            // inside the scope: /book/<brand> itself is not under /book/<brand>/
            'start_url' => $base.'/app?src=pwa',
            'scope' => $base.'/',
            'display' => 'standalone',
            'orientation' => 'portrait',
            'background_color' => 'white',
            'theme_color' => $this->accent($brand),
            'icons' => [
                ['src' => $base.'/icon.svg', 'sizes' => 'any', 'type' => 'image/svg+xml', 'purpose' => 'any'],
                ['src' => $base.'/icon.svg?maskable=1', 'sizes' => 'any', 'type' => 'image/svg+xml', 'purpose' => 'maskable'],
            ],
            'shortcuts' => [
                ['name' => __('beauty::pwa.book'), 'url' => $base.'/app?src=pwa'],
                ['name' => __('beauty::portal.title'), 'url' => $base.'/me'],
            ],
        ], 200, ['Content-Type' => 'application/manifest+json', 'Cache-Control' => 'public, max-age=3600']);
    }

    /** The brand's letter on its colour - an icon that needs no upload (the logo can replace it later) */
    public function icon(Request $request): Response
    {
        $brand = $this->brandOf($request);
        $letter = htmlspecialchars(mb_strtoupper(mb_substr(trim((string) $brand->name_en) ?: 'B', 0, 1)), ENT_XML1);
        $radius = $request->query('maskable') === '1' ? 0 : 96;
        $svg = '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 512 512">'
            .'<rect width="512" height="512" rx="'.$radius.'" fill="'.$this->accent($brand).'"/>'
            .'<text x="256" y="256" dy=".35em" text-anchor="middle" font-family="system-ui,-apple-system,Segoe UI,sans-serif" '
            .'font-size="260" font-weight="700" fill="white">'.$letter.'</text></svg>';

        return response($svg, 200, ['Content-Type' => 'image/svg+xml', 'Cache-Control' => 'public, max-age=86400', 'X-Content-Type-Options' => 'nosniff']);
    }

    /** The worker - served under the brand's path so its scope is the brand's pages only */
    public function worker(Request $request): Response
    {
        $brand = $this->brandOf($request);
        $offline = '/book/'.$brand->booking_slug.'/offline';
        $js = (string) file_get_contents(dirname(__DIR__, 3).'/Resources/pwa/worker.js');
        $js = str_replace(['__VERSION__', '__OFFLINE__', '__FAMILY__'], [self::VERSION.'-'.$brand->booking_slug, $offline, (string) $brand->booking_slug], $js);

        return response($js, 200, [
            'Content-Type' => 'application/javascript; charset=utf-8',
            'Cache-Control' => 'no-cache',
            'Service-Worker-Allowed' => '/book/'.$brand->booking_slug.'/',
        ]);
    }

    public function offline(Request $request): View
    {
        return view('beauty::digital.offline', ['brand' => $this->brandOf($request)]);
    }

    private function accent(Brand $brand): string
    {
        $accent = (string) $brand->accent;

        return preg_match('/^#[0-9a-fA-F]{6}$/', $accent) === 1 ? strtolower($accent) : '#be185d';
    }

    private function brandOf(Request $request): Brand
    {
        /** @var Brand $brand */
        $brand = $request->attributes->get('beauty_brand');

        return $brand;
    }
}
