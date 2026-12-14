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

    public function handle(Request $request, Closure $next): Response
    {
        if (PlatformRole::enabled()
            && $request->routeIs(...self::ROUTES)
            && PlatformRole::of($request->user()) === null) {
            abort(403, __('platform.moved_to_platform'));
        }

        return $next($request);
    }
}
