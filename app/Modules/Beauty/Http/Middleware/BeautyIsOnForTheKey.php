<?php

declare(strict_types=1);

namespace App\Modules\Beauty\Http\Middleware;

use App\Core\Licence\LicensedModules;
use App\Core\Module\ModuleRegistry;
use App\Core\Services\MenuSwitches;
use App\Core\Services\SettingsService;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Beauty digital D7 - after the company key door ([[\App\Http\Middleware\AuthenticatesCompanyKey]], scope 'beauty', which
 * set the company): Beauty must be switched on and licensed for that company, otherwise 404 (as if the API were not there).
 */
final class BeautyIsOnForTheKey
{
    public function __construct(
        private readonly ModuleRegistry $modules,
        private readonly MenuSwitches $switches,
        private readonly SettingsService $settings,
    ) {}

    public function handle(Request $request, Closure $next): Response
    {
        $module = $this->modules->get('beauty');

        if ($module === null || ! $this->switches->moduleIsOn($this->settings, $module) || ! app(LicensedModules::class)->covers('beauty')) {
            return response()->json(['message' => 'Not found.'], 404);
        }

        return $next($request);
    }
}
