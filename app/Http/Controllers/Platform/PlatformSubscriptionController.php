<?php

declare(strict_types=1);

namespace App\Http\Controllers\Platform;

use App\Core\Platform\PlatformLimits;
use App\Core\Services\MenuBuilder;
use App\Core\Support\CompanyContext;
use App\Http\Controllers\Controller;
use App\Models\Company;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * ⭐ আমার সাবস্ক্রিপশন — গ্রাহক কোম্পানির অ্যাডমিন নিজের প্ল্যান, অবস্থা, ট্রায়ালের শেষ দিন আর সীমার ব্যবহার দেখেন (কেবল দেখা)।
 * ⓘ দরজা `can:system_admin.settings.manage` (রুটে); প্ল্যাটফর্ম বন্ধ ইনস্টলে ৪০৪ ([[\App\Http\Middleware\PlatformIsOn]])।
 * ⛔ কেবল চলতি কোম্পানি — অন্য কোম্পানির নম্বর নেওয়ার কোনো ঘরই নেই।
 */
final class PlatformSubscriptionController extends Controller
{
    public function __invoke(Request $request, PlatformLimits $limits, MenuBuilder $menu): View
    {
        $company = Company::query()->with('platformPlan')->findOrFail((int) CompanyContext::id());

        $usage = [];
        foreach (PlatformLimits::KINDS as $kind) {
            $usage[$kind] = $limits->of($company, $kind);
        }

        return view('platform.subscription', [
            'menu' => $menu->forUser($request->user()),
            'company' => $company,
            'usage' => $usage,
            'near' => $limits->near($company),
        ]);
    }
}
