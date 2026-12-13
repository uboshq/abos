<?php

declare(strict_types=1);

namespace App\Http\Controllers\Platform;

use App\Core\Platform\Models\PlatformRequest;
use App\Core\Platform\PlatformDesk;
use App\Core\Platform\PlatformLimits;
use App\Core\Services\MenuBuilder;
use App\Core\Services\PermissionSyncer;
use App\Core\Support\CompanyContext;
use App\Http\Controllers\Controller;
use App\Models\Company;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * ⭐ আমার সাবস্ক্রিপশন — গ্রাহক কোম্পানির অ্যাডমিন নিজের প্ল্যান, অবস্থা, ট্রায়ালের শেষ দিন আর সীমার ব্যবহার দেখেন (কেবল দেখা)।
 * ⓘ দরজা `can:system_admin.settings.manage` (রুটে); প্ল্যাটফর্ম বন্ধ ইনস্টলে ৪০৪ ([[\App\Http\Middleware\PlatformIsOn]])।
 * ⛔ কেবল চলতি কোম্পানি — অন্য কোম্পানির নম্বর নেওয়ার কোনো ঘরই নেই।
 */
final class PlatformSubscriptionController extends Controller
{
    public function show(Request $request, PlatformLimits $limits, MenuBuilder $menu): View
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
            'asked' => PlatformRequest::query()->where('company_id', $company->id)->where('source', 'raise')->where('status', 'pending')->first(),
        ]);
    }

    /** ⭐ "সীমা বাড়ান / প্ল্যান বদলান" — প্ল্যাটফর্মের অপেক্ষার সারিতে যায় */
    public function raise(Request $request, PlatformDesk $desk): RedirectResponse
    {
        // ⛔ সাবস্ক্রিপশন বা প্ল্যান বদলের অনুরোধ কেবল ব্যবসার সুপার অ্যাডমিনের — অ্যাডমিন ব্যবসা চালান, চুক্তি নয় (মালিক, ১৪ ডিসেম্বর ২০২৬)
        abort_unless($request->user()->hasRole(PermissionSyncer::SUPER_ADMIN_ROLE), 403);

        $data = $request->validate(['note' => ['required', 'string', 'max:500']]);
        $company = Company::query()->findOrFail((int) CompanyContext::id());

        $desk->askToRaise($company, $request->user(), $data['note']);

        return redirect()->route('platform.subscription')->with('saved', __('platform.raise_sent'));
    }
}
