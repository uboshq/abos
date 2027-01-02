<?php

declare(strict_types=1);

namespace App\Modules\Beauty\Services\Digital;

use App\Core\Contracts\OnlineMoneyBooks;
use App\Core\Contracts\OnlinePaymentGateways;
use App\Core\Contracts\OnlinePaymentRecheck;
use App\Core\Engines\Booking\BookingFlow;
use App\Core\Module\ModuleRegistry;
use App\Core\Services\MenuSwitches;
use App\Core\Services\SettingsService;
use App\Core\Services\SmsOutboxService;
use App\Core\Support\PaymentRecheckSteps;
use App\Modules\Beauty\Models\Appointment;
use App\Modules\Beauty\Models\BranchProfile;
use App\Modules\Beauty\Models\PayLink;
use App\Modules\Beauty\Models\SlotHold;
use App\Modules\Beauty\Models\WebOrder;
use App\Modules\Beauty\Models\WebPayment;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Throwable;

/**
 * Beauty digital D3 (19 Dec 2026) - deposits and pay links, through the one gateway engine ([[OnlinePaymentGateways]], Commerce's).
 *
 * - web deposit: `beauty.web_deposit_percent` of the booking's price (owner decision 19 Dec: default 0 = no deposit). Asked only
 *   when the company has a gateway; after the phone code the booking stays `requested` with its cells held, and the paid
 *   deposit confirms it ([[BookingFlow::move()]]). A clinical request never asks money online (staff confirm it first).
 * - pay link: staff send a link (deposit or the balance) by SMS; the buyer pays at the gateway.
 * - every try is a [[WebPayment]]; the amount is ours, never the browser's; it counts only when the gateway's answer is verified
 *   and the amount and currency match; (gateway, gateway_ref) is booked once; return and IPN together still book once.
 * - books on: a receipt voucher from the customer (an advance against the appointment), like Commerce's online payments.
 * - D5: a link may belong to a web order instead (package, membership, wallet, gift card - [[WebOrders]]); the paid order is
 *   fulfilled right after its receipt, from that advance.
 */
final class PayLinks
{
    /** extra hold for a booking that asks a deposit - time to pay at the gateway */
    public const PAY_MINUTES = 20;

    public const LINK_DAYS = 7;

    /** where the try's number goes in the return address - matches the route's pattern, so route() can build it */
    public const TRAN_SLOT = 'B000000ZZZZZZZZZZZZZZ';

    /** the paid deposit came after the booking's hold ran out - the time may be someone else's, staff call */
    public const HOLD_LAPSED = 'hold_lapsed';

    public function __construct(
        private readonly OnlinePaymentGateways $gateways,
        private readonly OnlineMoneyBooks $books,
        private readonly BookingFlow $flow,
        private readonly SettingsService $settings,
        private readonly SmsOutboxService $sms,
        private readonly ModuleRegistry $modules,
        private readonly MenuSwitches $switches,
    ) {}

    /** Does a web booking ask a deposit (percent above 0 and the company has a gateway) */
    public function asksDeposit(): bool
    {
        $percent = (string) $this->settings->get('beauty.web_deposit_percent', '0');

        return is_numeric($percent) && bccomp($percent, '0', 4) > 0 && $this->gateways->choices() !== [];
    }

    /** The web deposit for this price (0 when no deposit is asked) */
    public function depositFor(string $price): string
    {
        if (! $this->asksDeposit()) {
            return '0';
        }

        $percent = (string) $this->settings->get('beauty.web_deposit_percent', '0');

        $percent = bccomp($percent, '100', 4) > 0 ? '100' : $percent;

        return bcadd(bcdiv(bcmul($price, $percent, 8), '100', 8), '0.005', 2);
    }

    public function priceOf(Appointment $appointment): string
    {
        return (string) (DB::table('bw_appointment_lines')->where('company_id', $appointment->company_id)->where('appointment_id', $appointment->id)->selectRaw('COALESCE(SUM(price), 0) as s')->value('s') ?? '0');
    }

    /** What is still owed on the appointment (price - deposits and links paid) */
    public function balanceOf(Appointment $appointment): string
    {
        $left = bcsub($this->priceOf($appointment), (string) $appointment->deposit_paid, 4);

        return bccomp($left, '0', 4) > 0 ? $left : '0';
    }

    /**
     * Open a link; returns it with the plain token (shown once - only its hash is kept).
     *
     * @return array{0: PayLink, 1: string}
     */
    public function open(Appointment $appointment, string $purpose, string $amount, ?CarbonImmutable $expiresAt = null, ?int $by = null): array
    {
        if (! in_array($purpose, PayLink::PURPOSES, true) || ! is_numeric($amount) || bccomp($amount, '0', 4) <= 0) {
            throw ValidationException::withMessages(['amount' => __('beauty::pay.refuse.amount')]);
        }

        if ($appointment->customer_id === null || in_array($appointment->state, [BookingFlow::CANCELLED, BookingFlow::NO_SHOW, BookingFlow::RESCHEDULED], true)) {
            throw ValidationException::withMessages(['amount' => __('beauty::pay.refuse.closed')]);
        }

        if ($this->gateways->choices() === []) {
            throw ValidationException::withMessages(['amount' => __('beauty::pay.refuse.no_gateway')]);
        }

        $token = Str::random(40);
        $link = PayLink::query()->forceCreate([
            'company_id' => $appointment->company_id,
            'branch_id' => $appointment->branch_id,
            'appointment_id' => $appointment->id,
            'customer_id' => $appointment->customer_id,
            'purpose' => $purpose,
            'amount' => bcadd($amount, '0', 2),
            'currency' => $this->currencyOf($appointment),
            'token_hash' => hash('sha256', $token),
            // a datetime column keeps the wall clock it is given: a UTC time (the slot hold's) must be turned to the app's
            // own zone first, or the link would live hours past its hold (UTC+6 read as Dhaka)
            'expires_at' => $expiresAt?->setTimezone((string) config('app.timezone')) ?? CarbonImmutable::now()->addDays(self::LINK_DAYS),
            'created_by' => $by,
        ]);

        return [$link, $token];
    }

    /**
     * D5 - the link for a web order (the order's total, ours); returns it with the plain token (shown once).
     *
     * @return array{0: PayLink, 1: string}
     */
    public function openForOrder(WebOrder $order, string $purpose = PayLink::ORDER, ?CarbonImmutable $expiresAt = null): array
    {
        if ($this->gateways->choices() === []) {
            throw ValidationException::withMessages(['amount' => __('beauty::pay.refuse.no_gateway')]);
        }

        $token = Str::random(40);
        $link = PayLink::query()->forceCreate([
            'company_id' => $order->company_id,
            'branch_id' => $order->branch_id,
            'appointment_id' => null,
            'web_order_id' => $order->id,
            'customer_id' => $order->customer_id,
            'purpose' => in_array($purpose, [PayLink::ORDER, PayLink::MEMBERSHIP], true) ? $purpose : PayLink::ORDER,
            'amount' => bcadd((string) $order->total, '0', 2),
            'currency' => $this->currencyFor((int) $order->branch_id),
            'token_hash' => hash('sha256', $token),
            'expires_at' => $expiresAt?->setTimezone((string) config('app.timezone')) ?? CarbonImmutable::now()->addDays(2),
        ]);

        return [$link, $token];
    }

    /** Staff send a link by SMS (deposit or balance); returns the URL */
    public function send(Appointment $appointment, string $purpose, string $amount, string $phone, ?int $by): string
    {
        [, $token] = $this->open($appointment, $purpose, $amount, null, $by);
        $url = route('beauty.public.pay', $token);
        $this->sms->queue($phone, __('beauty::pay.sms_link', ['amount' => bcadd($amount, '0', 2), 'url' => $url]), 'beauty_pay_link', (int) $appointment->id);

        return $url;
    }

    /** The link for a token, any company (the public page sets the company from it) */
    public function forToken(string $token): ?PayLink
    {
        if (preg_match('/^[A-Za-z0-9]{40}$/', $token) !== 1) {
            return null;
        }

        return PayLink::acrossAllCompanies()->where('token_hash', hash('sha256', $token))->first();
    }

    /**
     * Start a try at a gateway; returns the gateway page to send the buyer to.
     *
     * @param  array{success: string, fail: string, cancel: string, ipn: string}  $urls  with [[TRAN_SLOT]] where the try's number goes
     */
    public function start(PayLink $link, int $gatewayId, array $urls): string
    {
        if (! in_array($gatewayId, array_column($this->gateways->choices(), 'id'), true)) {
            throw ValidationException::withMessages(['gateway' => __('beauty::pay.refuse.no_gateway')]);
        }

        $payment = DB::transaction(function () use ($link, $gatewayId): WebPayment {
            $fresh = PayLink::query()->lockForUpdate()->findOrFail($link->id);

            if (! $fresh->isOpen()) {
                throw ValidationException::withMessages(['gateway' => __('beauty::pay.refuse.closed')]);
            }

            return WebPayment::query()->forceCreate([
                'company_id' => $fresh->company_id,
                'pay_link_id' => $fresh->id,
                'gateway_id' => $gatewayId,
                'gateway' => (string) collect($this->gateways->choices())->firstWhere('id', $gatewayId)['gateway'],
                'amount' => (string) $fresh->amount,
                'currency' => (string) $fresh->currency,
                'status' => WebPayment::STARTED,
                // under 30 letters and digits only (SSLCommerz)
                'tran_id' => 'B'.now()->format('ymd').Str::upper(Str::random(13)),
            ]);
        });

        $customer = $link->customer_id !== null ? DB::table('customers')->where('company_id', $link->company_id)->where('id', $link->customer_id)->first(['name_en', 'phone']) : null;
        $what = $link->appointment_id !== null
            ? 'Booking '.Str::upper(Str::substr((string) Appointment::query()->whereKey($link->appointment_id)->value('public_id'), 0, 8))
            : 'Order '.Str::upper(Str::substr((string) WebOrder::query()->whereKey($link->web_order_id)->value('public_id'), 0, 8));
        $started = $this->gateways->start($gatewayId, ['tran_id' => $payment->tran_id, 'amount' => (string) $payment->amount, 'currency' => (string) $payment->currency], [
            'name' => (string) ($customer->name_en ?? ''),
            'phone' => (string) ($customer->phone ?? ''),
            'order_no' => $what,
        ], array_map(fn (string $u) => str_replace(self::TRAN_SLOT, $payment->tran_id, $u), $urls));

        $payment->forceFill(['session_ref' => $started['session_ref']])->save();

        return $started['redirect'];
    }

    /** The try for a gateway's transaction number, any company */
    public function forTran(string $tran): ?WebPayment
    {
        if (preg_match('/^B[0-9]{6}[A-Z0-9]{13,14}$/', $tran) !== 1) {
            return null;
        }

        return WebPayment::acrossAllCompanies()->where('tran_id', $tran)->first();
    }

    /**
     * Return or IPN: verified at the gateway, booked once. Returns the try (with its status).
     *
     * @param  array<string, mixed>  $input
     */
    public function complete(WebPayment $payment, array $input): WebPayment
    {
        if ($payment->status === WebPayment::PAID) {
            // a paid deposit whose booking did not confirm: the next return or IPN asks again (the flow confirms once)
            if ($payment->confirm_failed_reason !== null) {
                $this->confirmIfDue($payment, true);
            }

            return $payment->fresh() ?? $payment;
        }

        // the gateway is asked outside the lock - a slow network does not hold the row
        $answer = $this->gateways->verify((int) $payment->gateway_id, $this->attemptOf($payment), $input);

        // the gateway did not answer: the money may be taken, so the try stays open and is asked about later
        return ($answer['pending'] ?? false) ? $this->keepWaiting($payment, $answer) : $this->settle($payment, $answer);
    }

    /**
     * The guest paid and never came back, or the gateway's answer was lost: ask the gateway's server again
     * ([[PaymentRecheckSteps]]). Failed tries too (a forged return can fail a try whose money is real); not the ones staff
     * must settle by hand (another amount, a gateway number already booked).
     *
     * @return array{0: int, 1: int} asked, found paid
     */
    public function recheckDue(int $limit = 100): array
    {
        $rows = PaymentRecheckSteps::due(WebPayment::query())->whereIn('status', [WebPayment::STARTED, WebPayment::FAILED])
            ->where(fn (Builder $q) => $q->whereNull('failed_reason')->orWhere(fn (Builder $w) => $w
                ->where('failed_reason', 'not like', 'amount_mismatch%')->where('failed_reason', 'not like', 'duplicate%')))
            ->orderBy('id')->limit($limit)->get();
        $asked = 0;
        $paid = 0;

        foreach ($rows as $row) {
            $step = (int) $row->rechecks;

            if (! PaymentRecheckSteps::claim(WebPayment::query()->whereKey($row->id), $step)) {
                continue;
            }

            $asked++;

            try {
                $answer = app(OnlinePaymentRecheck::class)->recheck((int) $row->gateway_id, $this->attemptOf($row));
                $after = $answer['pending'] && ! PaymentRecheckSteps::isLast($step) ? $this->keepWaiting($row, $answer) : $this->settle($row, $answer);
                $paid += $after->status === WebPayment::PAID ? 1 : 0;
            } catch (Throwable $e) {
                report($e);
            }
        }

        return [$asked, $paid];
    }

    /** @return array{tran_id: string, amount: string, currency: string, session_ref: ?string, gateway_ref: ?string} */
    private function attemptOf(WebPayment $payment): array
    {
        return [
            'tran_id' => (string) $payment->tran_id, 'amount' => (string) $payment->amount, 'currency' => (string) $payment->currency,
            'session_ref' => $payment->session_ref, 'gateway_ref' => $payment->gateway_ref,
        ];
    }

    /** @param array{reason: ?string} $answer */
    private function keepWaiting(WebPayment $payment, array $answer): WebPayment
    {
        if (str_ends_with((string) $answer['reason'], 'no_answer') || $answer['reason'] === 'validator_down') {
            WebPayment::query()->whereKey($payment->id)->where('status', WebPayment::STARTED)
                ->update(['failed_reason' => PaymentRecheckSteps::WAITING.$answer['reason']]);
        }

        return $payment->fresh() ?? $payment;
    }

    /** @param array{ok: bool, gateway_ref: ?string, amount: ?string, currency: ?string, reason: ?string, raw: array<string, mixed>, pending?: bool} $answer */
    private function settle(WebPayment $payment, array $answer): WebPayment
    {
        [$fresh, $newlyPaid] = DB::transaction(function () use ($payment, $answer): array {
            $fresh = WebPayment::query()->lockForUpdate()->findOrFail($payment->id);

            if ($fresh->status === WebPayment::PAID) {
                return [$fresh, false];
            }

            if (! $answer['ok'] || ! $this->sameMoney($fresh, $answer)) {
                // only a started try fails; real money arriving later (IPN) still counts
                if ($fresh->status === WebPayment::STARTED) {
                    $fresh->update([
                        'status' => WebPayment::FAILED,
                        'failed_reason' => mb_substr($answer['ok']
                            ? 'amount_mismatch: '.trim((string) $answer['amount']).' '.trim((string) $answer['currency'])
                            : (string) ($answer['reason'] ?? 'not_paid'), 0, 255),
                        'raw' => $answer['raw'],
                    ]);
                }

                return [$fresh, false];
            }

            // an empty gateway number is not a number: it never matches another try (where null = every try without one)
            $gatewayRef = trim((string) ($answer['gateway_ref'] ?? ''));
            $gatewayRef = $gatewayRef === '' ? null : $gatewayRef;

            if ($gatewayRef !== null && WebPayment::query()->where('gateway', $fresh->gateway)->where('gateway_ref', $gatewayRef)->whereKeyNot($fresh->id)->exists()) {
                $fresh->update(['status' => WebPayment::FAILED, 'failed_reason' => 'duplicate_gateway_ref']);

                return [$fresh, false];
            }

            $link = PayLink::query()->lockForUpdate()->findOrFail($fresh->pay_link_id);
            $appointment = $link->appointment_id !== null ? Appointment::query()->lockForUpdate()->findOrFail($link->appointment_id) : null;

            $fresh->update([
                'status' => WebPayment::PAID,
                'gateway_ref' => $gatewayRef,
                // the money is real even when the link was already paid by another try - staff see it and refund
                'failed_reason' => $link->paid_at !== null ? 'link_already_paid' : null,
                'raw' => $answer['raw'],
                'paid_at' => now(),
            ]);

            if ($link->paid_at === null) {
                $link->update(['paid_at' => now()]);
                $appointment?->forceFill(['deposit_paid' => bcadd((string) $appointment->deposit_paid, (string) $fresh->amount, 4)])->save();

                if ($link->web_order_id !== null) {
                    WebOrder::query()->whereKey($link->web_order_id)->whereNull('paid_at')->update(['state' => WebOrder::PAID, 'paid_at' => now()]);
                }
            }

            return [$fresh, true];
        });

        if ($newlyPaid) {
            $this->book($fresh);
            $this->confirmIfDue($fresh);
            $this->fulfilIfOrder($fresh);
        }

        return $fresh;
    }

    /** Books on: a receipt voucher from the customer. A failure keeps the payment row with its reason; staff book it again. */
    public function book(WebPayment $payment): ?Model
    {
        if ($payment->status !== WebPayment::PAID || $payment->receipt_voucher_id !== null || ! $this->booksAreOn()) {
            return null;
        }

        try {
            return DB::transaction(function () use ($payment): ?Model {
                $fresh = WebPayment::query()->lockForUpdate()->findOrFail($payment->id);
                $link = PayLink::query()->findOrFail($fresh->pay_link_id);
                $money = $this->gateways->moneyAccount((int) $fresh->gateway_id);

                if ($fresh->receipt_voucher_id !== null || $link->customer_id === null) {
                    return null;
                }

                if ($money === null) {
                    throw ValidationException::withMessages(['gateway' => __('beauty::pay.refuse.no_money_account')]);
                }

                // ⓘ the account is already checked by the gateway engine ([[OnlinePaymentGateways::moneyAccount()]])
                $voucher = $this->books->receipt([
                    'trx_date' => ($fresh->paid_at ?? now())->toDateString(),
                    'branch_id' => $link->branch_id,
                    'party_type' => 'customer',
                    'party_id' => $link->customer_id,
                    'instrument' => $money['instrument'],
                    'instrument_no' => $fresh->gateway_ref,
                ], $money['account_id'], (string) $fresh->amount, __('beauty::pay.narration', ['purpose' => __('beauty::pay.purpose.'.$link->purpose), 'gateway' => $fresh->gateway, 'ref' => $fresh->gateway_ref]));

                $fresh->update(['receipt_voucher_id' => $voucher->getKey()]);

                return $voucher;
            });
        } catch (Throwable $e) {
            report($e);
            $payment->forceFill(['failed_reason' => mb_substr('books: '.$e->getMessage(), 0, 255)])->saveQuietly();

            return null;
        }
    }

    /** Is a web deposit still owed before this booking is confirmed */
    public function depositOwed(Appointment $appointment): bool
    {
        return bccomp((string) $appointment->deposit_due, '0', 4) > 0 && bccomp((string) $appointment->deposit_paid, (string) $appointment->deposit_due, 4) < 0;
    }

    public function holdLapsed(Appointment $appointment): bool
    {
        // a class seat holds no cells (the class's own booking holds the staff and room): it lapsed only when it was released
        if ($appointment->class_session_id !== null) {
            return $appointment->state === BookingFlow::CANCELLED;
        }

        $lines = DB::table('bw_appointment_lines')->where('company_id', $appointment->company_id)->where('appointment_id', $appointment->id)->get(['id', 'professional_id']);

        if (SlotHold::query()->whereIn('appointment_line_id', $lines->pluck('id'))->whereNotNull('expires_at')->where('expires_at', '<=', now()->utc())->exists()) {
            return true;
        }

        // the lapsed cells were swept by a newer booking of the same time ([[BeautyBookingStore::sweepLapsed()]]): no holds left at all
        return $lines->whereNotNull('professional_id')->isNotEmpty() && ! SlotHold::query()->whereIn('appointment_line_id', $lines->pluck('id'))->exists();
    }

    /**
     * The paid web deposit confirms the held booking - unless its hold lapsed (the time may be someone else's: staff call).
     * Runs after the money is booked, so a refusal or an error never undoes the payment: the reason stays on the paid try
     * (confirm_failed_reason), is reported, shows at the desk ([[confirmTrouble()]]), and the next return or IPN asks again.
     * The try is locked while asking, so two IPNs together confirm once; a booking already past requested clears the reason.
     */
    private function confirmIfDue(WebPayment $payment, bool $again = false): void
    {
        DB::transaction(function () use ($payment, $again): void {
            $fresh = WebPayment::query()->lockForUpdate()->findOrFail($payment->id);

            if ($again && $fresh->confirm_failed_reason === null) {
                return;
            }

            try {
                $why = DB::transaction(fn (): ?string => $this->confirmNow($fresh));
            } catch (Throwable $e) {
                report($e);
                $why = 'confirm: '.($e instanceof ValidationException ? implode(' ', Arr::flatten($e->errors())) : $e->getMessage());
            }

            $why = $why === null ? null : mb_substr($why, 0, 255);

            if ($fresh->confirm_failed_reason !== $why) {
                $fresh->forceFill(['confirm_failed_reason' => $why])->saveQuietly();
            }
        });
    }

    /** @return ?string why a paid deposit left its booking unconfirmed (null = confirmed now, or nothing to confirm) */
    private function confirmNow(WebPayment $payment): ?string
    {
        $link = PayLink::query()->findOrFail($payment->pay_link_id);

        if ($link->appointment_id === null || $link->purpose !== PayLink::DEPOSIT || $payment->failed_reason === 'link_already_paid') {
            return null;
        }

        $appointment = Appointment::query()->lockForUpdate()->findOrFail($link->appointment_id);

        if ($appointment->state !== BookingFlow::REQUESTED || $appointment->customer_id === null
            || $this->depositOwed($appointment) || app(WebBookings::class)->requestOnly($appointment)) {
            return null;
        }

        if ($this->holdLapsed($appointment)) {
            return self::HOLD_LAPSED;
        }

        $this->flow->move((int) $appointment->id, BookingFlow::CONFIRMED, null, 'web: deposit paid');

        return null;
    }

    /** Why a paid web deposit left this booking unconfirmed (for the desk), or null */
    public function confirmTrouble(int $appointmentId): ?string
    {
        // staff confirmed or cancelled it since: nothing left to say
        if (Appointment::query()->whereKey($appointmentId)->value('state') !== BookingFlow::REQUESTED) {
            return null;
        }

        $reason = WebPayment::query()->where('status', WebPayment::PAID)->whereNotNull('confirm_failed_reason')
            ->whereIn('pay_link_id', PayLink::query()->where('appointment_id', $appointmentId)->select('id'))
            ->latest('id')->value('confirm_failed_reason');

        return $reason === null ? null : (string) $reason;
    }

    /** D5 - a paid web order is fulfilled from the advance its receipt just made (failures stay on the order for staff) */
    private function fulfilIfOrder(WebPayment $payment): void
    {
        $orderId = PayLink::query()->whereKey($payment->pay_link_id)->value('web_order_id');

        if ($orderId !== null && $payment->failed_reason !== 'link_already_paid') {
            $order = WebOrder::query()->findOrFail($orderId);
            BeautyWebhooks::orderPaid($order);
            app(WebOrders::class)->fulfil($order);
        }
    }

    /** @param array{amount: ?string, currency: ?string} $answer */
    private function sameMoney(WebPayment $payment, array $answer): bool
    {
        return $answer['amount'] !== null && is_numeric($answer['amount'])
            && bccomp(bcadd($answer['amount'], '0', 2), bcadd((string) $payment->amount, '0', 2), 2) === 0
            && trim((string) $answer['currency']) !== ''
            && strtoupper(trim((string) $answer['currency'])) === strtoupper((string) $payment->currency);
    }

    private function currencyOf(Appointment $appointment): string
    {
        return $this->currencyFor((int) $appointment->branch_id);
    }

    private function currencyFor(int $branchId): string
    {
        $currency = (string) (BranchProfile::query()->where('branch_id', $branchId)->value('currency') ?: 'BDT');

        return preg_match('/^[A-Z]{3}$/', $currency) === 1 ? $currency : 'BDT';
    }

    private function booksAreOn(): bool
    {
        $module = $this->modules->get('accounts');

        return $module !== null && $this->switches->moduleIsOn($this->settings, $module) && $this->books->isAvailable();
    }
}
