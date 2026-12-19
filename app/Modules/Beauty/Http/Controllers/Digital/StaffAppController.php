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
 * Beauty plan row 36 - the staff app: "My day" (beauty.my_day) installs on a stylist's phone as an app (PWA). The manifest,
 * icon, worker and offline page sit under /beauty/my-day/ behind the same sign-in and permission as the page itself;
 * the worker is the brand app's one (Resources/pwa/worker.js): network first, only the offline page kept - the day's
 * bookings, notes and allergies are never stored on the phone.
 */
final class StaffAppController extends Controller
{
    /** the app's pages: "My day" and below (the scope is a prefix, so /beauty/my-day itself is inside) */
    public const SCOPE = '/beauty/my-day';

    /** the worker's cache family (not a brand slug: a slug never has "~") */
    public const FAMILY = '~staff';

    public function manifest(): JsonResponse
    {
        $name = __('beauty::pwa.staff_name');

        return response()->json([
            'id' => self::SCOPE,
            'name' => $name,
            'short_name' => mb_substr(__('beauty::pwa.staff_short'), 0, 12),
            'description' => __('beauty::pwa.staff_description'),
            'start_url' => self::SCOPE.'?src=pwa',
            'scope' => self::SCOPE,
            'display' => 'standalone',
            'orientation' => 'portrait',
            'background_color' => 'white',
            'theme_color' => $this->accent(),
            'icons' => [
                ['src' => self::SCOPE.'/icon.svg', 'sizes' => 'any', 'type' => 'image/svg+xml', 'purpose' => 'any'],
                ['src' => self::SCOPE.'/icon.svg?maskable=1', 'sizes' => 'any', 'type' => 'image/svg+xml', 'purpose' => 'maskable'],
            ],
        ], 200, ['Content-Type' => 'application/manifest+json', 'Cache-Control' => 'private, max-age=3600']);
    }

    /** a calendar-check mark on the salon's colour - no upload needed */
    public function icon(Request $request): Response
    {
        $radius = $request->query('maskable') === '1' ? 0 : 96;
        $svg = '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 512 512">'
            .'<rect width="512" height="512" rx="'.$radius.'" fill="'.$this->accent().'"/>'
            .'<g fill="none" stroke="white" stroke-width="28" stroke-linecap="round" stroke-linejoin="round">'
            .'<rect x="136" y="152" width="240" height="224" rx="28"/><path d="M136 216h240M200 120v64M312 120v64M208 300l36 36 64-72"/></g></svg>';

        return response($svg, 200, ['Content-Type' => 'image/svg+xml', 'Cache-Control' => 'private, max-age=86400', 'X-Content-Type-Options' => 'nosniff']);
    }

    /** the worker, served under the app's path; its scope is widened to /beauty/my-day (no trailing slash) by header */
    public function worker(): Response
    {
        $js = (string) file_get_contents(dirname(__DIR__, 3).'/Resources/pwa/worker.js');
        $js = str_replace(['__VERSION__', '__OFFLINE__', '__FAMILY__'], [PwaController::VERSION.'-'.self::FAMILY, self::SCOPE.'/offline', self::FAMILY], $js);

        return response($js, 200, [
            'Content-Type' => 'application/javascript; charset=utf-8',
            'Cache-Control' => 'no-cache',
            'Service-Worker-Allowed' => self::SCOPE,
        ]);
    }

    /** the only page the worker keeps - nothing personal on it */
    public function offline(): View
    {
        return view('beauty::digital.staff-offline');
    }

    private function accent(): string
    {
        $accent = (string) Brand::query()->where('active', true)->orderBy('id')->value('accent');

        return preg_match('/^#[0-9a-fA-F]{6}$/', $accent) === 1 ? strtolower($accent) : '#be185d';
    }
}
