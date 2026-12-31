<?php

declare(strict_types=1);

namespace App\Modules\Service\Http\Controllers;

use App\Core\ListFilter\Standard;
use App\Core\Services\MenuBuilder;
use App\Core\Services\SettingsService;
use App\Core\Support\CompanyContext;
use App\Core\Support\PerPage;
use App\Core\Support\PhoneInput;
use App\Core\Support\QrCode;
use App\Http\Controllers\Controller;
use App\Models\Branch;
use App\Models\Company;
use App\Modules\Service\Models\Booking;
use App\Modules\Service\Services\BookingDesk;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * ⭐ অনলাইনে মেরামতের অনুরোধ — গ্রাহকের খোলা পাতা (`/repair/book/{company}`) আর কাউন্টারের তালিকা ([[BookingDesk]])।
 * ⛔ খোলা পাতা কেবল `service.booking.enabled` চালু থাকলে; ধীর করা (throttle) আর একটা ফাঁদ-ঘর (website) — যন্ত্রের ভরা ঠেকাতে।
 */
class BookingController extends Controller implements HasMiddleware
{
    public function __construct(private readonly MenuBuilder $menu, private readonly BookingDesk $desk) {}

    public static function middleware(): array
    {
        return [
            new Middleware('can:viewAny,'.Booking::class, only: ['index']),
            new Middleware('can:handle,booking', only: ['accept', 'decline']),
        ];
    }

    public function form(string $company): View
    {
        $this->company($company);

        return view('service::booking.form', ['code' => $company, 'company' => Company::query()->find(CompanyContext::id())]);
    }

    public function store(Request $request, string $company): RedirectResponse
    {
        $this->company($company);
        // ⓘ ফাঁদ-ঘর ভরা = যন্ত্র; চুপচাপ "পেয়েছি" — কিছু লেখা হয় না
        if (filled($request->input('website'))) {
            return redirect()->route('service.book.form', ['company' => $company])->with('saved', __('service::message.booking_thanks'));
        }

        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'phone' => ['required', 'string', 'max:20'],
            'device_type' => ['nullable', 'string', 'max:30'],
            'brand' => ['nullable', 'string', 'max:60'],
            'model' => ['nullable', 'string', 'max:80'],
            'problem' => ['required', 'string', 'max:2000'],
            'preferred_on' => ['nullable', 'date', 'after_or_equal:today', 'before:+60 days'],
            'preferred_slot' => ['nullable', Rule::in(Booking::SLOTS)],
            'home_visit' => ['nullable', 'boolean'],
            'address' => ['nullable', 'required_if:home_visit,1', 'string', 'max:300'],
        ]);
        $booking = $this->desk->submit($data, $request->ip());

        // ⭐ ফাঁক ৩৯ — জমার পরে সোজা নিজের পাতায়: এখান থেকেই পরে দিন বদল বা বাতিল (লিংক SMS-এও যায়)
        return redirect()->route('service.book.mine', ['company' => $company, 'token' => (string) $booking->manage_token])
            ->with('saved', __('service::message.booking_thanks'));
    }

    /** ⭐ ফাঁক ৩৯ — গ্রাহকের নিজের অনুরোধ, চাবি দিয়ে; ⛔ অন্য কোম্পানির বা ভুল চাবি = 404 */
    public function mine(string $company, string $token): View
    {
        $this->company($company);

        return view('service::booking.mine', ['code' => $company, 'company' => Company::query()->find(CompanyContext::id()), 'booking' => $this->mineOf($token)]);
    }

    public function change(Request $request, string $company, string $token): RedirectResponse
    {
        $this->company($company);
        $data = $request->validate([
            'preferred_on' => ['required', 'date', 'after_or_equal:today', 'before:+60 days'],
            'preferred_slot' => ['required', Rule::in(Booking::SLOTS)],
        ]);
        $this->desk->change($this->mineOf($token), (string) $data['preferred_on'], (string) $data['preferred_slot']);

        return redirect()->route('service.book.mine', ['company' => $company, 'token' => $token])->with('saved', __('service::message.booking_moved'));
    }

    public function cancel(string $company, string $token): RedirectResponse
    {
        $this->company($company);
        $this->desk->cancel($this->mineOf($token));

        return redirect()->route('service.book.mine', ['company' => $company, 'token' => $token])->with('saved', __('service::message.booking_cancelled'));
    }

    private function mineOf(string $token): Booking
    {
        abort_unless(preg_match('/^[A-Za-z0-9]{40}$/', $token) === 1, 404);

        return Booking::query()->where('manage_token', $token)->firstOr(fn () => abort(404));
    }

    public function index(Request $request): View
    {
        $state = in_array($request->query('state'), Booking::STATES, true) ? PhoneInput::text($request, 'state') : Booking::NEW;
        // ⭐ ফাঁক ৫৭ — দোকানে দাঁড়িয়ে থাকা গ্রাহক আগে
        $bookings = Booking::query()->inViewedBranch()->with('job')->where('state', $state)
            ->orderByRaw('CASE WHEN walk_in = ? AND preferred_on = ? THEN 0 ELSE 1 END', [true, now()->toDateString()])->latest()
            ->tap(Standard::on(dates: 'created_at', branch: 'branch_id'))->paginate(PerPage::of())->withQueryString();
        $code = strtolower((string) Company::query()->find(CompanyContext::id())?->code);
        $branch = CompanyContext::branchId() === null ? null : Branch::query()->find(CompanyContext::branchId());
        $here = (bool) app(SettingsService::class)->get('service.self_intake', false) && $branch !== null && preg_match('/^[A-Za-z0-9_-]{1,30}$/', (string) $branch->code) === 1
            ? route('service.book.here', ['company' => $code, 'branch' => strtolower((string) $branch->code)]) : null;

        return view('service::booking.index', ['menu' => $this->menu->forUser($request->user()), 'bookings' => $bookings, 'state' => $state,
            // ⓘ অনলাইন অনুরোধ বন্ধ থাকলে বাইরের পাতাই নেই (৪০৪) — তখন লিংক নয়, চালুর কথা (ডেমো হাঁটা, ২৩ ডিসেম্বর ২০২৬)
            'link' => (bool) app(SettingsService::class)->get('service.booking.enabled', false) ? route('service.book.form', ['company' => $code]) : null,
            'here' => $here,
            'hereQr' => $here === null ? null : QrCode::svg($here, 5, 4, (string) __('service::field.self_intake_qr'))]);
    }

    /** ⓘ ভরা জমার ফর্মে — জব জমা হলে অনুরোধ নিজেই "নেওয়া" হয় ([[BookingDesk::attach()]]) */
    public function accept(Booking $booking): RedirectResponse
    {
        return redirect()->route('service.job.create', $this->desk->prefill($booking));
    }

    public function decline(Request $request, Booking $booking): RedirectResponse
    {
        $data = $request->validate(['reason' => ['required', 'string', 'max:300']]);
        $this->desk->decline($booking, $data['reason']);

        return redirect()->route('service.booking.index')->with('saved', __('service::message.booking_declined'));
    }

    /**
     * ⭐ সার্ভিসের ফাঁক ৫৭ — দোকানের QR: গ্রাহক নিজের ফোনে নাম, ফোন, যন্ত্র আর সমস্যা লেখেন; খসড়া কাউন্টারে "দোকানে আছেন" হয়ে ওপরে
     *   আসে, কাউন্টার মিলিয়ে "নিন" চাপলে ভরা জমার ফর্ম ([[accept()]])। ⓘ যন্ত্র হাতে নেওয়া, শর্তে রাজি আর সই কাউন্টারেই — খসড়া জব নয়।
     */
    public function here(string $company, string $branch): View
    {
        $this->hereBranch($company, $branch);

        return view('service::booking.form', ['code' => $company, 'company' => Company::query()->find(CompanyContext::id()), 'here' => $branch]);
    }

    public function hereStore(Request $request, string $company, string $branch): RedirectResponse
    {
        $this->hereBranch($company, $branch);
        if (filled($request->input('website'))) {
            return redirect()->route('service.book.here', ['company' => $company, 'branch' => $branch])->with('saved', __('service::message.booking_thanks'));
        }
        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'phone' => ['required', 'string', 'max:20'],
            'brand' => ['nullable', 'string', 'max:60'],
            'model' => ['nullable', 'string', 'max:80'],
            'problem' => ['required', 'string', 'max:2000'],
        ]);
        $booking = $this->desk->submit([...$data, 'walk_in' => true], $request->ip());

        return redirect()->route('service.book.mine', ['company' => $company, 'token' => (string) $booking->manage_token])
            ->with('saved', __('service::message.self_intake_thanks'));
    }

    /** ⓘ ঠিকানার শাখা-কোড এই কোম্পানির হতে হবে; সেটিং `service.self_intake` বন্ধে পাতাই নেই */
    private function hereBranch(string $company, string $branch): void
    {
        $this->company($company);
        abort_unless(preg_match('/^[a-z0-9_-]{1,30}$/', $branch) === 1, 404);
        // ⓘ মুছে ফেলা বা বন্ধ শাখার QR কাজ করে না (abos-64)
        $found = Branch::query()->withoutGlobalScopes()->where('company_id', CompanyContext::id())
            ->whereNull('deleted_at')->where('is_active', true)->whereRaw('LOWER(code) = ?', [$branch])->first();
        abort_if($found === null, 404);
        CompanyContext::set((int) CompanyContext::id(), (int) $found->id);
        // ⓘ সেটিং কোম্পানির (শাখার নয়) — চালু থাকলে প্রতিটা চালু শাখার নিজের QR
        $settings = app(SettingsService::class);
        abort_unless((bool) $settings->get('service.enabled', false) && (bool) $settings->get('service.booking.enabled', false)
            && (bool) $settings->get('service.self_intake', false), 404);
    }

    /** ⓘ ঠিকানার কোড থেকে কোম্পানি; সার্ভিস বা অনলাইন অনুরোধ বন্ধ থাকলে পাতাই নেই */
    private function company(string $code): void
    {
        abort_unless(preg_match('/^[a-z0-9_-]{2,30}$/', $code) === 1, 404);
        $company = Company::query()->whereRaw('LOWER(code) = ?', [$code])->first();
        abort_if($company === null, 404);
        CompanyContext::set((int) $company->id, $company->defaultBranch()?->id);
        $settings = app(SettingsService::class);
        abort_unless((bool) $settings->get('service.enabled', false) && (bool) $settings->get('service.booking.enabled', false), 404);
    }
}
