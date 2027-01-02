<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Core\Services\LiveStamp;
use App\Core\Services\SyncNudge;
use App\Core\Support\CompanyContext;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * ⭐ লেখার পরে ফোনকে ডাক — রিয়েল-টাইম সিঙ্ক, মালিক, ১০ অক্টোবর ২০২৬ ([[SyncNudge]])।
 *
 * ⓘ কেন মডেলের ঘটনা নয়, অনুরোধ: খাতা, মজুদ আর অনেক সারি query builder দিয়ে লেখা হয়, মডেলের ঘটনা
 * সেগুলো দেখে না। ⭐ যে অনুরোধ কিছু লিখল (GET নয়) আর সফল হল, তার কোম্পানিতে কিছু বদলেছে — এটুকুই
 * নিশ্চিত, আর এটুকুই লাগে।
 *
 * ⓘ ব্যর্থ (৪০০+) অনুরোধে কিছু লেখা হয়নি, তাই ডাক নয়। কোম্পানির প্রসঙ্গ না থাকলে (লগইন, পাসওয়ার্ড) নয়।
 */
final class NudgePhonesAfterWrite
{
    /**
     * ⛔ POST, কিন্তু কিছু লেখে না — হিসাবের নমুনা, জমার আগের সারাংশ, "আছি", ক্রেতার পর্দা, মাপ।
     *
     * ২ জানুয়ারি ২০২৭, live: কাউন্টারে পণ্য তুললেই ক্রেতার পর্দার ডাক, রসিদে অঙ্ক লিখলেই নমুনা-হিসাব, আর মিনিটে একবার "আছি" —
     * প্রতিটা "নতুন তথ্য" বলে গোনা হত, তাই কাজ করলেই দশ সেকেন্ডে সবার খোলা পাতা নতুন হত (আর ফোনও জাগত)।
     * ⓘ রুটের নামের শেষাংশ ধরে — কোর কোনো মডিউলের নাম জানে না; নতুন নমুনা-রুট একই নামে রাখলে নিজে থেকেই বাদ।
     */
    public const WRITES_NOTHING = [
        'idle.alive',
        '*.simulate',
        '*.overview',
        '*.overview_new',
        '*.preview',
        '*.bulk_preview',
        '*.timing',
        '*.display.push',
        '*.typing',
        '*.seller_check',
    ];

    public function __construct(
        private readonly SyncNudge $nudge,
        private readonly LiveStamp $stamps,
    ) {}

    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);

        if (! in_array($request->getMethod(), ['GET', 'HEAD', 'OPTIONS'], true)
            && $response->getStatusCode() < 400
            && ! $request->routeIs(...self::WRITES_NOTHING)
            && ($company = CompanyContext::id()) !== null) {
            // ⓘ ওয়েবের খোলা পাতার জন্য সময়-চিহ্ন ([[LiveStamp]]), তারপর ফোনের নীরব ডাক
            $this->stamps->bump($company);
            $this->nudge->touch($company);
        }

        return $response;
    }
}
