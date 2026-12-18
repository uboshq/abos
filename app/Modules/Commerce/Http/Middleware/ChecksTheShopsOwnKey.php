<?php

declare(strict_types=1);

namespace App\Modules\Commerce\Http\Middleware;

use App\Modules\Commerce\Models\Storefront;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * ⭐ হেডলেস দোকানের চাবির দরজা (১৯ ডিসেম্বর ২০২৬, CO-র কাজ "ক-২") — আগে চাবি মেলাত নিয়ন্ত্রকের `open()`, তাই রুট-পরীক্ষার
 *   কাছে চারটা পথই "সবার জন্য খোলা"। এখন রুটে: [[OpensTheShopDoor]] দোকান চেনার পরে দোকানের নিজের চাবি।
 * ⛔ দোকানে চাবি না থাকলে API-ই নেই (404); থাকলে `X-Storefront-Key` বা Bearer-এর sha256 মিলতে হবে, নইলে 401।
 *   কেবল sha256 খাতায়, তুলনা hash_equals-এ। প্রমাণ: [[AShopKeyDoorShutsTheHeadlessShopWithoutItsKeyTest]]।
 */
final class ChecksTheShopsOwnKey
{
    public function handle(Request $request, Closure $next): Response
    {
        $shop = $request->attributes->get('commerce_shop');
        abort_unless($shop instanceof Storefront, 404);
        abort_if($shop->api_key_hash === null, 404);

        $key = (string) ($request->header('X-Storefront-Key') ?? $request->bearerToken() ?? '');
        abort_unless($key !== '' && hash_equals((string) $shop->api_key_hash, hash('sha256', $key)), 401);

        return $next($request);
    }
}
