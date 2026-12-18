<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * ⭐ api-র অতিথির দরজায় ওয়েবের একই পাহারা (১৯ ডিসেম্বর ২০২৬, CO-র রিভিউ)।
 *
 * ⛔ [[RefuseSwitchedOffScreens]] কেবল ওয়েব গোষ্ঠীতে চলে, তাই `api.php`-র যে রুট নিজের গোষ্ঠীতে `picks_its_company` বলত
 *   (CRM-এর ফর্ম আর চ্যাট, দোকানের হেডলেস JSON, ওয়েবহুক, কোম্পানির চাবির API) তার কথাটা কেউ পড়ত না — প্ল্যাটফর্মে স্থগিত
 *   বা বন্ধ কোম্পানির দরজা খোলা থাকত। ⓘ এখানে কেবল সেই চিহ্ন-দেওয়া রুটে একই [[RefuseSwitchedOffScreens::openGuestDoor()]];
 *   বাকি api রুটে (ফোনের লগইন-করা দরজা) কিছুই বদলায় না — সেখানে মডিউলের সুইচ [[RefuseModulesOffOnThePhone]]-এর কাজ।
 *
 * ⓘ ওয়েবের মতো "প্রসঙ্গ খালি" শর্ত নেই: api-তে [[ResolveCompanyContext]] গোষ্ঠীতে বসে না, অতিথির প্রসঙ্গ কোম্পানি চেনার
 *   আগে খালিই; আর পাহারা কেবল `CompanyContext::set()`-এ জাগে।
 * ⛔ প্রতিটা api অতিথি রুটে চিহ্ন আছে কিনা — [[EveryGuestApiDoorIsGuardedTest]]।
 */
final class GuardsGuestApiRoutes
{
    public function __construct(private readonly RefuseSwitchedOffScreens $screens) {}

    public function handle(Request $request, Closure $next): Response
    {
        if ($request->route()?->getAction(RefuseSwitchedOffScreens::PICKS_ITS_COMPANY) !== true) {
            return $next($request);
        }

        return $this->screens->openGuestDoor($request, $next);
    }
}
