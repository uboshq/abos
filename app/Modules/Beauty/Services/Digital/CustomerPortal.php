<?php

declare(strict_types=1);

namespace App\Modules\Beauty\Services\Digital;

use App\Core\Engines\Booking\BookingEngine;
use App\Core\Engines\Booking\BookingFlow;
use App\Core\Engines\Booking\BookingRequest;
use App\Core\Engines\Booking\SlotTaken;
use App\Core\Engines\Prepaid\Holding;
use App\Core\Engines\Prepaid\PrepaidEngine;
use App\Core\Services\DuplicateGuard;
use App\Core\Services\SmsOutboxService;
use App\Core\Support\CompanyContext;
use App\Modules\Beauty\Customers\CustomerProfiles;
use App\Modules\Beauty\Models\Appointment;
use App\Modules\Beauty\Models\AppointmentLine;
use App\Modules\Beauty\Models\BranchProfile;
use App\Modules\Beauty\Models\PayLink;
use App\Modules\Beauty\Models\ProfileMerge;
use App\Modules\Customer\Models\Customer;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Cache\LockTimeoutException;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Beauty digital D4 (19 Dec 2026) - the customer's own page on the brand's booking site, signed in by a phone code.
 *
 * - sign-in: a 6-digit code by SMS, only to a phone the company already knows (the answer on screen is the same either way,
 *   so nobody learns which phones are customers); hash only, 5 tries, 10 minutes. A proved web booking signs in too.
 * - the session holds the company and the customer (one per company; a merged profile goes to the kept one); it lasts 12 hours.
 * - the page: upcoming and recent bookings; packages, memberships, wallet, gift cards and points from the one Prepaid engine
 *   ([[PrepaidEngine::balances()]], own and family) - read only.
 * - cancel or change time: only own bookings, only while the branch's cancel window is open (bw_branch_profiles.cancel_window_min);
 *   cancel through [[BookingFlow::move()]]; a new time through the engine in one transaction - the old booking becomes
 *   `rescheduled` (its cells free), the new one is booked with the same services and professionals; a taken time rolls both back.
 *   A paid deposit moves to the new booking; refunds stay with staff.
 */
final class CustomerPortal
{
    public const SESSION = 'beauty.portal';

    public const LIFE_MINUTES = 720;

    public const CODE_TRIES = 5;

    public const CODE_MINUTES = 10;

    /** states the customer may still cancel or move */
    public const CHANGEABLE = [BookingFlow::REQUESTED, BookingFlow::CONFIRMED];

    public function __construct(
        private readonly BookingEngine $engine,
        private readonly BookingFlow $flow,
        private readonly PrepaidEngine $prepaid,
        private readonly SmsOutboxService $sms,
        private readonly WebBookings $bookings,
    ) {}

    /** Send a sign-in code if the company knows this phone; the caller says the same thing either way */
    public function askCode(string $phone): void
    {
        $needle = $this->needle($phone);
        $customerId = $this->known($needle);

        // ⛔ এক নম্বরে কোডের বন্যা নয় — চুপচাপ, উত্তর একই থাকে (চেনা নম্বর কি না বোঝা যায় না; [[PhoneCodeGate]])
        if ($customerId === null || ! app(PhoneCodeGate::class)->mayText('portal', $phone)) {
            return;
        }

        $code = (string) random_int(100000, 999999);
        Cache::put($this->codeKey($needle), ['hash' => hash('sha256', $code.'|'.$needle.'|'.CompanyContext::id()), 'tries' => 0],
            now()->addMinutes(self::CODE_MINUTES));
        $this->sms->queue($phone, __('beauty::portal.sms_code', ['code' => $code]), 'beauty_portal_code', $customerId);
    }

    /** The proved customer's id; a wrong, used-up or unknown code is the same error */
    public function prove(string $phone, string $code): int
    {
        $needle = $this->needle($phone);
        $key = $this->codeKey($needle);

        // one guess at a time per phone: the read and the count of tries happen together (parallel guesses cannot pass the 5)
        try {
            return Cache::lock($key.'.lock', 10)->block(5, fn (): int => $this->proveLocked($needle, $key, $code));
        } catch (LockTimeoutException) {
            throw ValidationException::withMessages(['code' => __('beauty::portal.refuse.code')]);
        }
    }

    private function proveLocked(string $needle, string $key, string $code): int
    {
        $kept = Cache::get($key);

        if (! is_array($kept) || (int) $kept['tries'] >= self::CODE_TRIES) {
            Cache::forget($key);
            throw ValidationException::withMessages(['code' => __('beauty::portal.refuse.code')]);
        }

        if (! hash_equals((string) $kept['hash'], hash('sha256', trim($code).'|'.$needle.'|'.CompanyContext::id()))) {
            Cache::put($key, [...$kept, 'tries' => (int) $kept['tries'] + 1], now()->addMinutes(self::CODE_MINUTES));
            throw ValidationException::withMessages(['code' => __('beauty::portal.refuse.code')]);
        }

        Cache::forget($key);
        $customerId = $this->known($needle);

        if ($customerId === null) {
            throw ValidationException::withMessages(['code' => __('beauty::portal.refuse.code')]);
        }

        return $customerId;
    }

    /** A new session id (no fixation), then the company and the customer */
    public function signIn(Request $request, int $customerId): void
    {
        $request->session()->regenerate();
        $request->session()->put(self::SESSION, ['company' => CompanyContext::id(), 'customer' => $customerId, 'at' => now()->getTimestamp()]);
    }

    public function signOut(Request $request): void
    {
        $request->session()->forget(self::SESSION);
        $request->session()->regenerate();
    }

    /** The signed-in customer of this company, or null (another company's sign-in, too old, or the customer closed) */
    public function who(Request $request): ?int
    {
        $kept = $request->session()->get(self::SESSION);

        if (! is_array($kept) || (int) ($kept['company'] ?? 0) !== CompanyContext::id()
            || (int) ($kept['at'] ?? 0) < now()->subMinutes(self::LIFE_MINUTES)->getTimestamp()) {
            return null;
        }

        $id = app(CustomerProfiles::class)->current((int) $kept['customer']);

        return Customer::query()->whereKey($id)->where('is_active', true)->exists() ? $id : null;
    }

    /** the signed-in guest's own row - the id comes from the proved phone (RequiresTheProvedPhone), never from the request */
    public function guest(int $customerId): Customer
    {
        return Customer::query()->findOrFail($customerId);
    }

    /** @return Collection<int, Appointment> own bookings still to come (soonest first) */
    public function upcoming(int $customerId): Collection
    {
        return Appointment::query()->whereIn('customer_id', $this->profileIds($customerId))->whereIn('state', self::CHANGEABLE)
            ->where('starts_at', '>=', now()->utc()->toDateTimeString())->orderBy('starts_at')->limit(50)->get();
    }

    /** @return Collection<int, Appointment> own recent bookings (latest first) */
    public function past(int $customerId): Collection
    {
        return Appointment::query()->whereIn('customer_id', $this->profileIds($customerId))
            ->where(fn ($q) => $q->where('starts_at', '<', now()->utc()->toDateTimeString())->orWhereNotIn('state', self::CHANGEABLE))
            ->orderByDesc('starts_at')->limit(10)->get();
    }

    /** @return array{holdings: list<Holding>, gift_cards: string, points: string, points_worth: string} */
    public function balances(int $customerId): array
    {
        return $this->prepaid->balances($customerId);
    }

    /** Own booking (else 404) */
    public function own(int $customerId, string $publicId): Appointment
    {
        $row = Appointment::query()->where('public_id', $publicId)->whereIn('customer_id', $this->profileIds($customerId))->first();
        abort_if($row === null, 404);

        return $row;
    }

    /** Still changeable by the customer: requested or confirmed, and the branch's cancel window not yet closed */
    public function changeable(Appointment $appointment): bool
    {
        if (! in_array($appointment->state, self::CHANGEABLE, true)) {
            return false;
        }

        $window = (int) (BranchProfile::query()->where('branch_id', $appointment->branch_id)->value('cancel_window_min') ?? 240);

        return $this->startsAt($appointment)->subMinutes($window)->isFuture();
    }

    public function cancel(Appointment $appointment, int $customerId): void
    {
        $this->mustChange($appointment, $customerId);
        $this->flow->move((int) $appointment->id, BookingFlow::CANCELLED, null, 'customer: web portal');
    }

    /**
     * Free starts for the same services and professionals on a day of the branch (lead time and horizon as the booking pages).
     *
     * @return list<CarbonImmutable>
     */
    public function freeStartsFor(Appointment $appointment, CarbonImmutable $localDay): array
    {
        $profile = BranchProfile::query()->where('branch_id', $appointment->branch_id)->firstOrFail();
        $days = $this->bookings->days($profile);

        if ($localDay < $days[0] || $localDay > end($days)) {
            return [];
        }

        $earliest = CarbonImmutable::now()->addMinutes((int) $profile->booking_lead_min);
        $starts = $this->engine->freeStarts((int) $appointment->branch_id, $this->linesOf($appointment),
            CarbonImmutable::parse($localDay->toDateString(), $profile->timezone ?: 'Asia/Dhaka'));

        return array_values(array_map(fn (array $s) => $s['starts_at'], array_filter($starts, fn (array $s) => $s['starts_at'] >= $earliest)));
    }

    /** A new time: one transaction - the old booking `rescheduled`, the new one booked by the engine; a taken time rolls both back */
    public function reschedule(Appointment $appointment, int $customerId, CarbonImmutable $startsAt): Appointment
    {
        $this->mustChange($appointment, $customerId);

        if ($appointment->state !== BookingFlow::CONFIRMED) {
            throw ValidationException::withMessages(['starts' => __('beauty::portal.refuse.not_confirmed')]);
        }

        $tz = (string) (BranchProfile::query()->where('branch_id', $appointment->branch_id)->value('timezone') ?: 'Asia/Dhaka');
        $offered = collect($this->freeStartsFor($appointment, $startsAt->setTimezone($tz)->startOfDay()))->contains(fn (CarbonImmutable $s) => $s->equalTo($startsAt));

        if (! $offered) {
            throw ValidationException::withMessages(['starts' => __('beauty::booking.refuse.taken')]);
        }

        try {
            $id = DB::transaction(function () use ($appointment, $customerId, $startsAt): int {
                $this->flow->move((int) $appointment->id, BookingFlow::RESCHEDULED, null, 'customer: web portal, new time');
                $id = $this->engine->book(new BookingRequest((int) $appointment->company_id, (int) $appointment->branch_id, $customerId, 'web',
                    $startsAt, $this->linesOf($appointment), notes: mb_substr('moved from '.$appointment->public_id, 0, 120)),
                    'web-move:'.$appointment->public_id.'|'.$startsAt->utc()->toIso8601String());
                // the paid deposit moves - it is counted on the new booking only, and its links follow it (refunds, the desk)
                Appointment::query()->whereKey($id)->update(['deposit_due' => $appointment->deposit_due, 'deposit_paid' => $appointment->deposit_paid]);
                Appointment::query()->whereKey($appointment->id)->update(['deposit_due' => 0, 'deposit_paid' => 0]);
                PayLink::query()->where('appointment_id', $appointment->id)->update(['appointment_id' => $id]);

                return $id;
            });
        } catch (SlotTaken) {
            throw ValidationException::withMessages(['starts' => __('beauty::booking.refuse.taken')]);
        }

        return Appointment::query()->findOrFail($id);
    }

    public function startsAt(Appointment $appointment): CarbonImmutable
    {
        return CarbonImmutable::parse((string) $appointment->getRawOriginal('starts_at'), 'UTC');
    }

    private function mustChange(Appointment $appointment, int $customerId): void
    {
        abort_unless(in_array((int) $appointment->customer_id, $this->profileIds($customerId), true), 404);

        if (! $this->changeable($appointment)) {
            throw ValidationException::withMessages(['booking' => __('beauty::portal.refuse.window')]);
        }
    }

    /** @return list<array{service_id: int, variant_id: ?int, professional_id: ?int}> */
    private function linesOf(Appointment $appointment): array
    {
        return AppointmentLine::query()->where('appointment_id', $appointment->id)->orderBy('starts_at')->get()
            ->map(fn (AppointmentLine $l) => ['service_id' => (int) $l->service_id, 'variant_id' => $l->variant_id === null ? null : (int) $l->variant_id,
                'professional_id' => $l->professional_id === null ? null : (int) $l->professional_id])->values()->all();
    }

    /**
     * The signed-in profile and every profile merged into it (a merge moves the bookings it finds, but a booking made later
     * on the old profile - at the desk or the web - still belongs to the same person).
     *
     * @return list<int>
     */
    private function profileIds(int $customerId): array
    {
        $ids = [$customerId];

        for ($i = 0, $next = [$customerId]; $i < 5 && $next !== []; $i++) {
            $next = array_values(array_diff(ProfileMerge::query()->whereIn('kept_customer_id', $next)->pluck('merged_customer_id')
                ->map(fn ($id): int => (int) $id)->all(), $ids));
            $ids = [...$ids, ...$next];
        }

        return $ids;
    }

    private function needle(string $phone): string
    {
        $needle = DuplicateGuard::normalisePhone($phone);

        if (strlen($needle) < 9) {
            throw ValidationException::withMessages(['phone' => __('beauty::booking.refuse.phone')]);
        }

        return $needle;
    }

    /** One customer per company by phone (the kept profile when merged), active only */
    private function known(string $needle): ?int
    {
        $row = Customer::query()->where('phone', 'like', '%'.substr($needle, -4))->where('is_active', true)->orderBy('id')->get()
            ->first(fn (Customer $c) => DuplicateGuard::normalisePhone($c->phone) === $needle);

        return $row === null ? null : app(CustomerProfiles::class)->current((int) $row->id);
    }

    private function codeKey(string $needle): string
    {
        return 'beauty.portal.code.'.CompanyContext::id().'.'.$needle;
    }
}
