<?php

declare(strict_types=1);

namespace App\Core\Services;

use App\Core\Contracts\CustomerQuotations;
use Illuminate\Database\Eloquent\Model;
use LogicException;

/** বিক্রয় বন্ধ — কোটেশন নেই; উত্তর বা আদেশ চাইলে না ([[CustomerQuotations]]) */
final class NoCustomerQuotations implements CustomerQuotations
{
    public function find(int $id, array $with = []): ?Model
    {
        return null;
    }

    public function findForGuest(int $id, array $with = []): ?Model
    {
        return null;
    }

    public function findAcrossBranches(int $id, bool $lock = false): ?Model
    {
        return null;
    }

    public function isOpen(Model $quotation): bool
    {
        return false;
    }

    public function isExpired(Model $quotation): bool
    {
        return true;
    }

    public function isAccepted(Model $quotation): bool
    {
        return false;
    }

    public function accept(Model $quotation, string $note): void
    {
        throw new LogicException('Sales is off — a quotation cannot be answered.');
    }

    public function reject(Model $quotation, string $note): void
    {
        throw new LogicException('Sales is off — a quotation cannot be answered.');
    }

    public function orderOf(Model $quotation): int
    {
        throw new LogicException('Sales is off — a quotation cannot become an order.');
    }
}
