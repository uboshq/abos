<?php

declare(strict_types=1);

namespace App\Modules\Commerce\Services;

use App\Core\Contracts\OnlinePaymentGateways;
use App\Core\Contracts\OnlinePaymentRecheck;
use App\Core\Module\ModuleRegistry;
use App\Core\Services\MenuSwitches;
use App\Core\Services\SettingsService;
use App\Modules\Commerce\Models\OnlinePayment;
use App\Modules\Commerce\Models\PaymentGateway;
use App\Modules\Commerce\Payments\Verified;
use App\Modules\Sales\Services\CardClearing;
use Illuminate\Validation\ValidationException;

/**
 * The Commerce gateway engine lent to other modules ([[OnlinePaymentGateways]], Beauty deposits and pay links, 19 Dec 2026).
 *
 * The same drivers as the shop ([[OnlinePayments::driver()]]); the keys stay in commerce_gateways (encrypted) and never leave
 * this class. The caller keeps its own payment rows - the driver gets a throw-away OnlinePayment that is never saved.
 * Commerce switched off for the company = no gateway offered.
 */
final class CommerceGatewaysForOthers implements OnlinePaymentGateways, OnlinePaymentRecheck
{
    public function __construct(
        private readonly OnlinePayments $payments,
        private readonly ModuleRegistry $modules,
        private readonly MenuSwitches $switches,
        private readonly SettingsService $settings,
    ) {}

    public function choices(): array
    {
        if (! $this->commerceIsOn()) {
            return [];
        }

        return PaymentGateway::query()->where('is_active', true)->whereIn('gateway', OnlinePayments::DRIVERS)->orderBy('id')
            ->get(['id', 'gateway'])->map(fn (PaymentGateway $g) => ['id' => (int) $g->id, 'gateway' => (string) $g->gateway])->values()->all();
    }

    public function start(int $gatewayId, array $attempt, array $buyer, array $urls): array
    {
        $account = $this->account($gatewayId);
        $started = $this->payments->driver((string) $account->gateway)->start($account, $this->attempt($account, $attempt), $buyer, $urls);

        return ['redirect' => $started->redirectUrl, 'session_ref' => $started->sessionRef];
    }

    public function verify(int $gatewayId, array $attempt, array $input): array
    {
        $account = $this->account($gatewayId, activeOnly: false);
        $verified = $this->payments->driver((string) $account->gateway)->verify($account, $this->attempt($account, $attempt), $input);

        return $this->told($verified);
    }

    public function recheck(int $gatewayId, array $attempt): array
    {
        $account = $this->account($gatewayId, activeOnly: false);

        return $this->told($this->payments->driver((string) $account->gateway)->recheck($account, $this->attempt($account, $attempt)));
    }

    /** @return array{ok: bool, gateway_ref: ?string, amount: ?string, currency: ?string, reason: ?string, raw: array<string, mixed>, pending: bool} */
    private function told(Verified $verified): array
    {
        return [
            'ok' => $verified->ok,
            'gateway_ref' => $verified->gatewayRef,
            'amount' => $verified->amount,
            'currency' => $verified->currency,
            'reason' => $verified->reason,
            'raw' => $this->payments->clean($verified->raw),
            'pending' => $verified->pending,
        ];
    }

    public function moneyAccount(int $gatewayId): ?array
    {
        $method = PaymentGateway::query()->with('paymentMethod')->find($gatewayId)?->paymentMethod;

        if ($method === null) {
            return null;
        }

        $account = app(CardClearing::class)->accountFor($method) ?? (int) $method->account_id;

        return $account > 0 ? ['account_id' => $account, 'instrument' => (string) $method->code] : null;
    }

    private function account(int $gatewayId, bool $activeOnly = true): PaymentGateway
    {
        $account = PaymentGateway::query()->find($gatewayId);

        if ($account === null || ($activeOnly && (! $account->is_active || ! $this->commerceIsOn()))) {
            throw ValidationException::withMessages(['gateway' => __('commerce::payment.refuse.no_gateway')]);
        }

        return $account;
    }

    /** @param array{tran_id: string, amount: string, currency: string, session_ref?: ?string, gateway_ref?: ?string} $attempt */
    private function attempt(PaymentGateway $account, array $attempt): OnlinePayment
    {
        $payment = new OnlinePayment;
        $payment->forceFill([
            'company_id' => $account->company_id,
            'gateway_id' => $account->id,
            'gateway' => $account->gateway,
            'tran_id' => $attempt['tran_id'],
            'amount' => $attempt['amount'],
            'currency' => $attempt['currency'],
            'session_ref' => $attempt['session_ref'] ?? null,
            'gateway_ref' => $attempt['gateway_ref'] ?? null,
        ]);
        // never a Commerce row: the drivers only read it (no save in SslCommerz/Bkash/Nagad), the caller keeps its own row
        return $payment;
    }

    private function commerceIsOn(): bool
    {
        $module = $this->modules->get('commerce');

        return $module !== null && $this->switches->moduleIsOn($this->settings, $module);
    }
}
