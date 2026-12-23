<?php

declare(strict_types=1);

namespace App\Modules\Beauty\Services\Digital;

use App\Core\Contracts\CustomerByPhone;
use App\Core\Engines\Booking\BookingEngine;
use App\Core\Engines\Booking\BookingFlow;
use App\Core\Engines\Booking\BookingRequest;
use App\Core\Engines\Booking\PlacedLine;
use App\Core\Engines\Booking\SlotTaken;
use App\Core\Services\DuplicateGuard;
use App\Core\Services\SettingsService;
use App\Core\Services\SmsOutboxService;
use App\Modules\Beauty\Models\Appointment;
use App\Modules\Beauty\Models\AppointmentLine;
use App\Modules\Beauty\Models\BranchProfile;
use App\Modules\Beauty\Models\PayLink;
use App\Modules\Beauty\Models\Service;
use App\Modules\Beauty\Models\SlotHold;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Beauty digital (D2) — an online booking, always through the one Core engine:
 *
 * 1. free starts: [[BookingEngine::freeStarts()]] for the branch's day, minus the branch's lead time; days only up to its horizon.
 * 2. hold: [[BookingEngine::book()]] with `holdUntil` (state `requested`, cells held until then; an unconfirmed hold simply
 *    lapses — the engine counts expired cells as free). No customer yet: nobody is made from an unproved phone.
 * 3. the phone code (owner decision 19 Dec: only at this last step), 6 digits, 5 tries, kept only as a hash.
 * 4. proved: one customer per company by phone ([[CustomerByPhone]]); then [[BookingFlow::move()]] to `confirmed` (the held
 *    cells become firm) — except a clinical service, which stays a `requested` request for staff (owner decision 19 Dec),
 *    held up to 24 hours or the start, whichever is first.
 * 5. D3: when the company asks a web deposit ([[PayLinks]], default 0%), the proved booking stays `requested` with a deposit
 *    link; the hold is longer by [[PayLinks::PAY_MINUTES]]; the paid deposit confirms it.
 */
final class WebBookings
{
    public const CODE_TRIES = 5;

    public const MAX_SERVICES = 5;

    public const REQUEST_HOLD_HOURS = 24;

    /** plan row 32 - people a web booker may bring along on the one booking (the desk takes larger groups) */
    public const MAX_GUESTS = 3;

    public function __construct(
        private readonly BookingEngine $engine,
        private readonly BookingFlow $flow,
        private readonly SettingsService $settings,
        private readonly SmsOutboxService $sms,
        private readonly CustomerByPhone $customers,
        private readonly PayLinks $payLinks,
    ) {}

    /** The branch's local "now" and the days a buyer may pick (today .. horizon) */
    public function days(BranchProfile $profile): array
    {
        $today = CarbonImmutable::now($profile->timezone ?: 'Asia/Dhaka')->startOfDay();

        return array_map(fn (int $i) => $today->addDays($i), range(0, max(0, min(90, (int) $profile->booking_horizon_days))));
    }

    /**
     * @param  list<Service>  $services
     * @param  list<array{name: string, service: Service}>  $guests  plan row 32 - the people brought along, one service each
     * @return list<array{starts_at: CarbonImmutable, lines: list<PlacedLine>}>
     */
    public function freeStarts(BranchProfile $profile, array $services, ?int $professionalId, CarbonImmutable $localDay, array $guests = [], bool $together = false): array
    {
        $tz = $profile->timezone ?: 'Asia/Dhaka';
        $days = $this->days($profile);

        if ($services === [] || $localDay < $days[0] || $localDay > end($days)) {
            return [];
        }

        $earliest = CarbonImmutable::now()->addMinutes((int) $profile->booking_lead_min);
        $starts = $this->engine->freeStarts((int) $profile->branch_id, $this->lines($services, $professionalId, $guests), CarbonImmutable::parse($localDay->toDateString(), $tz), $together);

        return array_values(array_filter($starts, fn (array $s) => $s['starts_at'] >= $earliest));
    }

    /**
     * Plan row 30 - the free starts any one of these professionals has (one start once, earliest first). Each start still
     * comes from the one Core engine for that professional; nothing new is decided here.
     *
     * @param  list<Service>  $services
     * @param  list<int>  $professionalIds
     * @param  list<array{name: string, service: Service}>  $guests
     * @return list<array<string, mixed>>
     */
    public function freeStartsWithOneOf(BranchProfile $profile, array $services, array $professionalIds, CarbonImmutable $localDay, array $guests = [], bool $together = false): array
    {
        $byTime = [];
        foreach ($professionalIds as $id) {
            foreach ($this->freeStarts($profile, $services, $id, $localDay, $guests, $together) as $s) {
                $byTime[$s['starts_at']->getTimestamp()] ??= $s;
            }
        }
        ksort($byTime);

        return array_values($byTime);
    }

    /**
     * Plan row 30 - the first of these professionals the engine offers at this start, or null.
     *
     * @param  list<Service>  $services
     * @param  list<int>  $professionalIds
     * @param  list<array{name: string, service: Service}>  $guests
     */
    public function oneOfFreeAt(BranchProfile $profile, array $services, array $professionalIds, CarbonImmutable $startsAt, array $guests = [], bool $together = false): ?int
    {
        $day = $startsAt->setTimezone($profile->timezone ?: 'Asia/Dhaka')->startOfDay();
        foreach ($professionalIds as $id) {
            if (collect($this->freeStarts($profile, $services, $id, $day, $guests, $together))->contains(fn (array $s) => $s['starts_at']->equalTo($startsAt))) {
                return $id;
            }
        }

        return null;
    }

    /**
     * Hold the time; returns the appointment. Sends the phone code.
     *
     * Plan row 32 - $guests are the people the booker brings along (one service each, the engine's own pick of who does
     * it); "together" places every person's line at the same start (the engine's parallel placing, as the desk group
     * booking does), otherwise one after another. One booking, one phone code, one deposit over all lines.
     *
     * @param  list<Service>  $services
     * @param  list<array{name: string, service: Service}>  $guests
     */
    public function hold(BranchProfile $profile, array $services, ?int $professionalId, CarbonImmutable $startsAt, string $name, string $phone, string $sessionKey, array $guests = [], bool $together = false): Appointment
    {
        if (strlen(DuplicateGuard::normalisePhone($phone)) < 9) {
            throw ValidationException::withMessages(['phone' => __('beauty::booking.refuse.phone')]);
        }

        // the start must be one the engine offers right now (lead time and horizon included)
        $offered = collect($this->freeStarts($profile, $services, $professionalId, $startsAt->setTimezone($profile->timezone ?: 'Asia/Dhaka')->startOfDay(), $guests, $together))
            ->contains(fn (array $s) => $s['starts_at']->equalTo($startsAt));

        if (! $offered) {
            throw ValidationException::withMessages(['starts' => __('beauty::booking.refuse.taken')]);
        }

        // ⛔ এক নম্বরে কোডের বন্যা নয় — বুক করার আগেই, যাতে সময়ও আটকে না থাকে ([[PhoneCodeGate]])
        if (! app(PhoneCodeGate::class)->mayText('hold', $phone)) {
            throw ValidationException::withMessages(['phone' => __('beauty::booking.refuse.too_many_codes')]);
        }

        $requestOnly = collect([...$services, ...array_column($guests, 'service')])->contains(fn (Service $s) => (bool) $s->clinical);
        $holdUntil = $requestOnly
            ? CarbonImmutable::now()->addHours(self::REQUEST_HOLD_HOURS)->min($startsAt)
            : CarbonImmutable::now()->addMinutes(max(1, (int) $this->settings->get('beauty.hold_minutes', 10)) + ($this->payLinks->asksDeposit() ? PayLinks::PAY_MINUTES : 0));
        $lines = $this->lines($services, $professionalId, $guests);
        $parallel = $together && $guests !== [];
        $key = 'web:'.hash('sha256', $sessionKey.'|'.$profile->branch_id.'|'.$startsAt->utc()->toIso8601String().'|'.json_encode($lines).'|'.($parallel ? 'p' : 's').'|'.DuplicateGuard::normalisePhone($phone));

        try {
            $id = $this->engine->book(new BookingRequest((int) $profile->company_id, (int) $profile->branch_id, null, 'web', $startsAt, $lines,
                parallel: $parallel, notes: mb_substr(trim($name), 0, 120), holdUntil: $holdUntil), $key);
        } catch (SlotTaken) {
            throw ValidationException::withMessages(['starts' => __('beauty::booking.refuse.taken')]);
        }

        $appointment = Appointment::query()->findOrFail($id);
        if ($guests !== []) {
            $this->nameTheParty($appointment, $name, count($lines) - count($guests), $guests, $parallel);
        }
        // plan row 74 - a start within the last-minute hours: the lines carry the lower price (once)
        app(LastMinuteOffers::class)->apply($appointment);
        $this->sendCode($appointment, $phone, $name);

        return $appointment;
    }

    public function sendCode(Appointment $appointment, string $phone, string $name): void
    {
        $code = (string) random_int(100000, 999999);
        Cache::put($this->cacheKey($appointment), ['hash' => hash('sha256', $code.'|'.$appointment->public_id), 'tries' => 0,
            'phone' => mb_substr(trim($phone), 0, 20), 'name' => mb_substr(trim($name), 0, 120)], now()->addMinutes(30));
        $this->sms->queue($phone, __('beauty::booking.sms_code', ['code' => $code]), 'beauty_booking_code', (int) $appointment->id);
    }

    /** Has the phone code been asked for and not yet used for this appointment */
    public function waiting(Appointment $appointment): bool
    {
        return $appointment->state === BookingFlow::REQUESTED && $appointment->customer_id === null && Cache::has($this->cacheKey($appointment));
    }

    /**
     * Plan §13 row 20 - "deposit from new guests only" (beauty.web_deposit_new_only, default off): a guest who has already
     * been served here pays no deposit; a new guest, or one who once did not come, still does (Fresha/Phorest practice).
     */
    private function knownGuest(Appointment $appointment): bool
    {
        return $appointment->customer_id !== null && $this->knownCustomer((int) $appointment->customer_id, (int) $appointment->id);
    }

    /** the same rule by customer (an online class seat asks it before the seat exists) */
    public function knownCustomer(int $customerId, ?int $exceptAppointmentId = null): bool
    {
        if (! (bool) $this->settings->get('beauty.web_deposit_new_only', false)) {
            return false;
        }

        $past = Appointment::query()->where('customer_id', $customerId)->when($exceptAppointmentId !== null, fn ($q) => $q->whereKeyNot($exceptAppointmentId))
            ->whereIn('state', [BookingFlow::COMPLETED, BookingFlow::PARTLY_DONE, BookingFlow::NO_SHOW])
            ->pluck('state')->all();

        return in_array(BookingFlow::COMPLETED, $past, true) || in_array(BookingFlow::PARTLY_DONE, $past, true)
            ? ! in_array(BookingFlow::NO_SHOW, $past, true)
            : false;
    }

    /**
     * Prove the code; on success the customer is found or made and the booking confirmed (or left a request, or left waiting
     * for its web deposit - then the second value is the pay link's token, shown once).
     *
     * @return array{0: Appointment, 1: ?string}
     */
    public function prove(Appointment $appointment, string $code): array
    {
        $key = $this->cacheKey($appointment);
        $kept = Cache::get($key);

        if (! is_array($kept) || $appointment->state !== BookingFlow::REQUESTED || $appointment->customer_id !== null) {
            throw ValidationException::withMessages(['code' => __('beauty::booking.refuse.code_gone')]);
        }

        if ((int) $kept['tries'] >= self::CODE_TRIES) {
            Cache::forget($key);
            throw ValidationException::withMessages(['code' => __('beauty::booking.refuse.code_gone')]);
        }

        if (! hash_equals((string) $kept['hash'], hash('sha256', trim($code).'|'.$appointment->public_id))) {
            Cache::put($key, [...$kept, 'tries' => (int) $kept['tries'] + 1], now()->addMinutes(30));
            throw ValidationException::withMessages(['code' => __('beauty::booking.refuse.code_wrong')]);
        }

        // a hold that lapsed is not confirmed — the time may already be someone else's
        if ($this->payLinks->holdLapsed($appointment)) {
            Cache::forget($key);
            throw ValidationException::withMessages(['code' => __('beauty::booking.refuse.hold_lapsed')]);
        }

        Cache::forget($key);
        $customerId = $this->customers->forPhone((int) $appointment->company_id, (string) $kept['phone'], (string) $kept['name'], (int) $appointment->branch_id);
        $appointment->forceFill(['customer_id' => $customerId])->save();

        $token = null;

        if (! $this->requestOnly($appointment)) {
            $deposit = $this->knownGuest($appointment) ? '0' : $this->payLinks->depositFor($this->payLinks->priceOf($appointment));

            if (bccomp($deposit, '0', 2) > 0) {
                // the deposit link lives as long as the hold; the paid deposit confirms the booking
                $appointment->forceFill(['deposit_due' => $deposit])->save();
                $until = SlotHold::query()->whereIn('appointment_line_id', DB::table('bw_appointment_lines')->where('company_id', $appointment->company_id)->where('appointment_id', $appointment->id)->pluck('id'))
                    ->whereNotNull('expires_at')->min('expires_at');
                [, $token] = $this->payLinks->open($appointment, PayLink::DEPOSIT, $deposit, $until !== null ? CarbonImmutable::parse((string) $until, 'UTC') : null);
                $this->sms->queue((string) $kept['phone'], __('beauty::pay.sms_deposit', ['amount' => $deposit, 'url' => route('beauty.public.pay', $token)]), 'beauty_pay_link', (int) $appointment->id);

                return [$appointment->fresh() ?? $appointment, $token];
            }

            $this->flow->move((int) $appointment->id, BookingFlow::CONFIRMED, null, 'web: phone code proved');
        }

        $fresh = $appointment->fresh() ?? $appointment;
        $this->sms->queue((string) $kept['phone'], __($fresh->state === BookingFlow::CONFIRMED ? 'beauty::booking.sms_confirmed' : 'beauty::booking.sms_requested', [
            'when' => CarbonImmutable::parse((string) $fresh->getRawOriginal('starts_at'), 'UTC')->setTimezone($this->timezone($fresh))->format('d/m H:i'),
        ]), 'beauty_booking', (int) $fresh->id);

        return [$fresh, $token];
    }

    public function requestOnly(Appointment $appointment): bool
    {
        return DB::table('bw_appointment_lines as l')->join('bw_services as s', 's.id', '=', 'l.service_id')
            ->where('l.company_id', $appointment->company_id)->where('l.appointment_id', $appointment->id)->where('s.clinical', true)->exists();
    }

    public function timezone(Appointment $appointment): string
    {
        return (string) (BranchProfile::query()->where('branch_id', $appointment->branch_id)->value('timezone') ?: 'Asia/Dhaka');
    }

    /**
     * @param  list<Service>  $services
     * @param  list<array{name: string, service: Service}>  $guests
     * @return list<array{service_id: int, variant_id: null, professional_id: ?int}>
     */
    public function lines(array $services, ?int $professionalId, array $guests = []): array
    {
        // owner decision 19 Dec: "anyone" = the first one free (the engine's own pick when no professional is asked)
        $own = array_map(fn (Service $s) => ['service_id' => (int) $s->id, 'variant_id' => null, 'professional_id' => $professionalId], array_slice($services, 0, self::MAX_SERVICES));
        // plan row 32 - each person brought along: one line, whoever is free (the asked professional serves the booker only)
        $along = array_map(fn (array $g) => ['service_id' => (int) $g['service']->id, 'variant_id' => null, 'professional_id' => null], array_slice($guests, 0, self::MAX_GUESTS));

        return [...$own, ...$along];
    }

    /**
     * Plan row 32 - the same marks the desk group booking leaves (GroupBookingController): each line carries whose it is,
     * the booking carries the group's name and mode. Lines are written in the asked order, so the line ids keep it.
     *
     * @param  list<array{name: string, service: Service}>  $guests
     */
    private function nameTheParty(Appointment $appointment, string $name, int $ownLines, array $guests, bool $together): void
    {
        $who = [...array_fill(0, $ownLines, mb_substr(trim($name), 0, 80)), ...array_map(fn (array $g) => mb_substr($g['name'], 0, 80), $guests)];

        foreach (AppointmentLine::query()->where('appointment_id', $appointment->id)->orderBy('id')->get() as $n => $line) {
            $line->forceFill(['guest_name' => $who[$n] ?? null])->save();
        }

        $appointment->forceFill(['group_name' => mb_substr(trim($name), 0, 120), 'group_mode' => $together ? 'together' : 'sequential'])->save();
    }

    private function cacheKey(Appointment $appointment): string
    {
        return 'beauty.web.code.'.$appointment->public_id;
    }
}
