<?php

declare(strict_types=1);

namespace App\Modules\Crm\Http\Controllers;

use App\Core\Support\CompanyContext;
use App\Core\Support\Money;
use App\Http\Controllers\Controller;
use App\Models\Company;
use App\Modules\Crm\Models\DealRegistration;
use App\Modules\Crm\Models\Partner;
use App\Modules\Crm\Services\PartnerDesk;
use App\Modules\Crm\Support\ModulesOn;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rules\Password;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use LogicException;

/**
 * ⭐ CRM তৃতীয় ফাঁক ২০ — পার্টনারের নিজের পোর্টাল ([[PartnerDesk]])।
 *
 * ⛔ বাইরের লগইন: ব্যক্তিগত লিংক + নিজের পাসওয়ার্ড। কর্মীর লগইন বা গ্রাহক পোর্টালের সাথে মেশে না — সেশনের আলাদা চাবি
 *   ([[PartnerDesk::SESSION]]), তাতে পার্টনারের id আর পাসওয়ার্ড-লিংকের ছাপ; লিংক বা পাসওয়ার্ড বদলালে, পার্টনার বন্ধ হলে,
 *   কোম্পানি-শাখা স্থগিত হলে বা CRM বন্ধে পরের ক্লিকেই বাইরে।
 * ⓘ রুট-গোষ্ঠী `picks_its_company` — কোম্পানি লিংক থেকে; দরজা খোলা কিনা এখানেই ([[ModulesOn::guestDoorOpen()]])।
 * ⓘ পার্টনার দেখেন কেবল নিজের রেজিস্ট্রেশন আর তার অবস্থা — অন্য পার্টনারের কিছু নয়, লিডের ভেতরের কিছু নয়, কোন মিল পাওয়া গেছে তাও নয়।
 */
final class PartnerPortalController extends Controller
{
    public function __construct(
        private readonly PartnerDesk $desk,
        private readonly ModulesOn $modules,
    ) {}

    public function door(Request $request, string $door): View|RedirectResponse
    {
        $partner = $this->partner($door);
        if ($this->signedIn($request, $partner)) {
            return redirect()->route('crm.partner.home', $door);
        }

        return view('crm::partners.door', [
            'partner' => $partner,
            'company' => Company::query()->find($partner->company_id),
            'door' => $door,
            'mode' => $partner->awaitsPassword() ? 'set' : ($partner->password === null ? 'expired' : 'login'),
        ]);
    }

    public function password(Request $request, string $door): RedirectResponse
    {
        $partner = $this->partner($door);
        $data = $request->validate(['password' => ['required', 'string', 'confirmed', Password::min(10)->letters()->numbers()]]);
        try {
            $this->desk->setPassword($partner, $data['password']);
        } catch (LogicException) {
            throw ValidationException::withMessages(['password' => __('crm::partners.invite_gone')]);
        }

        return $this->enter($request, $partner->fresh() ?? $partner, $door);
    }

    public function login(Request $request, string $door): RedirectResponse
    {
        $partner = $this->partner($door);
        $data = $request->validate(['password' => ['required', 'string', 'max:200']]);
        if (! $this->desk->attempt($partner, $data['password'])) {
            throw ValidationException::withMessages(['password' => __('crm::partners.wrong_password')]);
        }

        return $this->enter($request, $partner, $door);
    }

    public function home(Request $request, string $door): View|RedirectResponse
    {
        $partner = $this->partner($door);
        if (! $this->signedIn($request, $partner)) {
            return redirect()->route('crm.partner.door', $door);
        }
        /* ⓘ একই ব্রাউজারে কর্মীও ঢুকে থাকলে কর্মীর শাখার পাহারা পার্টনারের তালিকা কাটত — পার্টনারের সীমা partner_id */
        $base = DealRegistration::query()->withoutGlobalScope('user-branch')->where('partner_id', $partner->id);
        $counts = (clone $base)->selectRaw('status, COUNT(*) as n')->groupBy('status')->pluck('n', 'status')->all();

        return view('crm::partners.home', [
            'partner' => $partner,
            'company' => Company::query()->find($partner->company_id),
            'door' => $door,
            'rows' => (clone $base)->latest('id')->paginate(20)->withQueryString(),
            'totals' => [
                'all' => array_sum(array_map('intval', $counts)),
                'pending' => (int) ($counts[DealRegistration::PENDING] ?? 0),
                'approved' => (int) ($counts[DealRegistration::APPROVED] ?? 0),
                'rejected' => (int) ($counts[DealRegistration::REJECTED] ?? 0),
                'approved_value' => Money::format((string) ((clone $base)->where('status', DealRegistration::APPROVED)->selectRaw('COALESCE(SUM(expected_value), 0) as s')->value('s'))),
            ],
        ]);
    }

    public function register(Request $request, string $door): RedirectResponse
    {
        $partner = $this->partner($door);
        if (! $this->signedIn($request, $partner)) {
            return redirect()->route('crm.partner.door', $door);
        }
        $data = $request->validate([
            'prospect' => ['required', 'string', 'max:150'],
            'contact_person' => ['nullable', 'string', 'max:150'],
            'phone' => ['required', 'string', 'max:32', 'regex:/^\+?[0-9][0-9\-\s]{5,30}$/'],
            'email' => ['nullable', 'email', 'max:190'],
            'expected_value' => ['nullable', 'regex:/^\d{1,13}(\.\d{1,2})?$/'],
            'expected_close' => ['nullable', 'date', 'after_or_equal:today'],
            'notes' => ['nullable', 'string', 'max:2000'],
        ]);
        $this->desk->register($partner, array_filter($data, fn ($v) => $v !== null && $v !== ''));

        return redirect()->route('crm.partner.home', $door)->with('saved', __('crm::partners.registered'));
    }

    public function logout(Request $request, string $door): RedirectResponse
    {
        $this->partner($door);
        $request->session()->forget(PartnerDesk::SESSION);
        $request->session()->regenerate();

        return redirect()->route('crm.partner.door', $door);
    }

    /** লিংক থেকে পার্টনার আর তাঁর কোম্পানি-শাখা; না মিললে, বন্ধ হলে বা দরজা বন্ধে ৪০৪ */
    private function partner(string $door): Partner
    {
        $partner = $this->desk->byDoor($door);
        abort_if($partner === null, 404);
        CompanyContext::set((int) $partner->company_id, (int) $partner->branch_id);
        abort_unless($this->modules->guestDoorOpen(), 404);

        return $partner;
    }

    private function signedIn(Request $request, Partner $partner): bool
    {
        $s = $request->session()->get(PartnerDesk::SESSION);
        $ok = is_array($s) && (int) ($s['id'] ?? 0) === (int) $partner->id
            && is_string($s['fp'] ?? null) && hash_equals($this->desk->fingerprint($partner), $s['fp']);
        if (! $ok && $s !== null) {
            $request->session()->forget(PartnerDesk::SESSION);
        }

        return $ok;
    }

    private function enter(Request $request, Partner $partner, string $door): RedirectResponse
    {
        $request->session()->regenerate();
        $request->session()->put(PartnerDesk::SESSION, ['id' => (int) $partner->id, 'fp' => $this->desk->fingerprint($partner)]);

        return redirect()->route('crm.partner.home', $door);
    }
}
