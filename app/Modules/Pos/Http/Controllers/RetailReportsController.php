<?php

declare(strict_types=1);

namespace App\Modules\Pos\Http\Controllers;

use App\Core\Services\MenuBuilder;
use App\Core\Services\Ownership;
use App\Core\Support\CompanyContext;
use App\Core\Support\PhoneInput;
use App\Modules\Pos\Reports\RetailReportCatalogue;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * ⭐ রিটেইল রিপোর্ট — মালিক, ১২ ডিসেম্বর ২০২৬ (নমুনা ২, পর্দা ৫)। দোকানের সব রিপোর্ট ১২ ভাগে এক পাতায় ([[RetailReportCatalogue]])।
 * ⓘ কিছু লেখে না। "আসছে" সারি কেবল মালিক দেখেন — অন্যদের কাছে যা খোলে কেবল সেটাই (রিপোর্ট সেন্টারের নীতি)।
 * ⓘ খোঁজা সার্ভারে (`?q=`) — JS লাগে না, বুকমার্ক হয়।
 */
final class RetailReportsController
{
    public function __invoke(Request $request, MenuBuilder $menu, Ownership $ownership): View
    {
        $user = $request->user();
        $built = $menu->forUser($user);
        $search = mb_substr(trim(PhoneInput::text($request, 'q', '')), 0, 60);
        $owner = $user !== null && CompanyContext::id() !== null && $ownership->isOwnerIn($user, (int) CompanyContext::id());
        $groups = RetailReportCatalogue::forMenu($built, $owner, $search);

        return view('pos::reports', [
            'menu' => $built,
            'groups' => $groups,
            'search' => $search,
            'count' => array_sum(array_map(fn (array $g) => count($g['items']), $groups)),
        ]);
    }
}
