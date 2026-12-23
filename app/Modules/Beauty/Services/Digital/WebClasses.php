<?php

declare(strict_types=1);

namespace App\Modules\Beauty\Services\Digital;

use App\Core\Contracts\CustomerByPhone;
use App\Core\Engines\Booking\BookingFlow;
use App\Core\Services\DuplicateGuard;
use App\Core\Services\SettingsService;
use App\Core\Services\SmsOutboxService;
use App\Modules\Beauty\Booking\ClassSeats;
use App\Modules\Beauty\Models\Appointment;
use App\Modules\Beauty\Models\BranchProfile;
use App\Modules\Beauty\Models\ClassSession;
use App\Modules\Beauty\Models\PayLink;
use App\Modules\Beauty\Models\Professional;
use App\Modules\Beauty\Models\Service;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Beauty plan row 10, its online part (CO 19 Dec 2026) - a guest takes a seat in a class on the brand's site.
 *
 * - the branch's coming open classes (inside the booking horizon, after the lead time; not clinical) with the seats left
 * - name and phone first; the 6-digit code comes by SMS; when it is proved the guest is found or made (one per company) and
 *   the seat is given ONLY by [[ClassSeats::seat()]] (the class row locked, its own count) - nothing is counted here to decide
 * - the deposit and "new guests only" rules are the web booking's ([[PayLinks]], [[WebBookings::knownCustomer()]]): with a
 *   deposit owed the seat is held "requested" (hold minutes + pay minutes) and the paid deposit confirms it; an unpaid seat
 *   whose link ran out is given back before the seats are shown or taken again
 */
final class WebClasses
{
    public const CODE_TRIES = 5;

    public function __construct(
        private readonly ClassSeats $seats,
        private readonly PayLinks $payLinks,
        private readonly WebBookings $bookings,
        private readonly CustomerByPhone $customers,
        private readonly SettingsService $settings,
        private readonly SmsOutboxService $sms,
        private readonly BookingFlow $flow,
    ) {}

    /** @return Collection<int, array{class: ClassSession, service: Service, left: int, teacher: ?string}> */
    public function upcoming(BranchProfile $profile): Collection
    {
        $now = CarbonImmutable::now('UTC');
        $classes = ClassSession::query()->where('branch_id', $profile->branch_id)->where('state', ClassSession::OPEN)
            ->where('starts_at', '>', $now->addMinutes((int) $profile->booking_lead_min)->format('Y-m-d H:i:s'))
            ->where('starts_at', '<=', $now->addDays(max(1, (int) $profile->booking_horizon_days))->format('Y-m-d H:i:s'))
            ->orderBy('starts_at')->limit(50)->get();
        $services = Service::query()->whereIn('id', $classes->pluck('service_id'))->where('active', true)->where('clinical', false)->get()->keyBy('id');
        $teachers = Professional::query()->whereIn('id', $classes->pluck('professional_id')->filter())->pluck('display_name', 'id');

        return $classes->filter(fn (ClassSession $c) => $services->has($c->service_id))->map(function (ClassSession $c) use ($services, $teachers) {
            $this->releaseUnpaid($c);

            return ['class' => $c, 'service' => $services->get($c->service_id), 'left' => max(0, (int) $c->seats - $this->seats->taken($c)),
                'teacher' => $c->professional_id !== null ? $teachers->get($c->professional_id) : null];
        })->values();
    }

    /** the class if it is one the site offers now (this branch, open, coming, not clinical) */
    public function offered(BranchProfile $profile, string $publicId): ?array
    {
        return $this->upcoming($profile)->first(fn (array $r) => (string) $r['class']->public_id === $publicId);
    }

    /** Step 1 - name and phone: the code goes by SMS; returns the ticket kept in this browser */
    public function ask(ClassSession $class, string $name, string $phone): string
    {
        if (strlen(DuplicateGuard::normalisePhone($phone)) < 9) {
            throw ValidationException::withMessages(['phone' => __('beauty::booking.refuse.phone')]);
        }
        if ((int) $class->seats - $this->seats->taken($class) <= 0) {
            throw ValidationException::withMessages(['phone' => __('beauty::desk.class.full')]);
        }
        // ⛔ এক নম্বরে কোডের বন্যা নয় ([[PhoneCodeGate]])
        if (! app(PhoneCodeGate::class)->mayText('class', $phone)) {
            throw ValidationException::withMessages(['phone' => __('beauty::booking.refuse.too_many_codes')]);
        }

        $ticket = Str::random(40);
        $code = (string) random_int(100000, 999999);
        Cache::put($this->key($ticket), ['class' => (int) $class->id, 'hash' => hash('sha256', $code.'|'.$ticket), 'tries' => 0,
            'phone' => mb_substr(trim($phone), 0, 20), 'name' => mb_substr(trim($name), 0, 120)], now()->addMinutes(30));
        $this->sms->queue($phone, __('beauty::booking.sms_code', ['code' => $code]), 'beauty_class_code', (int) $class->id);

        return $ticket;
    }

    /**
     * Step 2 - the code: the guest, then the seat (ClassSeats::seat), then the deposit link when one is owed.
     *
     * @return array{0: Appointment, 1: ?string} the seat, and the pay link's token when a deposit is owed
     */
    public function prove(ClassSession $class, string $ticket, string $code): array
    {
        $kept = Cache::get($this->key($ticket));
        if (! is_array($kept) || (int) $kept['class'] !== (int) $class->id || (int) $kept['tries'] >= self::CODE_TRIES) {
            Cache::forget($this->key($ticket));
            throw ValidationException::withMessages(['code' => __('beauty::booking.refuse.code_gone')]);
        }
        if (! hash_equals((string) $kept['hash'], hash('sha256', trim($code).'|'.$ticket))) {
            Cache::put($this->key($ticket), [...$kept, 'tries' => (int) $kept['tries'] + 1], now()->addMinutes(30));
            throw ValidationException::withMessages(['code' => __('beauty::booking.refuse.code_wrong')]);
        }

        $this->releaseUnpaid($class);
        $customerId = $this->customers->forPhone((int) $class->company_id, (string) $kept['phone'], (string) $kept['name'], (int) $class->branch_id);
        $deposit = $this->bookings->knownCustomer($customerId) ? '0' : $this->payLinks->depositFor((string) $class->price);
        $owed = bccomp($deposit, '0', 2) > 0;
        $holdUntil = $owed ? CarbonImmutable::now()->addMinutes(max(1, (int) $this->settings->get('beauty.hold_minutes', 10)) + PayLinks::PAY_MINUTES) : null;

        // the seat: only ClassSeats decides (row lock, its own count); the ticket keeps a second prove to the same seat
        $id = $this->seats->seat($class, $customerId, null, 'web:'.$ticket, $holdUntil);
        Cache::forget($this->key($ticket));
        $seat = Appointment::query()->findOrFail($id);
        $seat->forceFill(['channel' => 'web'])->save();

        $tz = (string) (BranchProfile::query()->where('branch_id', $class->branch_id)->value('timezone') ?: 'Asia/Dhaka');
        $when = CarbonImmutable::parse((string) $class->getRawOriginal('starts_at'), 'UTC')->setTimezone($tz)->format('d/m H:i');

        if ($owed && $seat->state === BookingFlow::REQUESTED) {
            $seat->forceFill(['deposit_due' => $deposit])->save();
            [, $token] = $this->payLinks->open($seat, PayLink::DEPOSIT, $deposit, $holdUntil);
            $this->sms->queue((string) $kept['phone'], __('beauty::pay.sms_deposit', ['amount' => $deposit, 'url' => route('beauty.public.pay', $token)]), 'beauty_pay_link', (int) $seat->id);

            return [$seat->fresh() ?? $seat, $token];
        }

        $this->sms->queue((string) $kept['phone'], __('beauty::booking.sms_confirmed', ['when' => $when]), 'beauty_booking', (int) $seat->id);

        return [$seat->fresh() ?? $seat, null];
    }

    /** an online seat held for a deposit whose link ran out unpaid is given back (the seat is free again) */
    public function releaseUnpaid(ClassSession $class): void
    {
        $held = Appointment::query()->where('class_session_id', $class->id)->where('state', BookingFlow::REQUESTED)
            ->whereColumn('deposit_due', '>', 'deposit_paid')->pluck('id');
        if ($held->isEmpty()) {
            return;
        }
        $lapsed = PayLink::query()->whereIn('appointment_id', $held)->where('purpose', PayLink::DEPOSIT)->whereNull('paid_at')
            ->whereNotNull('expires_at')->where('expires_at', '<=', now())->pluck('appointment_id')->unique();
        foreach ($lapsed as $id) {
            $seat = Appointment::query()->find($id);
            if ($seat !== null && $seat->state === BookingFlow::REQUESTED && ! PayLink::query()->where('appointment_id', $id)->whereNotNull('paid_at')->exists()) {
                $this->seats->release($seat, null, (string) __('beauty::booking.class.unpaid_reason'));
            }
        }
    }

    private function key(string $ticket): string
    {
        return 'beauty.web.class.'.hash('sha256', $ticket);
    }
}
