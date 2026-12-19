<?php

declare(strict_types=1);

namespace App\Modules\Beauty\Services\Digital;

use App\Core\Contracts\CustomerByPhone;
use App\Core\Engines\Booking\BookingEngine;
use App\Core\Engines\Booking\BookingFlow;
use App\Core\Engines\Booking\BookingRequest;
use App\Core\Engines\Booking\SlotTaken;
use App\Core\Services\DuplicateGuard;
use App\Modules\Beauty\Models\Appointment;
use App\Modules\Beauty\Models\BranchProfile;
use App\Modules\Beauty\Models\Service;
use Carbon\CarbonImmutable;
use Illuminate\Validation\ValidationException;

/**
 * Beauty digital D7 (19 Dec 2026) - bookings made by the company's own software through its API key (scope 'beauty').
 * The same engine and rules as the web: only a time the engine offers (lead time, horizon, shifts, rooms), "anyone" = the
 * first one free, a clinical service only as a request (staff confirm it). The key is the company's own, so no phone code:
 * the booking is confirmed at once (or requested). The customer is found or made through the one CustomerByPhone door.
 * A repeated call with the same Idempotency-Key gives the first booking (the engine's key and the API's replay).
 */
final class ApiBookings
{
    public function __construct(
        private readonly BookingEngine $engine,
        private readonly BookingFlow $flow,
        private readonly CustomerByPhone $customers,
        private readonly WebBookings $web,
    ) {}

    /** @param list<Service> $services */
    public function book(BranchProfile $profile, array $services, ?int $professionalId, CarbonImmutable $startsAt, string $name, string $phone,
        ?string $notes, int $keyId, string $idempotencyKey): Appointment
    {
        if (strlen(DuplicateGuard::normalisePhone($phone)) < 9) {
            throw ValidationException::withMessages(['phone' => __('beauty::booking.refuse.phone')]);
        }

        $tz = $profile->timezone ?: 'Asia/Dhaka';
        $offered = collect($this->web->freeStarts($profile, $services, $professionalId, $startsAt->setTimezone($tz)->startOfDay()))
            ->contains(fn (array $s) => $s['starts_at']->equalTo($startsAt));
        if (! $offered) {
            throw ValidationException::withMessages(['starts_at' => __('beauty::booking.refuse.taken')]);
        }

        $requestOnly = collect($services)->contains(fn (Service $s) => (bool) $s->clinical);
        $holdUntil = $requestOnly ? CarbonImmutable::now()->addHours(WebBookings::REQUEST_HOLD_HOURS)->min($startsAt) : null;
        $customerId = $this->customers->forPhone((int) $profile->company_id, $phone, $name, (int) $profile->branch_id);

        try {
            $id = $this->engine->book(new BookingRequest((int) $profile->company_id, (int) $profile->branch_id, $customerId, 'api', $startsAt,
                $this->web->lines($services, $professionalId), notes: $notes !== null ? mb_substr(trim($notes), 0, 500) : null, holdUntil: $holdUntil),
                'api:'.$keyId.':'.$idempotencyKey);
        } catch (SlotTaken) {
            throw ValidationException::withMessages(['starts_at' => __('beauty::booking.refuse.taken')]);
        }

        return Appointment::query()->findOrFail($id);
    }

    public function cancel(Appointment $appointment, ?string $reason): Appointment
    {
        if ($appointment->state !== BookingFlow::CANCELLED) {
            $this->flow->move((int) $appointment->id, BookingFlow::CANCELLED, null, 'api: '.mb_substr(trim((string) $reason) ?: 'cancelled', 0, 200));
        }

        return $appointment->fresh() ?? $appointment;
    }
}
