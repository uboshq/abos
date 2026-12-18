<?php

declare(strict_types=1);

namespace App\Modules\Beauty\Http\Middleware;

use App\Core\Licence\LicensedModules;
use App\Core\Module\ModuleRegistry;
use App\Core\Services\MenuSwitches;
use App\Core\Services\SettingsService;
use App\Core\Support\CompanyContext;
use App\Http\Middleware\RefuseSwitchedOffScreens;
use App\Modules\Beauty\Models\Brand;
use App\Modules\Beauty\Services\Digital\BookNowLinks;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Beauty digital (D1) — the door of a brand's public booking pages (/book/{brand}). The brand's booking slug (unique on the
 * platform) picks the company; the brand must be active, the company open, Beauty switched on and licensed — otherwise 404,
 * without saying why (the same answer as Commerce's [[OpensTheShopDoor]]).
 */
final class OpensTheBrandDoor
{
    public const SLUG = '/^[a-z0-9][a-z0-9-]{1,78}[a-z0-9]$/';

    public function __construct(
        private readonly ModuleRegistry $modules,
        private readonly MenuSwitches $switches,
        private readonly SettingsService $settings,
    ) {}

    public function handle(Request $request, Closure $next): Response
    {
        $slug = $request->route('brand');
        abort_unless(is_string($slug) && preg_match(self::SLUG, $slug) === 1, 404);

        $brand = Brand::acrossAllCompanies()->where('booking_slug', $slug)->first();
        abort_if($brand === null || ! (bool) $brand->active, 404);
        abort_unless(RefuseSwitchedOffScreens::companyIsOpen((int) $brand->company_id), 404);

        CompanyContext::set((int) $brand->company_id);
        $module = $this->modules->get('beauty');
        abort_if($module === null || ! $this->switches->moduleIsOn($this->settings, $module), 404);
        abort_unless(app(LicensedModules::class)->covers('beauty'), 404);

        $request->attributes->set('beauty_brand', $brand);

        // D6 - the channel the visitor came from (?src=: Facebook, Instagram, Google, the website widget ...)
        app(BookNowLinks::class)->remember($request);

        return $next($request);
    }
}
