<?php

declare(strict_types=1);

namespace App\Modules\Commerce\Http\Controllers\Api;

use App\Core\Events\CourierSpoke;
use App\Core\Module\ModuleRegistry;
use App\Core\Services\MenuSwitches;
use App\Core\Services\SettingsService;
use App\Core\Support\CompanyContext;
use App\Http\Controllers\Controller;
use App\Modules\Commerce\Models\CourierAccount;
use App\Modules\Commerce\Models\ShopCourierKey;
use App\Modules\Commerce\Services\Shipments;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/**
 * কুরিয়ারের খবর (webhook) — D4 (20 Dec 2026)।
 *
 * ⓘ `api`-র দরজায় (CSRF আর সেশন নেই)। কোম্পানি আসে ঠিকানার গোপন `hook_token` থেকে, সব কোম্পানি খুঁজে, তারপর প্রসঙ্গ বসে।
 * ⛔ খবরের ধাপ বিশ্বাস নয়: চালক সই/টোকেন মেলায় ([[Courier::hookConsignment()]]), তারপর [[Shipments::heard()]] কুরিয়ারের
 *    সার্ভারে আবার জিজ্ঞেস করে। অচেনা পার্সেল নীরবে বাদ — উত্তর সবসময় একই, যাতে বাইরে থেকে নম্বর আন্দাজ করা না যায়।
 * ⓘ Pathao খবরের ঠিকানা যাচাই করতে উত্তরে হেডার `X-Pathao-Merchant-Webhook-Integration-Secret` চায়, ২০২ সহ — সেটাই ফেরে।
 */
final class CourierHookController extends Controller
{
    private const PATHAO_ECHO = 'f3992ecc-59da-4cbe-a049-a13da2018d51';

    public function __construct(private readonly Shipments $shipments) {}

    public function __invoke(Request $request, string $courier, string $token): Response
    {
        $account = CourierAccount::acrossAllCompanies()->where('courier', $courier)->where('hook_token', $token)->first();
        abort_if($account === null || ! hash_equals($account->hook_token, $token), 404);

        CompanyContext::set((int) $account->company_id);
        $module = app(ModuleRegistry::class)->get('commerce');
        abort_if($module === null || ! app(MenuSwitches::class)->moduleIsOn(app(SettingsService::class), $module), 404);

        $headers = array_map(fn ($v) => (string) ($v[0] ?? ''), array_change_key_case($request->headers->all(), CASE_LOWER));
        $driver = $this->shipments->driver($courier);
        $consignment = $driver->hookConsignment($account, $request->all(), $headers);

        // Gap 80: a shop with its own merchant account signs with its own secret
        if ($consignment === null) {
            foreach (ShopCourierKey::query()->where('courier_id', $account->id)->get() as $keys) {
                if (($consignment = $driver->hookConsignment($account->withKeys($keys), $request->all(), $headers)) !== null) {
                    break;
                }
            }
        }

        if ($consignment !== null && $account->is_active) {
            // ⓘ দোকানের পার্সেল না হলে অন্য মডিউলের (সাধারণ চালান) — যার, সে শোনে
            if ($this->shipments->heard($account, $consignment) === null) {
                event(CourierSpoke::about((int) $account->company_id, (int) $account->id, $consignment));
            }
        }

        $answer = response('OK', $courier === 'pathao' ? 202 : 200);

        return $courier === 'pathao' ? $answer->header('X-Pathao-Merchant-Webhook-Integration-Secret', self::PATHAO_ECHO) : $answer;
    }
}
