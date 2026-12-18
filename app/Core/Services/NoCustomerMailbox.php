<?php

declare(strict_types=1);

namespace App\Core\Services;

use App\Core\Contracts\CustomerMailbox;
use App\Models\User;
use LogicException;

/**
 * মেইল মডিউল নেই — কারো মেইলবক্স নেই ([[CustomerMailbox]])। ⛔ চুপচাপ "পাঠানো হল" নয়, ফেরায়।
 */
final class NoCustomerMailbox implements CustomerMailbox
{
    public function canSend(User $user): bool
    {
        return false;
    }

    public function send(User $user, string $to, string $subject, string $text, array $tracking = [], ?string $fromBox = null): string
    {
        throw new LogicException('Mail is not on in this company — the reply cannot go by email.');
    }

    public function sharedBoxes(): array
    {
        return [];
    }

    public function stopped(string $to): bool
    {
        return false;
    }

    public function canSendPromotions(): bool
    {
        return false;
    }

    public function sendPromotion(string $to, string $subject, string $text, string $source, array $tracking = []): ?string
    {
        throw new LogicException('Mail is not on in this company — the campaign cannot go by email.');
    }
}
