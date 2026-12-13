<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Core\Platform\HostCompany;
use App\Core\Platform\PlatformRole;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * ⛔ প্ল্যাটফর্ম বন্ধ (`ABOS_PLATFORM` নেই) → প্রতিটা প্ল্যাটফর্ম-দরজা ৪০৪ — দরজাটা আছে কি না, সেটাও বলা হয় না (মালিক, ১৩ ডিসেম্বর ২০২৬)।
 */
final class PlatformIsOn
{
    public function handle(Request $request, Closure $next): Response
    {
        abort_unless(PlatformRole::enabled(), 404);
        // ⛔ এক দোকানের নিজের ঠিকানায় (mgc.ubosbd.com) প্ল্যাটফর্ম নেই — মালিক, ১৪ ডিসেম্বর ২০২৬ ([[HostCompany]])
        abort_if(HostCompany::for($request) !== null, 404);

        return $next($request);
    }
}
