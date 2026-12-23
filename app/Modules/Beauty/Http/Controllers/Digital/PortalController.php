<?php

declare(strict_types=1);

namespace App\Modules\Beauty\Http\Controllers\Digital;

use App\Core\Support\PhoneInput;
use App\Http\Controllers\Controller;
use App\Models\Branch;
use App\Modules\Beauty\Models\Appointment;
use App\Modules\Beauty\Models\AppointmentLine;
use App\Modules\Beauty\Models\BranchProfile;
use App\Modules\Beauty\Models\Brand;
use App\Modules\Beauty\Models\Service;
use App\Modules\Beauty\Services\Digital\CustomerPortal;
use App\Modules\Beauty\Services\Digital\WebBookings;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/**
 * Beauty digital D4 - the customer's own page on the brand's site (sign in by phone code; bookings, balances, cancel, new time).
 * Behind the brand door; the own pages also behind [[\App\Modules\Beauty\Http\Middleware\RequiresTheProvedPhone]].
 */
final class PortalController extends Controller
{
    private const ASKED = 'beauty.portal.asked';

    public function __construct(private readonly CustomerPortal $portal) {}

    public function signIn(Request $request, string $brand): View|RedirectResponse
    {
        if ($this->portal->who($request) !== null) {
            return redirect()->route('beauty.public.me', $brand);
        }

        return view('beauty::digital.me-sign-in', ['brand' => $this->brandOf($request), 'asked' => $request->session()->get(self::ASKED)]);
    }

    public function ask(Request $request, string $brand): RedirectResponse
    {
        $data = $request->validate(['phone' => ['required', 'string', 'max:20'], 'website' => ['nullable', 'max:0']]);
        $this->portal->askCode($data['phone']);
        $request->session()->put(self::ASKED, mb_substr(trim($data['phone']), 0, 20));

        // the same answer whether the phone is a customer or not
        return redirect()->route('beauty.public.me.sign_in', $brand)->with('status', __('beauty::portal.code_sent'));
    }

    public function prove(Request $request, string $brand): RedirectResponse
    {
        $data = $request->validate(['code' => ['required', 'string', 'regex:/^\d{6}$/']]);
        $phone = (string) $request->session()->get(self::ASKED, '');
        abort_if($phone === '', 404);

        $customerId = $this->portal->prove($phone, $data['code']);
        $request->session()->forget(self::ASKED);
        $this->portal->signIn($request, $customerId);

        return redirect()->route('beauty.public.me', $brand);
    }

    public function signOut(Request $request, string $brand): RedirectResponse
    {
        $this->portal->signOut($request);

        return redirect()->route('beauty.public.book', $brand);
    }

    public function home(Request $request): View
    {
        $customerId = $this->customerOf($request);
        $upcoming = $this->portal->upcoming($customerId);
        $past = $this->portal->past($customerId);

        return view('beauty::digital.me', [
            'brand' => $this->brandOf($request),
            'customer' => $this->portal->guest($customerId),
            'upcoming' => $upcoming,
            'past' => $past,
            'changeable' => $upcoming->mapWithKeys(fn (Appointment $a) => [$a->id => $this->portal->changeable($a)]),
            'balances' => $this->portal->balances($customerId),
            ...$this->details($upcoming->concat($past)),
        ]);
    }

    public function cancel(Request $request, string $brand, string $booking): RedirectResponse
    {
        $customerId = $this->customerOf($request);
        $this->portal->cancel($this->portal->own($customerId, $booking), $customerId);

        return redirect()->route('beauty.public.me', $brand)->with('status', __('beauty::portal.cancelled'));
    }

    public function move(Request $request, string $brand, string $booking): View
    {
        $customerId = $this->customerOf($request);
        $appointment = $this->portal->own($customerId, $booking);
        abort_unless($this->portal->changeable($appointment), 404);
        $profile = BranchProfile::query()->where('branch_id', $appointment->branch_id)->firstOrFail();
        $tz = $profile->timezone ?: 'Asia/Dhaka';
        // ⛔ ছাঁচ মিললেও সত্যিকারের দিন হতে হবে — "2026-13-45" বুকিংয়ের দিন, ৫০০ নয় (অতিথির পাতার অডিট, ২৪ ডিসেম্বর ২০২৬)
        $asked = PhoneInput::day($request->query('day'));
        $day = $asked !== null
            ? CarbonImmutable::parse($asked, $tz)->startOfDay()
            : $this->portal->startsAt($appointment)->setTimezone($tz)->startOfDay();

        return view('beauty::digital.me-move', [
            'brand' => $this->brandOf($request),
            'appointment' => $appointment,
            'day' => $day,
            'days' => app(WebBookings::class)->days($profile),
            'starts' => $this->portal->freeStartsFor($appointment, $day),
            'tz' => $tz,
            ...$this->details(collect([$appointment])),
        ]);
    }

    public function moveTo(Request $request, string $brand, string $booking): RedirectResponse
    {
        $customerId = $this->customerOf($request);
        $data = $request->validate(['starts' => ['required', 'string', 'max:40']]);

        try {
            $startsAt = CarbonImmutable::parse($data['starts'])->utc();
        } catch (\Throwable) {
            throw ValidationException::withMessages(['starts' => __('beauty::booking.refuse.taken')]);
        }

        $this->portal->reschedule($this->portal->own($customerId, $booking), $customerId, $startsAt);

        return redirect()->route('beauty.public.me', $brand)->with('status', __('beauty::portal.moved'));
    }

    /**
     * @param  Collection<int, Appointment>  $appointments
     * @return array{lines: Collection<int, Collection<int, AppointmentLine>>, names: Collection<int, Service>, branches: Collection<int, Branch>, zones: Collection<int, string>}
     */
    private function details(Collection $appointments): array
    {
        $lines = AppointmentLine::query()->whereIn('appointment_id', $appointments->pluck('id'))->orderBy('starts_at')->get()->groupBy('appointment_id');
        $branchIds = $appointments->pluck('branch_id')->unique();

        return [
            'lines' => $lines,
            'names' => Service::query()->whereIn('id', $lines->flatten()->pluck('service_id')->unique())->get()->keyBy('id'),
            'branches' => Branch::query()->whereIn('id', $branchIds)->get()->keyBy('id'),
            'zones' => BranchProfile::query()->whereIn('branch_id', $branchIds)->pluck('timezone', 'branch_id')->map(fn ($tz) => (string) ($tz ?: 'Asia/Dhaka')),
        ];
    }

    private function customerOf(Request $request): int
    {
        return (int) $request->attributes->get('beauty_customer');
    }

    private function brandOf(Request $request): Brand
    {
        /** @var Brand $brand */
        $brand = $request->attributes->get('beauty_brand');

        return $brand;
    }
}
