<?php

declare(strict_types=1);

namespace App\Core\Contracts;

/**
 * Online payment gateways for any module that takes money on the web (Beauty deposits and pay links, 19 Dec 2026).
 *
 * One engine: the gateway accounts, their keys and their drivers (SSLCommerz, bKash, Nagad) live in Commerce; other modules
 * keep their own payment rows and talk to the gateways only through this contract (BoundariesTest). Without Commerce the
 * Core default ([[App\Core\Services\NoOnlinePaymentGateways]]) offers no gateway, so nothing asks for money online.
 *
 * Rules for every caller:
 *  1. the amount comes from the caller's own rows, never from the browser;
 *  2. a payment counts only after [[verify()]] says ok AND the amount and currency match the caller's row;
 *  3. one gateway transaction (gateway, gateway_ref) is booked once - the caller keeps that unique.
 */
interface OnlinePaymentGateways
{
    /**
     * Active gateway accounts of the current company.
     *
     * @return list<array{id: int, gateway: string}>
     */
    public function choices(): array;

    /**
     * Start a payment; returns where to send the buyer and the gateway's session reference.
     *
     * @param  array{tran_id: string, amount: string, currency: string}  $attempt
     * @param  array{name?: string, phone?: string, address?: string, area?: string, order_no?: string}  $buyer
     * @param  array{success: string, fail: string, cancel: string, ipn: string}  $urls
     * @return array{redirect: string, session_ref: ?string}
     */
    public function start(int $gatewayId, array $attempt, array $buyer, array $urls): array;

    /**
     * Ask the gateway (signature + server re-check) what really happened. Keys, tokens and card numbers are dropped from raw.
     *
     * @param  array{tran_id: string, amount: string, currency: string, session_ref: ?string, gateway_ref: ?string}  $attempt
     * @param  array<string, mixed>  $input  the return or IPN request fields
     * @return array{ok: bool, gateway_ref: ?string, amount: ?string, currency: ?string, reason: ?string, raw: array<string, mixed>, pending?: bool}
     *                                                                                                                                               pending = the gateway did not answer: nothing is decided, ask again later ([[OnlinePaymentRecheck]])
     */
    public function verify(int $gatewayId, array $attempt, array $input): array;

    /**
     * Where the money lands in the books for this gateway (the counter's card/MFS clearing account or the method's account).
     * The account is already checked here (ValidationException when it cannot take money): the caller posts to it as it is -
     * a clearing account is on purpose not a "money account", so asking that again would refuse every receipt.
     *
     * @return array{account_id: int, instrument: string}|null
     */
    public function moneyAccount(int $gatewayId): ?array;
}
