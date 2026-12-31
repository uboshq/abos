<?php

declare(strict_types=1);

namespace App\Core\Contracts;

/**
 * Ask a gateway again about a payment whose buyer never came back (31 Dec 2026) - the server-to-server half of
 * [[OnlinePaymentGateways]], for the scheduled re-check of modules that keep their own payment rows.
 */
interface OnlinePaymentRecheck
{
    /**
     * `pending` = the gateway did not answer, or the payment is still open there: nothing is decided yet.
     *
     * @param  array{tran_id: string, amount: string, currency: string, session_ref: ?string, gateway_ref: ?string}  $attempt
     * @return array{ok: bool, gateway_ref: ?string, amount: ?string, currency: ?string, reason: ?string, raw: array<string, mixed>, pending: bool}
     */
    public function recheck(int $gatewayId, array $attempt): array;
}
