<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Core\Platform\PlatformRole;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * ⭐ ভাড়ার ইনস্টলে (প্ল্যাটফর্ম চালু) এই পাতাগুলো গোটা ব্যবস্থার — রূপ, ব্যাকআপ, কোম্পানি আর মডিউল-কেনা।
 * কোম্পানির সুপার অ্যাডমিনের হাতে থাকলে এক কোম্পানি সবার রূপ বা সবার ব্যাকআপ বদলাতে পারত (১৬ ডিসেম্বর ২০২৬)।
 * ⓘ Adi-র মতো নিজের ইনস্টলে (প্ল্যাটফর্ম বন্ধ) কিছুই বদলায় না।
 */
final class PlatformOwnsThisPage
{
    public const ROUTES = [
        'system_admin.look.*',
        'backup.*',
        'system_admin.company.*',
        'system_admin.module.companies*',
        'system_admin.module.packages*',
    ];

    /**
     * ⭐ নিজের কোম্পানির প্রোফাইল — প্ল্যাটফর্ম চালু থাকলেও কোম্পানির নিজের মানুষ নিজের নাম, লোগো, ঠিকানা বদলান (মালিক, ১৭ ডিসেম্বর ২০২৬;
     *   Zoho/Odoo-র "Organisation profile")। ⛔ কেবল নিজের কোম্পানি — [[CompanyController::mustBeYourCompany()]]; খোলা, চালু/বন্ধ, শাখা প্ল্যাটফর্মেই।
     */
    public const OWN_COMPANY_ROUTES = [
        'system_admin.company.profile',
        'system_admin.company.edit',
        'system_admin.company.update',
        // ⓘ টপ বারে নামের ফন্ট আর রং — নিজের প্রোফাইলেরই ঘর; তালিকায় না থাকায় Managio-তে সেভ 403 দিত (MRG, ২০ ডিসেম্বর ২০২৬)
        'system_admin.company.bar_name',
        // ⭐ গ্রাহক নিজে কোম্পানি খোলেন, তাঁর প্যাকেজে গোনা (মালিক, ২০ ডিসেম্বর ২০২৬, 4fce8bae6; CO-র হ্যাঁ ২৩ ডিসেম্বর) — দরজা এখানে খোলা,
        //   ⛔ কড়া শর্ত নিয়ন্ত্রকে: [[CompanyController::opensOnItsPackage()]] (প্ল্যাটফর্ম চালু, সীমা খাটে, চলতি কোম্পানির super_admin)
        'system_admin.company.create',
        'system_admin.company.store',
    ];

    public function handle(Request $request, Closure $next): Response
    {
        if (PlatformRole::enabled()
            && $request->routeIs(...self::ROUTES)
            && ! $request->routeIs(...self::OWN_COMPANY_ROUTES)
            && PlatformRole::of($request->user()) === null) {
            abort(403, __('platform.moved_to_platform'));
        }

        return $next($request);
    }
}
