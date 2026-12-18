<?php

declare(strict_types=1);

namespace App\Modules\Crm\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Crm\Services\CampaignTracking;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Response;

/**
 * মেইল-প্রচারণার খোলার ছবি আর লিংকের ঘুরপথ ([[CampaignTracking]])।
 *
 * ⛔ লগইন নেই — মেইলের নিজের ৪০ অক্ষরের চাবিই চাবি। কেবল গোনা হয়, আর কিছু দেখানো বা বদলানো হয় না।
 * ⓘ ছবি সবসময় ফেরে (চাবি না মিললেও) — মেইলে ভাঙা ছবি দেখায় না, আর কোন চাবি আছে তাও জানা যায় না।
 * ⓘ ঘুরপথ কেবল প্রচারণার নিজের লেখার লিংকে; চাবি বা নম্বর না মিললে ৪০৪ (open redirect নয়)।
 * ⓘ CRM বন্ধ হলেও গ্রাহকের ক্লিক করা লিংক ভাঙে না — আগে পাঠানো মেইল তো গ্রাহকের কাছে রয়ে গেছে।
 */
final class CampaignTrackController extends Controller
{
    /** ১×১ স্বচ্ছ GIF */
    private const GIF = 'R0lGODlhAQABAIAAAAAAAP///yH5BAEAAAAALAAAAAABAAEAAAIBRAA7';

    public function __construct(private readonly CampaignTracking $tracking) {}

    public function open(string $token): Response
    {
        $this->tracking->opened($token);

        return response((string) base64_decode(self::GIF), 200, [
            'Content-Type' => 'image/gif',
            'Cache-Control' => 'no-store, no-cache, must-revalidate, max-age=0',
            'X-Robots-Tag' => 'noindex',
        ]);
    }

    public function click(string $token, int $n): RedirectResponse
    {
        $url = $this->tracking->clicked($token, $n);
        abort_if($url === null, 404);

        return redirect()->away($url);
    }
}
