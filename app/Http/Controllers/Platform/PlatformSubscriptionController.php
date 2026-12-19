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

        $billing = app(\App\Core\Platform\Billing\PlatformBilling::class);

        return view('platform.subscription', [
            'menu' => $menu->forUser($request->user()),
            'company' => $company,
            'usage' => $usage,
            'near' => $limits->near($company),
            // ⭐ আমার প্যাকেজ (CO, মালিকের OK ২০ ডিসেম্বর ২০২৬) — পরের বিল কবে আর কত (বাড়তি মানুষ/শাখা সহ), সীমায় কী হয়
            'nextBill' => $billing->nextBillOn($company),
            'nextTotal' => $billing->preview($company, today())['total'],
            'limitMode' => $limits->mode($company),
            // ⓘ জায়গার হিসাব abos-64-এর ([[StorageUsage]], fe/storage-quota) — যেকোনো ক্রমে মেলাতে থাকলে তবেই
            'storage' => $this->storage($company),
            'asked' => PlatformRequest::query()->where('company_id', $company->id)->where('source', 'raise')->where('status', 'pending')->first(),
        ]);
    }

    /**
     * জায়গা — ব্যবহার / সীমা, বাইটে; ক্লাসটা না থাকলে (এখনো মেলানো হয়নি) সারিটাই নেই।
     *
     * @return array{used: int, max: int|null}|null
     */
    private function storage(Company $company): ?array
    {
        $class = 'App\\Core\\Platform\\StorageUsage';
        if (! class_exists($class) || ! method_exists($class, 'for')) {
            return null;
        }

        try {
            $row = (array) $class::for($company);
        } catch (\Throwable $e) {
            report($e);

            return null;
        }

        return ['used' => (int) ($row['used'] ?? 0), 'max' => isset($row['max']) ? (int) $row['max'] : null];
    }

    /** ⭐ "সীমা বাড়ান / প্ল্যান বদলান" — প্ল্যাটফর্মের অপেক্ষার সারিতে যায় */
    public function raise(Request $request, PlatformDesk $desk): RedirectResponse
    {
        // ⛔ সাবস্ক্রিপশন বা প্ল্যান বদলের অনুরোধ কেবল ব্যবসার সুপার অ্যাডমিনের — অ্যাডমিন ব্যবসা চালান, চুক্তি নয় (মালিক, ১৪ ডিসেম্বর ২০২৬)
        abort_unless($request->user()->hasRole(PermissionSyncer::SUPER_ADMIN_ROLE), 403);

        // ⓘ "প্যাকেজ বাড়ান" এক চাপেই যায় — কথা লেখা ঐচ্ছিক (CO, মালিকের OK ২০ ডিসেম্বর ২০২৬)
        $data = $request->validate(['note' => ['nullable', 'string', 'max:500']]);
        $company = Company::query()->findOrFail((int) CompanyContext::id());
        $note = trim((string) ($data['note'] ?? '')) !== '' ? (string) $data['note'] : __('platform.raise_default_note');

        $asked = $desk->askToRaise($company, $request->user(), $note);
        // ⭐ প্ল্যাটফর্মের খাতায়ও — কাজের খাতা আর কোম্পানির পাতায় দেখা যায়
        if ($asked->wasRecentlyCreated) {
            \App\Core\Platform\Models\PlatformEvent::write($request->user(), (int) $company->id, 'package_raise', 'request', null, mb_substr($note, 0, 191));
        }

        // ⓘ যে পাতা থেকে চাওয়া (আমার প্যাকেজ বা সাবস্ক্রিপশন) সেখানেই ফেরা
        return back()->with('saved', __('platform.raise_sent'));
    }
}
