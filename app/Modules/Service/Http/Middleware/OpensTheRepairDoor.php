<?php

declare(strict_types=1);

namespace App\Modules\Service\Http\Middleware;

use App\Core\Services\SettingsService;
use App\Core\Support\CompanyContext;
use App\Http\Middleware\RefuseSwitchedOffScreens;
use App\Models\Company;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * ⭐ The repair shop's open pages (20 Dec 2026, excuses): online booking, the customer's own page, the public price list and the
 * waiting-room screen all start with the company's code in the address (/repair/…/{company}). One door asks the common questions
 * before any of them runs - the code's shape, a company with that code, the company open (not suspended or closed) and Service on
 * - and answers 404 to all of them alike, so nobody learns which companies exist. The company becomes the request's context.
 * ⓘ Each page then asks its own switch (booking, portal, public prices, the kiosk key) as before.
 */
final class OpensTheRepairDoor
{
    public function handle(Request $request, Closure $next): Response
    {
        $code = $request->route('company');
        abort_unless(is_string($code) && preg_match('/^[a-z0-9_-]{2,30}$/', $code) === 1, 404);

        $company = Company::query()->whereRaw('LOWER(code) = ?', [$code])->first();
        abort_if($company === null || ! RefuseSwitchedOffScreens::companyIsOpen((int) $company->id), 404);

        CompanyContext::set((int) $company->id, $company->defaultBranch()?->id);
        abort_unless((bool) app(SettingsService::class)->get('service.enabled', false), 404);

        return $next($request);
    }
}
