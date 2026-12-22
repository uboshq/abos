<?php

declare(strict_types=1);

namespace App\Core\Services;

use App\Core\Contracts\PurchaseProposals;

/** ক্রয় মডিউল বন্ধ থাকলে — প্রস্তাব রাখার জায়গা নেই ([[PurchaseProposals]]) */
final class NoPurchaseProposals implements PurchaseProposals
{
    public function available(): bool
    {
        return false;
    }

    public function propose(array $lines, string $purpose, ?string $neededBy = null): array
    {
        throw new \LogicException('Purchase is not on — there is nowhere to propose a purchase.');
    }

    public function proposedByProduct(): array
    {
        return [];
    }
}
