<?php

declare(strict_types=1);

namespace App\Modules\Commerce\Http\Controllers;

use App\Core\Support\CompanyContext;
use App\Http\Controllers\Controller;
use App\Modules\Commerce\Models\Storefront;
use App\Modules\Commerce\Models\StorefrontDomain;
use App\Modules\Commerce\Support\ShopRobots;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/**
 * ⭐ গ্যাপ ২৫ — দোকানের robots.txt, লগইন ছাড়া। দোকান চেনা দোকানের নিজের ঠিকানা (host) দিয়ে, না মিললে `{shop}` (public_id) দিয়ে।
 *
 * ⓘ দোকানের দরজার ([[OpensTheShopDoor]]) বাইরে: খসড়া বা বন্ধ দোকানেও উত্তর চাই — "Disallow: /"।
 * ⛔ কোম্পানি বসে `picks_its_company`-এর পাহারায় — স্থগিত/বন্ধ কোম্পানির দোকান 404 ([[CompanyContext::set()]])।
 */
final class ShopRobotsController extends Controller
{
    public function show(Request $request, string $shop): Response
    {
        $domain = StorefrontDomain::query()->withoutGlobalScopes()->where('host', strtolower($request->getHost()))->first();
        $store = $domain !== null
            ? Storefront::acrossAllCompanies()->whereKey($domain->storefront_id)->first()
            : (preg_match('/^[0-9a-f-]{36}$/i', $shop) === 1 ? Storefront::acrossAllCompanies()->where('public_id', $shop)->first() : null);
        abort_if($store === null, 404);

        CompanyContext::set((int) $store->company_id, (int) $store->branch_id);

        $text = ShopRobots::text($store, route('commerce.storefront.sitemap', $store->public_id));

        return response($text, 200, ['Content-Type' => 'text/plain; charset=UTF-8', 'Cache-Control' => 'public, max-age=3600', 'X-Content-Type-Options' => 'nosniff']);
    }
}
