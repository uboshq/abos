<?php

declare(strict_types=1);

namespace App\Modules\Commerce\Http\Middleware;

use App\Modules\Commerce\Models\Storefront;
use App\Modules\Commerce\Services\BuyerLogins;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * ⭐ দোকানের লগইন করা ক্রেতার দরজা — নিজের পাতা, ঠিকানা, কার্ট, রিভিউ, প্রশ্ন, সাবস্ক্রিপশন (১৯ ডিসেম্বর ২০২৬, CO-র কাজ "ক-৩")।
 *
 * ⓘ আগে প্রতিটা পদ্ধতি নিজে `mustBeIn()` ডাকত, আর রুট-পরীক্ষার কাছে আঠারোটা পথই "সবার জন্য খোলা" দেখাত, তাই আঠারোটা
 *   ছাড়ের সারি। এখন পাহারা রুটে: [[OpensTheShopDoor]] দোকান চেনার পরে এই দরজা সেশনের ক্রেতা দেখে ([[BuyerLogins::current()]] —
 *   গ্রাহক বন্ধ, অন্য শাখায় সরা বা প্রতিষ্ঠানের বন্ধ লোক হলে আর লগইন নেই)। না থাকলে 403; নিজের পাতা আর লগআউটে (`:login`)
 *   লগইনের পাতায় পাঠানো, আগের মতোই। ⓘ পদ্ধতির ভেতরের পরীক্ষা থাকছে — দুই স্তর।
 * ⛔ প্রমাণ: [[ABuyerDoorShutsEveryAccountPageWithoutTheBuyerTest]] (দরজার পেছনের প্রতিটা রুট)।
 */
final class RequiresTheShopsBuyer
{
    public function __construct(private readonly BuyerLogins $logins) {}

    public function handle(Request $request, Closure $next, string $otherwise = 'refuse'): Response
    {
        $shop = $request->attributes->get('commerce_shop');
        abort_unless($shop instanceof Storefront, 404);

        if ($this->logins->current($request, $shop) === null) {
            if ($otherwise === 'login') {
                return redirect()->route('commerce.account.login', $shop->public_id);
            }

            abort(403);
        }

        return $next($request);
    }
}
