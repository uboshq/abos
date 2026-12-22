<?php

declare(strict_types=1);

namespace App\Modules\Commerce\Http\Middleware;

use App\Core\Licence\LicensedModules;
use App\Core\Module\ModuleRegistry;
use App\Core\Services\MenuSwitches;
use App\Core\Services\SettingsService;
use App\Core\Support\CompanyContext;
use App\Http\Middleware\RefuseSwitchedOffScreens;
use App\Modules\Commerce\Models\OnlineOrder;
use App\Modules\Commerce\Models\Storefront;
use App\Modules\Commerce\Support\StorefrontStatus;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * খোলা দোকানের দরজা — লগইন ছাড়া ক্রেতার পাতা (D2-২, 18 Dec 2026)।
 *
 * ⓘ ক্রেতার কোনো কোম্পানি নেই, তাই কোম্পানি আসে ঠিকানা থেকে: দোকানের `public_id` (`{shop}`) বা পেমেন্ট লিংকের গোপন অংশ
 *    (`{token}`)। খোঁজা সব কোম্পানির মধ্যে ([[BelongsToCompany::acrossAllCompanies()]]), তারপর প্রসঙ্গ বসে — এরপরের প্রতিটা
 *    কোয়েরি ঐ কোম্পানির দেয়ালের ভিতরে।
 * ⛔ দরজা বন্ধ (404, কোনো কারণ বলা হয় না — অন্য কোম্পানির দোকান আছে কি না বোঝা যায় না):
 *    দোকান খোলা নয় · কোম্পানি বন্ধ · কোম্পানিতে কমার্স মডিউল বন্ধ (মালিক, ১৭ ডিসেম্বর ২০২৬: ম্যানেজিওতে বন্ধ)।
 */
final class OpensTheShopDoor
{
    /**
     * ⭐ গ্যাপ ৩৮ — "কেবল নিজের ক্রেতা" দোকানেও লগইন ছাড়া খোলে: লগইনের তিন পাতা আর মনে-করানো বন্ধের লিংক।
     * ⓘ পেমেন্ট লিংক ({token}, অর্ডার মিলেছে) নিজেই ক্রেতার চাবি — তাই সেটাও খোলে।
     */
    public const OPEN_TO_GUESTS = ['commerce.account.login', 'commerce.account.code', 'commerce.account.enter', 'commerce.cart.stop'];

    public function __construct(
        private readonly ModuleRegistry $modules,
        private readonly MenuSwitches $switches,
        private readonly SettingsService $settings,
    ) {}

    public function handle(Request $request, Closure $next): Response
    {
        $order = null;
        $token = $request->route('token');

        // ⛔ {token} মানে পেমেন্ট লিংক কেবল /pay/… ঠিকানায় (দোকান নেই); দোকানের ঠিকানার {token} — ফিড, শেয়ার করা পছন্দের তালিকা,
        //    কার্ট-মনে-করানো বন্ধ — নিজের নিজের গোপন অংশ, যা নিয়ন্ত্রক নিজে মেলায় (আগে এগুলো অর্ডারে খুঁজে 404 দিত)
        if (is_string($token) && $request->route('shop') === null) {
            abort_unless(preg_match('/^[A-Za-z0-9]{40}$/', $token) === 1, 404);
            $order = OnlineOrder::acrossAllCompanies()->where('pay_token', $token)->first();
            abort_if($order === null, 404);
            $shop = Storefront::acrossAllCompanies()->whereKey($order->storefront_id)->first();
        } else {
            $id = $request->route('shop');
            abort_unless(is_string($id) && preg_match('/^[0-9a-f-]{36}$/i', $id) === 1, 404);
            $shop = Storefront::acrossAllCompanies()->where('public_id', $id)->first();
        }

        abort_if($shop === null || $shop->status !== StorefrontStatus::LIVE, 404);
        // ⛔ প্ল্যাটফর্মে স্থগিত বা বন্ধ কোম্পানিও (web গোষ্ঠীর পাহারার একই প্রশ্ন) — হেডলেস API-র পথে সেই পাহারা বসে না, তাই এখানেই
        abort_unless(RefuseSwitchedOffScreens::companyIsOpen((int) $shop->company_id), 404);

        CompanyContext::set((int) $shop->company_id, (int) $shop->branch_id);
        // ⭐ the shop speaks its own language (default_locale) to everyone — buyer, guest, or staff looking at it. Before, the page took
        //    the viewer's locale (staff bn, guest app default en): an English shop showed Bengali product names to its own staff and a
        //    Bengali shop spoke English to guests. The phone app, feeds and order texts already follow default_locale ([[OrderTexts]]).
        app()->setLocale($shop->default_locale === 'en' ? 'en' : 'bn');

        $module = $this->modules->get('commerce');
        abort_if($module === null || ! $this->switches->moduleIsOn($this->settings, $module), 404);
        // ⛔ লাইসেন্সে কমার্স না থাকলে দোকানও নয় (মেনুর একই উত্তর, [[LicensedModules]])
        abort_unless(app(LicensedModules::class)->covers('commerce'), 404);

        $request->attributes->set('commerce_shop', $shop);
        $request->attributes->set('commerce_order', $order);

        // ⭐ গ্যাপ ৩৮ — কেবল নিজের ক্রেতার দোকান (Shopify Plus B2B, Magento "catalog access"): দাম, তালিকা, ফিড কিছুই অতিথিকে নয়;
        //    ⓘ কোড যায় কেবল দোকানের চেনা ফোনে ([[WebBuyers::known()]]) — তাই নতুন কেউ নিজে ঢুকতে পারেন না।
        //    ⓘ ওয়েব পথ (নাম commerce.…) লগইনে যায়; হেডলেস API-তে ক্রেতার লগইন নেই, তাই রিভিউয়ে (abos-64) সেটা পুরোই বন্ধ —
        //    চাবি ব্রাউজারের ফ্রন্টএন্ডে বসানো থাকলেও তালিকা আর দাম বাইরে নয়; 404, কারণ বলা হয় না (দরজার বাকি নিয়মের মতো)
        $name = (string) $request->route()?->getName();
        abort_if((bool) $shop->buyers_only && str_starts_with($name, 'api.commerce.storefront.'), 404);
        if ((bool) $shop->buyers_only && $order === null && str_starts_with($name, 'commerce.') && ! in_array($name, self::OPEN_TO_GUESTS, true)
            && app(\App\Modules\Commerce\Services\BuyerLogins::class)->current($request, $shop) === null) {
            if (! $request->isMethod('GET')) {
                abort(403);
            }

            $response = redirect()->route('commerce.account.login', $shop->public_id);
            $response->headers->set('X-Robots-Tag', 'noindex, nofollow');

            return $response;
        }

        $response = $next($request);

        // ⓘ খোলা দোকানের পাতা সার্চে না চাইলে (দোকানের সুইচ) — পেমেন্ট লিংক কখনোই সার্চে নয়
        if ($shop->noindex || $order !== null) {
            $response->headers->set('X-Robots-Tag', 'noindex, nofollow');
        }

        return $response;
    }
}
