<?php

declare(strict_types=1);

namespace App\Modules\Commerce\Http\Controllers\Api;

use App\Core\Module\ModuleRegistry;
use App\Core\Services\MenuSwitches;
use App\Core\Services\SettingsService;
use App\Core\Support\CompanyContext;
use App\Http\Controllers\Controller;
use App\Modules\Commerce\Models\MarketplaceLink;
use App\Modules\Commerce\Services\Marketplaces;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/**
 * ⭐ D6ঘ (28 Dec 2026) — Shopify/WooCommerce-এর "নতুন অর্ডার" webhook।
 * ⓘ প্রমাণ দুটো: ঠিকানার গোপন অংশ (জোড়া চেনা) আর দেহের HMAC সই (জোড়ার গোপন চাবিতে) — একটাও না মিললে 404/401, কিছুই বসে না।
 * ⓘ চেনা অর্ডার না হলেও 200 — নইলে ওরা বারবার পাঠায়; ফেরানো অর্ডার কর্মীর পাতায় "কেন"-সহ।
 */
final class MarketplaceHookController extends Controller
{
    public function __invoke(Request $request, string $token): Response
    {
        $link = MarketplaceLink::acrossAllCompanies()->where('hook_token', $token)->whereIn('kind', ['shopify', 'woocommerce'])->first();
        abort_if($link === null || ! hash_equals($link->hook_token, $token), 404);

        CompanyContext::set((int) $link->company_id);
        $module = app(ModuleRegistry::class)->get('commerce');
        abort_if($module === null || ! app(MenuSwitches::class)->moduleIsOn(app(SettingsService::class), $module), 404);

        $markets = app(Marketplaces::class);
        $header = $link->kind === 'shopify' ? 'X-Shopify-Hmac-Sha256' : 'X-WC-Webhook-Signature';
        abort_unless($markets->verifyHook($link, $request->getContent(), $request->header($header)), 401);

        $parsed = $link->is_active ? $markets->parseHook($link, (array) $request->json()->all()) : null;

        if ($parsed !== null) {
            [$id, $lines, $ship] = $parsed;
            $markets->import($link->loadMissing('storefront'), $id, $lines, $ship);
        }

        return response('OK', 200);
    }
}
