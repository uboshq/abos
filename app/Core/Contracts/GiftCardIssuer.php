<?php

declare(strict_types=1);

namespace App\Core\Contracts;

/**
 * Issue a gift card from money a customer already paid in (their advance on the books) - for modules that sell gift cards
 * online without knowing the gift card module (Beauty D5, 19 Dec 2026). The gift card module implements it; without it the
 * Core default ([[App\Core\Services\NoGiftCardIssuer]]) says unavailable, and nothing offers gift cards.
 *
 * Books (IFRS 15 - money taken before is a liability): debit the customer's receivable (their advance shrinks) / credit the
 * gift card liability. The caller makes sure the money came in first (a verified online payment, receipted as an advance).
 */
interface GiftCardIssuer
{
    /** The gift card module is here and switched on for the company */
    public function isAvailable(): bool;

    /**
     * A new card in the customer's name from their advance; the PIN comes back once (only its hash is kept).
     *
     * @return array{card_id: int, code: string, pin: string}
     */
    public function fromAdvance(int $customerId, string $amount, ?string $expiresOn, string $note): array;
}
