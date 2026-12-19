<?php

declare(strict_types=1);

namespace App\Modules\Beauty\Services\Digital;

use App\Core\Engines\Booking\BookingFlow;
use App\Core\Platform\Models\CompanyWebhook;
use App\Modules\Beauty\Models\Appointment;
use App\Modules\Beauty\Models\WebOrder;
use App\Providers\CompanyHooks;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Beauty digital D7 (19 Dec 2026) - the company's own webhooks for the salon: a booking made and each step it takes, and a
 * web order paid. Sent by the one Core sender (HTTPS POST, X-Managio-Signature: sha256=HMAC of the body with the hook's
 * secret, the same delivery id on every retry, SSRF guard, gives up after 10 failures) - [[CompanyHooks::fire()]].
 * Fired from the Appointment model (created / state changed), so every path - web, desk, API, the engine - tells once,
 * after the commit. The payload carries ids that are public (public_id), never the customer's phone.
 */
final class BeautyWebhooks
{
    /** state => event; other states (in service, completed ...) are the bill's business, not the booking's */
    public const STEPS = [
        BookingFlow::CONFIRMED => 'beauty.booking.confirmed',
        BookingFlow::CANCELLED => 'beauty.booking.cancelled',
        BookingFlow::RESCHEDULED => 'beauty.booking.rescheduled',
        BookingFlow::NO_SHOW => 'beauty.booking.no_show',
        BookingFlow::ARRIVED => 'beauty.booking.arrived',
    ];

    public static function created(Appointment $appointment): void
    {
        if (self::heard((int) $appointment->company_id, 'beauty.booking.created')) {
            CompanyHooks::fire((int) $appointment->company_id, 'beauty.booking.created', self::booking($appointment));
        }
    }

    public static function moved(Appointment $appointment): void
    {
        $event = self::STEPS[(string) $appointment->state] ?? null;

        if ($event !== null && self::heard((int) $appointment->company_id, $event)) {
            CompanyHooks::fire((int) $appointment->company_id, $event, self::booking($appointment));
        }
    }

    public static function orderPaid(WebOrder $order): void
    {
        if (! self::heard((int) $order->company_id, 'beauty.web_order.paid')) {
            return;
        }

        CompanyHooks::fire((int) $order->company_id, 'beauty.web_order.paid', [
            'id' => $order->public_id,
            'kind' => $order->kind,
            'label' => $order->label,
            'net' => bcadd((string) $order->net, '0', 2),
            'vat' => bcadd((string) $order->vat, '0', 2),
            'total' => bcadd((string) $order->total, '0', 2),
            'branch' => DB::table('branches')->where('company_id', $order->company_id)->where('id', $order->branch_id)->value('public_id'),
            'customer' => DB::table('customers')->where('company_id', $order->company_id)->where('id', $order->customer_id)->value('code'),
            'paid_at' => $order->paid_at?->toIso8601String(),
        ]);
    }

    /** Does any active hook of the company listen for this event - one cheap read, so a company without hooks pays nothing more */
    private static function heard(int $companyId, string $event): bool
    {
        try {
            return CompanyWebhook::query()->where('company_id', $companyId)->where('is_active', true)->get(['id', 'events'])
                ->contains(fn (CompanyWebhook $h) => in_array($event, (array) $h->events, true));
        } catch (\Throwable $e) {
            report($e);

            return false;
        }
    }

    /** @return array<string, mixed> */
    public static function booking(Appointment $appointment): array
    {
        return [
            'id' => $appointment->public_id,
            'state' => $appointment->state,
            'channel' => $appointment->channel,
            'source' => $appointment->web_source,
            'branch' => DB::table('branches')->where('company_id', $appointment->company_id)->where('id', $appointment->branch_id)->value('public_id'),
            'customer' => $appointment->customer_id !== null ? DB::table('customers')->where('company_id', $appointment->company_id)->where('id', $appointment->customer_id)->value('code') : null,
            'starts_at' => CarbonImmutable::parse((string) $appointment->getRawOriginal('starts_at'), 'UTC')->toIso8601String(),
            'ends_at' => CarbonImmutable::parse((string) $appointment->getRawOriginal('ends_at'), 'UTC')->toIso8601String(),
            'services' => DB::table('bw_appointment_lines as l')->join('bw_services as s', 's.id', '=', 'l.service_id')
                ->where('s.company_id', $appointment->company_id)->where('l.appointment_id', $appointment->id)->orderBy('l.starts_at')->pluck('s.public_id')->all(),
        ];
    }
}
