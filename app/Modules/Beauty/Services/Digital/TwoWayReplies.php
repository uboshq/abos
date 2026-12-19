<?php

declare(strict_types=1);

namespace App\Modules\Beauty\Services\Digital;

use App\Core\Contracts\AnswersAnInboundReply;
use App\Core\Engines\Booking\BookingFlow;
use App\Core\Services\DuplicateGuard;
use App\Core\Services\SettingsService;
use App\Core\Support\CompanyContext;
use App\Modules\Beauty\Models\Appointment;
use App\Modules\Beauty\Models\InboundReply;
use App\Modules\Beauty\Models\Service;
use App\Modules\Customer\Models\Customer;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * Beauty plan rows 17/73 (CO 19 Dec 2026) - a guest answers the reminder: "1" confirms, "2" cancels. Only with
 * `beauty.two_way` on (default off). The reply comes by the approved WhatsApp road ([[\App\Core\Services\WhatsAppCloud::receive()]]).
 *
 * - the guest is found by phone as the booking found them (last 9 digits, a merged profile followed to the kept one)
 * - the booking: this guest's one requested or confirmed booking starting in the next WINDOW_HOURS hours
 * - "1": a requested one moves to confirmed by the one BookingFlow - but not when a web deposit is still owed or a clinical
 *   service waits for the staff's check (then the desk looks); an already confirmed one stays
 * - "2": cancelled by the BookingFlow, reason "the guest replied to cancel"
 * - none: not ours (another module may take it); several: nothing moves, the desk looks
 * - every reply taken is kept (bw_inbound_replies) with what it did - the desk list ([[\App\Modules\Beauty\Http\Controllers\Digital\RepliesController]])
 */
final class TwoWayReplies implements AnswersAnInboundReply
{
    public const WINDOW_HOURS = 48;

    /** what the guest may type: ASCII or Bengali digits, or the words */
    private const ANSWERS = [
        '1' => InboundReply::CONFIRM, "\u{09E7}" => InboundReply::CONFIRM, 'yes' => InboundReply::CONFIRM, 'confirm' => InboundReply::CONFIRM,
        '2' => InboundReply::CANCEL, "\u{09E8}" => InboundReply::CANCEL, 'no' => InboundReply::CANCEL, 'cancel' => InboundReply::CANCEL,
    ];

    public function __construct(private readonly SettingsService $settings, private readonly BookingFlow $flow) {}

    public function handles(string $phone, string $text): bool
    {
        if (! (bool) $this->settings->get('beauty.enabled', false) || ! (bool) $this->settings->get('beauty.two_way', false)) {
            return false;
        }

        $answer = self::ANSWERS[mb_strtolower(trim($text, " \t\n\r\0\x0B.!"))] ?? null;
        $needle = DuplicateGuard::normalisePhone($phone);
        if ($answer === null || strlen($needle) < 9) {
            return false;
        }

        $customerIds = Customer::query()->where('phone', 'like', '%'.substr($needle, -4))->get(['id', 'phone'])
            ->filter(fn (Customer $c) => DuplicateGuard::normalisePhone($c->phone) === $needle)
            ->map(fn (Customer $c) => app(\App\Modules\Beauty\Customers\CustomerProfiles::class)->current((int) $c->id))
            ->unique()->values()->all();
        if ($customerIds === []) {
            return false;
        }

        $now = CarbonImmutable::now('UTC');
        $bookings = Appointment::query()->whereIn('customer_id', $customerIds)
            ->whereIn('state', [BookingFlow::REQUESTED, BookingFlow::CONFIRMED])
            ->where('starts_at', '>', $now->format('Y-m-d H:i:s'))->where('starts_at', '<=', $now->addHours(self::WINDOW_HOURS)->format('Y-m-d H:i:s'))
            ->orderBy('starts_at')->limit(5)->get();
        if ($bookings->isEmpty()) {
            return false;
        }

        $booking = $bookings->count() === 1 ? $bookings->first() : null;
        $outcome = $booking === null ? InboundReply::FOR_DESK : $this->act($booking, $answer);

        InboundReply::query()->create([
            'appointment_id' => $booking?->id, 'customer_id' => $booking?->customer_id ?? $customerIds[0],
            'phone' => $needle, 'body' => mb_substr(trim($text), 0, 500), 'answer' => $answer, 'outcome' => $outcome,
        ]);

        return true;
    }

    private function act(Appointment $booking, string $answer): string
    {
        try {
            if ($answer === InboundReply::CANCEL) {
                $this->flow->move((int) $booking->id, BookingFlow::CANCELLED, null, (string) __('beauty::booking.two_way.cancel_reason'));

                return InboundReply::CANCELLED;
            }

            if ($booking->state === BookingFlow::CONFIRMED) {
                return InboundReply::ALREADY;
            }

            // a deposit still owed, or a clinical service the staff must check first: the reply does not skip them
            $owed = bccomp((string) $booking->deposit_due, (string) $booking->deposit_paid, 2) > 0;
            $serviceIds = DB::table('bw_appointment_lines')->where('company_id', CompanyContext::id())->where('appointment_id', $booking->id)->pluck('service_id');
            $clinical = Service::query()->whereIn('id', $serviceIds)->where('clinical', true)->exists();
            if ($owed || $clinical) {
                return InboundReply::FOR_DESK;
            }

            $this->flow->move((int) $booking->id, BookingFlow::CONFIRMED, null, (string) __('beauty::booking.two_way.confirm_reason'));

            return InboundReply::CONFIRMED;
        } catch (Throwable $e) {
            report($e);

            return InboundReply::FOR_DESK;
        }
    }
}
