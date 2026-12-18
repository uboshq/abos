<?php

declare(strict_types=1);

namespace App\Modules\Service\Http\Controllers;

use App\Core\Services\PartyMessages;
use App\Core\Services\SettingsService;
use App\Core\Services\SmsOutboxService;
use App\Core\Support\CompanyContext;
use App\Http\Controllers\Controller;
use App\Models\Company;
use App\Models\SmsOutbox;
use App\Modules\Service\Models\JobCard;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\View\View;

/**
 * ⭐ সার্ভিসের ফাঁক ৯৩ (১৯ ডিসেম্বর ২০২৬) — গ্রাহকের নিজের পাতা (RepairDesk customer portal): ফোনে এককালীন কোড দিয়ে ঢুকে
 *   সেই ফোনের সব কাজ — প্রতিটা থেকে অবস্থার পাতায় (সম্মতি, বিল, মতামত সেখানেই, [[TrackController]])। লগইন ছাড়া।
 * ⛔ পাহারা: সেটিং `service.portal.enabled` (ডিফল্ট বন্ধ) আর সার্ভিস চালু না হলে ৪০৪; কোড ৬ অঙ্ক, ১০ মিনিট, ক্যাশে কেবল hash,
 *   ফোনপ্রতি ঘণ্টায় ৫ চেষ্টা আর ৫টা কোড; ফোনে কাজ থাকুক না থাকুক একই উত্তর (কোন নম্বর গ্রাহক তা ফাঁস হয় না); ঢোকা থাকে ২ ঘণ্টা, এই কোম্পানিতেই।
 */
final class PortalController extends Controller
{
    private const TTL = 600;

    private const SESSION_TTL = 7200;

    public function form(string $company): View
    {
        $this->company($company);

        return view('service::portal.form', ['code' => $company, 'company' => Company::query()->find(CompanyContext::id()), 'sent' => null]);
    }

    public function send(Request $request, string $company, SmsOutboxService $sms): View
    {
        $this->company($company);
        $data = $request->validate(['phone' => ['required', 'string', 'max:20']]);
        $phone = PartyMessages::phone($data['phone']);
        // ⛔ রিভিউ (abos-64): ফোনপ্রতি ৬০ সেকেন্ডে একবার, ঘণ্টায় ৫বার — গ্রাহক থাকুক না থাকুক একই নিয়ম, একই উত্তর
        if ($phone !== null && $this->mayResend($phone) && $this->jobsOf($phone)->isNotEmpty() && $sms->hasPhone()) {
            $code = (string) random_int(100000, 999999);
            Cache::put($this->key($phone), ['hash' => hash('sha256', $code), 'expires' => now()->addSeconds(self::TTL)->timestamp], self::TTL);
            $sms->queue($phone, (string) __('service::sms.portal_code', [
                'company' => (string) Company::query()->find(CompanyContext::id())?->name(), 'code' => $code,
            ]), SmsOutbox::PARTY);
        }

        return view('service::portal.form', ['code' => $company, 'company' => Company::query()->find(CompanyContext::id()), 'sent' => $data['phone']]);
    }

    public function verify(Request $request, string $company): RedirectResponse
    {
        $this->company($company);
        $data = $request->validate(['phone' => ['required', 'string', 'max:20'], 'code' => ['required', 'digits:6']]);
        $phone = PartyMessages::phone($data['phone']);
        // ⛔ রিভিউ (abos-64): চেষ্টা গোনা ফোনের সাথে, তুলনার আগেই পরমাণু increment — একসাথে পাঠানো অনুরোধ বা নতুন কোড গোনা শূন্য করে না;
        //   ঘণ্টায় ৫ চেষ্টা, তারপর কোডও বাতিল; মেয়াদ প্রথম বসানোর সময় থেকেই ধরা ('expires'), ভুল চেষ্টায় বাড়ে না
        // ⛔ রিভিউ ২ (abos-64): ফাইল-ক্যাশে add/increment পরমাণু নয় — গোনা আর মেলানো ফোনের তালার ভেতরে (FileStore-ও তালা দেয়)
        $ok = $phone !== null && (bool) Cache::lock('svc-portal-lock:'.CompanyContext::id().':'.hash('sha256', $phone), 10)->block(5, function () use ($phone, $data): bool {
            $tries = (int) Cache::get($this->failKey($phone), 0) + 1;
            Cache::put($this->failKey($phone), $tries, 3600);
            $held = Cache::get($this->key($phone));
            if ($tries > 5 || ! is_array($held) || (int) ($held['expires'] ?? 0) < now()->timestamp
                || ! hash_equals((string) ($held['hash'] ?? ''), hash('sha256', (string) $data['code']))) {
                if ($tries >= 5) {
                    Cache::forget($this->key($phone));
                }

                return false;
            }
            Cache::forget($this->key($phone));

            return true;
        });
        if (! $ok) {
            return redirect()->route('service.portal.form', ['company' => $company])->withErrors(['code' => __('service::validation.portal_code_wrong')]);
        }
        Cache::forget($this->failKey((string) $phone));
        $request->session()->regenerate();
        $request->session()->put($this->sessionKey(), ['phone' => $phone, 'until' => now()->addSeconds(self::SESSION_TTL)->timestamp]);

        return redirect()->route('service.portal.jobs', ['company' => $company]);
    }

    public function jobs(Request $request, string $company): View|RedirectResponse
    {
        $this->company($company);
        $in = $request->session()->get($this->sessionKey());
        if (! is_array($in) || (int) ($in['until'] ?? 0) < now()->timestamp) {
            $request->session()->forget($this->sessionKey());

            return redirect()->route('service.portal.form', ['company' => $company]);
        }

        return view('service::portal.jobs', ['code' => $company, 'company' => Company::query()->find(CompanyContext::id()), 'jobs' => $this->jobsOf((string) $in['phone']),
            'equipment' => $this->equipmentOf((string) $in['phone'])]);
    }

    /** @return \Illuminate\Support\Collection<int, JobCard> সেই ফোনের কাজ, এই কোম্পানির, নতুন আগে */
    private function jobsOf(string $phone): \Illuminate\Support\Collection
    {
        $tail = substr(preg_replace('/\D/', '', $phone) ?? '', -10);
        if (strlen($tail) < 10) {
            return collect();
        }

        return JobCard::query()->withoutGlobalScope('user-branch')->where('customer_phone', 'like', '%'.$tail)
            ->orderByDesc('id')->limit(100)->get()
            ->filter(fn (JobCard $j): bool => PartyMessages::phone($j->customer_phone) === $phone)->values();
    }

    /**
     * @return \Illuminate\Support\Collection<int, \App\Modules\Service\Models\Equipment> ⭐ ফাঁক ২৮৫ — সেই ফোনের চালু বসানো যন্ত্র
     *   (Salesforce FSM-এর "customer asset portal"): গ্রাহক দেখে পরের সার্ভিস কবে আর ওয়ারেন্টি কতদিন।
     */
    private function equipmentOf(string $phone): \Illuminate\Support\Collection
    {
        $tail = substr(preg_replace('/\D/', '', $phone) ?? '', -10);
        if (strlen($tail) < 10) {
            return collect();
        }

        return \App\Modules\Service\Models\Equipment::query()->where('is_active', true)->where('customer_phone', 'like', '%'.$tail)
            ->orderBy('next_service_on')->limit(100)->get(['id', 'customer_phone', 'name', 'brand', 'model', 'serial_no', 'location', 'next_service_on', 'warranty_until'])
            ->filter(fn ($e): bool => PartyMessages::phone($e->customer_phone) === $phone)->values();
    }

    private function key(string $phone): string
    {
        return 'svc-portal:'.CompanyContext::id().':'.hash('sha256', $phone);
    }

    private function failKey(string $phone): string
    {
        return 'svc-portal-fail:'.CompanyContext::id().':'.hash('sha256', $phone);
    }

    private function mayResend(string $phone): bool
    {
        $base = 'svc-portal-send:'.CompanyContext::id().':'.hash('sha256', $phone);
        if (! Cache::add($base.':gap', 1, 60)) {
            return false;
        }
        Cache::add($base.':hour', 0, 3600);

        return (int) Cache::increment($base.':hour') <= 5;
    }

    private function sessionKey(): string
    {
        return 'service_portal.'.CompanyContext::id();
    }

    /** ⓘ ঠিকানার কোড থেকে কোম্পানি; সার্ভিস বা নিজের পাতা বন্ধ থাকলে পাতাই নেই */
    private function company(string $code): void
    {
        abort_unless(preg_match('/^[a-z0-9_-]{2,30}$/', $code) === 1, 404);
        $company = Company::query()->whereRaw('LOWER(code) = ?', [$code])->first();
        abort_if($company === null, 404);
        CompanyContext::set((int) $company->id, $company->defaultBranch()?->id);
        $settings = app(SettingsService::class);
        abort_unless((bool) $settings->get('service.enabled', false) && (bool) $settings->get('service.portal.enabled', false), 404);
    }
}
