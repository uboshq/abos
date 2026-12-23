<?php

declare(strict_types=1);

namespace App\Modules\Beauty\Http\Controllers\Digital;

use App\Core\Support\PhoneInput;
use App\Http\Controllers\Controller;
use App\Modules\Beauty\Models\Brand;
use App\Modules\Beauty\Services\Digital\BookingCatalog;
use App\Modules\Beauty\Services\Digital\WebBookings;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Beauty digital (D1) — a brand's public booking pages: pick a branch, then the services and who does them.
 * Free times and the booking itself come next from App\Core\Booking (Availability::slots / Booker::book).
 */
final class BookingPageController extends Controller
{
    /** the bookings held in this browser (public ids) — only these open */
    public const MINE = 'beauty.web.mine';

    /** plan row 30 - the "pro" value that asks for any female professional of the branch */
    public const WOMEN = 'women';

    public const PAY = 'beauty.web.pay';

    public function __construct(private readonly BookingCatalog $catalog, private readonly WebBookings $bookings) {}

    public function brand(Request $request): View
    {
        $brand = $this->brand_($request);

        return view('beauty::digital.brand', ['brand' => $brand, 'branches' => $this->catalog->branches($brand)]);
    }

    public function branch(Request $request, string $brand, string $branch): View
    {
        $row = preg_match('/^[0-9a-f-]{36}$/i', $branch) === 1 ? $this->catalog->branch($this->brand_($request), $branch) : null;
        abort_if($row === null, 404);
        $b = $this->brand_($request);

        return view('beauty::digital.branch', [
            'brand' => $b,
            'branch' => $row['branch'],
            'profile' => $row['profile'],
            'services' => $this->catalog->services($b, (int) $row['branch']->id),
            'professionals' => $this->catalog->professionals((int) $row['branch']->id),
            'hasWomen' => $this->womenOf((int) $row['branch']->id) !== [],
            // plan row 10 online - the branch's coming classes and the seats left
            'classes' => app(\App\Modules\Beauty\Services\Digital\WebClasses::class)->upcoming($row['profile']),
        ]);
    }

    /** D2 — pick the day and a free time (from the one Core engine), then name and phone */
    public function times(Request $request, string $brand, string $branch): View
    {
        [$b, $row] = $this->branchOf($request, $branch);
        $services = $this->servicesAsked($b, (int) $row['branch']->id, $request->query('s'));
        abort_if($services === [], 404);
        // plan row 32 - the people brought along, and together (same start) or one after another
        [$guests, $together] = $this->partyAsked($b, (int) $row['branch']->id, $request->query('g'), $request->query('gm'), $services);
        // plan row 30 - "any woman": the free times of every female professional of the branch, together
        $women = $request->query('pro') === self::WOMEN;
        $pro = $women ? null : $this->proAsked((int) $row['branch']->id, $request->query('pro'));
        $days = $this->bookings->days($row['profile']);
        // ⛔ ছাঁচ মিললেও সত্যিকারের দিন হতে হবে — "2026-13-45" প্রথম দিন, ৫০০ নয় (অতিথির পাতার অডিট, ২৪ ডিসেম্বর ২০২৬)
        $asked = PhoneInput::day($request->query('day'));
        $day = $asked !== null ? \Carbon\CarbonImmutable::parse($asked, $row['profile']->timezone ?: 'Asia/Dhaka') : $days[0];

        $starts = $women
            ? $this->bookings->freeStartsWithOneOf($row['profile'], $services, $this->womenOf((int) $row['branch']->id), $day, $guests, $together)
            : $this->bookings->freeStarts($row['profile'], $services, $pro?->id, $day, $guests, $together);
        // plan rows 74 + 51 - each start's online offer: the bigger of last-minute and the branch's off-peak hours, never both
        $offers = app(\App\Modules\Beauty\Services\Digital\LastMinuteOffers::class);
        $offerOf = [];
        foreach ($starts as $s) {
            if (($o = $offers->best($row['profile'], $s['starts_at'])) !== null) {
                $offerOf[$s['starts_at']->getTimestamp()] = $o;
            }
        }

        return view('beauty::digital.times', [
            'brand' => $b, 'branch' => $row['branch'], 'profile' => $row['profile'], 'services' => $services, 'pro' => $pro, 'women' => $women,
            'days' => $days, 'day' => $day, 'guests' => $guests, 'together' => $together,
            'starts' => $starts,
            'prices' => $this->catalog->prices($b, (int) $row['branch']->id, array_values(array_unique([...array_map(fn ($s) => (int) $s->id, $services), ...array_map(fn (array $g) => (int) $g['service']->id, $guests)]))),
            'policy' => $this->policy($row['profile']),
            // keyed by the start's timestamp: ['percent' => .., 'kind' => last_minute|off_peak]
            'offerOf' => $offerOf,
        ]);
    }

    /** D2 — hold the time and send the phone code */
    /**
     * Plan row 34 - what the customer accepts before holding a time: the branch's cancel window (bw_branch_profiles,
     * the same number the customer portal enforces) and the web deposit percent when one is asked.
     *
     * @return array{window_hours: int|null, window_minutes: int, deposit_percent: string|null, deposit_new_only: bool}
     */
    private function policy(\App\Modules\Beauty\Models\BranchProfile $profile): array
    {
        $window = (int) ($profile->cancel_window_min ?? 240);
        $payLinks = app(\App\Modules\Beauty\Services\Digital\PayLinks::class);

        return [
            'window_hours' => $window % 60 === 0 ? intdiv($window, 60) : null,
            'window_minutes' => $window,
            'deposit_percent' => $payLinks->asksDeposit() ? (string) app(\App\Core\Services\SettingsService::class)->get('beauty.web_deposit_percent', '0') : null,
            // row 20 (CO) - with "new guests only" a guest served here before pays none: the terms say so
            'deposit_new_only' => (bool) app(\App\Core\Services\SettingsService::class)->get('beauty.web_deposit_new_only', false),
        ];
    }

    public function hold(Request $request, string $brand, string $branch): RedirectResponse
    {
        [$b, $row] = $this->branchOf($request, $branch);
        $data = $request->validate([
            's' => ['required', 'array', 'min:1', 'max:'.WebBookings::MAX_SERVICES],
            's.*' => ['required', 'string', 'uuid'],
            'pro' => ['nullable', 'string', 'regex:/^(?:'.self::WOMEN.'|[0-9a-fA-F]{8}-[0-9a-fA-F]{4}-[0-9a-fA-F]{4}-[0-9a-fA-F]{4}-[0-9a-fA-F]{12})$/'],
            'starts' => ['required', 'string', 'max:40'],
            'name' => ['required', 'string', 'max:120'],
            'phone' => ['required', 'string', 'max:20'],
            'website' => ['nullable', 'max:0'],
            // plan row 34 - the branch's cancel window (and deposit) must be accepted before a time is held
            'policy' => ['accepted'],
            // plan row 32 - up to MAX_GUESTS people brought along: a name and one service each
            'g' => ['nullable', 'array', 'max:'.WebBookings::MAX_GUESTS],
            'g.*.n' => ['nullable', 'string', 'max:80'],
            'g.*.s' => ['nullable', 'string', 'uuid'],
            'gm' => ['nullable', 'string', 'in:together,after'],
        ], ['policy.accepted' => __('beauty::booking.refuse.policy')]);
        $services = $this->servicesAsked($b, (int) $row['branch']->id, $data['s']);
        abort_if($services === [] || count($services) !== count(array_unique($data['s'])), 422);
        $women = ($data['pro'] ?? null) === self::WOMEN;
        $pro = $women ? null : $this->proAsked((int) $row['branch']->id, $data['pro'] ?? null);
        abort_if(! $women && filled($data['pro'] ?? null) && $pro === null, 422);
        [$guests, $together] = $this->partyAsked($b, (int) $row['branch']->id, $data['g'] ?? null, $data['gm'] ?? null, $services);

        try {
            $startsAt = \Carbon\CarbonImmutable::parse($data['starts'])->utc();
        } catch (\Throwable) {
            throw \Illuminate\Validation\ValidationException::withMessages(['starts' => __('beauty::booking.refuse.taken')]);
        }

        $proId = $pro?->id;
        if ($women) {
            // the first female professional free at that start does it; none free = the time was taken
            $proId = $this->bookings->oneOfFreeAt($row['profile'], $services, $this->womenOf((int) $row['branch']->id), $startsAt, $guests, $together)
                ?? throw \Illuminate\Validation\ValidationException::withMessages(['starts' => __('beauty::booking.refuse.taken')]);
        }

        $appointment = $this->bookings->hold($row['profile'], $services, $proId, $startsAt, $data['name'], $data['phone'], $request->session()->getId(), $guests, $together);
        // D6 - the channel that brought this booking (Book Now on Facebook / Instagram / Google, the website widget ...)
        app(\App\Modules\Beauty\Services\Digital\BookNowLinks::class)->stamp($request, $appointment);
        $appointment->forceFill(['policy_accepted_at' => now()])->saveQuietly();
        $mine = (array) $request->session()->get(self::MINE, []);
        $request->session()->put(self::MINE, array_values(array_unique([...$mine, (string) $appointment->public_id])));

        return redirect()->route('beauty.public.book.booking', [$b->booking_slug, $row['branch']->public_id, $appointment->public_id]);
    }

    /** D2 — the booking in this browser: the code form while it waits, the result after */
    public function booking(Request $request, string $brand, string $branch, string $booking): View
    {
        [$b, $row, $appointment] = $this->mine($request, $branch, $booking);

        return view('beauty::digital.booking', [
            'brand' => $b, 'branch' => $row['branch'], 'profile' => $row['profile'], 'appointment' => $appointment,
            'lines' => \App\Modules\Beauty\Models\AppointmentLine::query()->where('appointment_id', $appointment->id)->orderBy('starts_at')->get(),
            'names' => \App\Modules\Beauty\Models\Service::query()->whereIn('id', \App\Modules\Beauty\Models\AppointmentLine::query()
                ->where('appointment_id', $appointment->id)->pluck('service_id'))->get()->keyBy('id'),
            'waiting' => $this->bookings->waiting($appointment),
            'requestOnly' => $this->bookings->requestOnly($appointment),
            'tz' => $row['profile']->timezone ?: 'Asia/Dhaka',
            'depositOwed' => app(\App\Modules\Beauty\Services\Digital\PayLinks::class)->depositOwed($appointment),
            'payToken' => $request->session()->get(self::PAY.'.'.$appointment->public_id),
        ]);
    }

    public function prove(Request $request, string $brand, string $branch, string $booking): RedirectResponse
    {
        [$b, $row, $appointment] = $this->mine($request, $branch, $booking);
        $data = $request->validate(['code' => ['required', 'string', 'regex:/^\d{6}$/']]);
        [$proved, $token] = $this->bookings->prove($appointment, $data['code']);

        // D4: the phone is proved - the customer's own page opens without a second code
        if ($proved->customer_id !== null) {
            app(\App\Modules\Beauty\Services\Digital\CustomerPortal::class)->signIn($request, (int) $proved->customer_id);
        }

        if ($token !== null) {
            // D3: the deposit link's token, kept in this browser only (the SMS carries it too)
            $request->session()->put(self::PAY.'.'.$appointment->public_id, $token);
        }

        return redirect()->route('beauty.public.book.booking', [$b->booking_slug, $row['branch']->public_id, $appointment->public_id]);
    }

    /** @return array{0: Brand, 1: array{profile: \App\Modules\Beauty\Models\BranchProfile, branch: \App\Models\Branch}} */
    private function branchOf(Request $request, string $branch): array
    {
        $b = $this->brand_($request);
        $row = preg_match('/^[0-9a-f-]{36}$/i', $branch) === 1 ? $this->catalog->branch($b, $branch) : null;
        abort_if($row === null, 404);

        return [$b, $row];
    }

    /** @return array{0: Brand, 1: array<string, mixed>, 2: \App\Modules\Beauty\Models\Appointment} only a booking held in this browser */
    private function mine(Request $request, string $branch, string $booking): array
    {
        [$b, $row] = $this->branchOf($request, $branch);
        abort_unless(in_array($booking, (array) $request->session()->get(self::MINE, []), true), 404);
        $appointment = \App\Modules\Beauty\Models\Appointment::query()->where('public_id', $booking)->where('branch_id', $row['branch']->id)->first();
        abort_if($appointment === null, 404);

        return [$b, $row, $appointment];
    }

    /** @return list<\App\Modules\Beauty\Models\Service> the asked services that this branch sells online, in the asked order */
    private function servicesAsked(Brand $brand, int $branchId, mixed $ids): array
    {
        $ids = array_values(array_filter(array_slice((array) $ids, 0, WebBookings::MAX_SERVICES), fn ($v) => is_string($v) && preg_match('/^[0-9a-f-]{36}$/i', $v) === 1));
        $sold = $this->catalog->services($brand, $branchId)->keyBy(fn (array $r) => (string) $r['service']->public_id);

        return array_values(array_filter(array_map(fn (string $id) => $sold->get($id)['service'] ?? null, $ids)));
    }

    /**
     * Plan row 32 - "add another person": rows of a name and one service this branch sells online. A row with only one of
     * the two is refused (never guessed); "together" puts everyone at the same start, so each person has one service
     * (the desk group booking's own rule).
     *
     * @param  list<\App\Modules\Beauty\Models\Service>  $services
     * @return array{0: list<array{name: string, service: \App\Modules\Beauty\Models\Service}>, 1: bool}
     */
    private function partyAsked(Brand $brand, int $branchId, mixed $rows, mixed $mode, array $services): array
    {
        $guests = [];
        foreach (array_slice(is_array($rows) ? array_values($rows) : [], 0, WebBookings::MAX_GUESTS) as $i => $g) {
            $name = is_array($g) && is_string($g['n'] ?? null) ? trim($g['n']) : '';
            $id = is_array($g) && is_string($g['s'] ?? null) ? trim($g['s']) : '';
            if ($name === '' && $id === '') {
                continue;
            }
            $service = $id === '' ? null : ($this->servicesAsked($brand, $branchId, [$id])[0] ?? null);
            if ($name === '' || $service === null) {
                throw \Illuminate\Validation\ValidationException::withMessages(['g.'.$i => __('beauty::booking.group.incomplete')]);
            }
            $guests[] = ['name' => mb_substr($name, 0, 80), 'service' => $service];
        }

        $together = $guests !== [] && $mode === 'together';
        if ($together && count($services) !== 1) {
            throw \Illuminate\Validation\ValidationException::withMessages(['gm' => __('beauty::booking.group.one_each')]);
        }

        return [$guests, $together];
    }

    /** @return list<int> the branch's online female professionals (plan row 30) */
    private function womenOf(int $branchId): array
    {
        return $this->catalog->professionals($branchId)->where('gender', 'female')->map(fn ($p) => (int) $p->id)->values()->all();
    }

    private function proAsked(int $branchId, mixed $id): ?\App\Modules\Beauty\Models\Professional
    {
        if (! is_string($id) || $id === '') {
            return null;
        }

        return $this->catalog->professionals($branchId)->first(fn ($p) => (string) $p->public_id === $id);
    }

    private function brand_(Request $request): Brand
    {
        /** @var Brand $brand */
        $brand = $request->attributes->get('beauty_brand');

        return $brand;
    }
}
