<?php

declare(strict_types=1);

namespace App\Core\Services;

use App\Core\Contracts\GiftCardIssuer;
use LogicException;

/** No gift card module - nothing offers gift cards */
final class NoGiftCardIssuer implements GiftCardIssuer
{
    public function isAvailable(): bool
    {
        return false;
    }

    public function fromAdvance(int $customerId, string $amount, ?string $expiresOn, string $note): array
    {
        throw new LogicException('No gift cards: the gift card module is not installed.');
    }
}
