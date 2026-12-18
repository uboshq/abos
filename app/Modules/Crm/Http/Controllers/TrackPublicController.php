<?php

declare(strict_types=1);

namespace App\Modules\Crm\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Crm\Services\SiteTracker;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/**
 * ⭐ CRM তৃতীয় ফাঁক ১৮ — ওয়েবসাইটের পাতা-দেখার দরজা ([[SiteTracker]])।
 *
 * ⓘ স্ক্রিপ্ট `sendBeacon`-এ text/plain JSON পাঠায় (preflight নেই), তাই দেহ নিজে পড়া। Origin না থাকলে Referer-এর origin।
 * ⛔ উত্তর সবসময় ২০৪ — রাখা হল কি না, টোকেন ঠিক কি না, কিছুই বলা হয় না।
 */
final class TrackPublicController extends Controller
{
    public function __construct(private readonly SiteTracker $tracker) {}

    public function beat(Request $request, string $token): Response
    {
        $this->tracker->beat($token, $this->origin($request), $this->body($request));

        return response()->noContent();
    }

    public function forget(Request $request, string $token): Response
    {
        $this->tracker->forget($token, $this->origin($request), $this->body($request)['key'] ?? null);

        return response()->noContent();
    }

    /** @return array<string, mixed> */
    private function body(Request $request): array
    {
        $raw = $request->getContent();
        $data = strlen($raw) <= 4096 ? json_decode($raw, true) : null;

        return is_array($data) ? $data : [];
    }

    private function origin(Request $request): ?string
    {
        $origin = $request->headers->get('Origin');
        if (is_string($origin) && $origin !== '' && $origin !== 'null') {
            return $origin;
        }
        $parts = parse_url((string) $request->headers->get('Referer', ''));

        return is_array($parts) && isset($parts['scheme'], $parts['host'])
            ? $parts['scheme'].'://'.$parts['host'].(isset($parts['port']) ? ':'.$parts['port'] : '') : null;
    }
}
