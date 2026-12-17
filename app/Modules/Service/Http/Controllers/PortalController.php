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
 *   ৫ বার ভুলে বাতিল; ফোনে কাজ থাকুক না থাকুক একই উত্তর (কোন নম্বর গ্রাহক তা ফাঁস হয় না); ঢোকা থাকে ২ ঘণ্টা, এই কোম্পানিতেই।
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
        if ($phone !== null && $this->jobsOf($phone)->isNotEmpty() && $sms->hasPhone()) {
            $code = (string) random_int(100000, 999999);
            Cache::put($this->key($phone), ['hash' => hash('sha256', $code), 'tries' => 0], self::TTL);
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
        $held = $phone === null ? null : Cache::get($this->key($phone));
        if (! is_array($held) || (int) ($held['tries'] ?? 0) >= 5 || ! hash_equals((string) $held['hash'], hash('sha256', (string) $data['code']))) {
            if (is_array($held) && $phone !== null) {
                Cache::put($this->key($phone), ['hash' => $held['hash'], 'tries' => (int) ($held['tries'] ?? 0) + 1], self::TTL);
            }

            return redirect()->route('service.portal.form', ['company' => $company])->withErrors(['code' => __('service::validation.portal_code_wrong')]);
        }
        Cache::forget($this->key($phone));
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

        return view('service::portal.jobs', ['code' => $company, 'company' => Company::query()->find(CompanyContext::id()), 'jobs' => $this->jobsOf((string) $in['phone'])]);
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

    private function key(string $phone): string
    {
        return 'svc-portal:'.CompanyContext::id().':'.hash('sha256', $phone);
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
