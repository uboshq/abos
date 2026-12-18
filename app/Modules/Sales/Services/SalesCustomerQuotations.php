<?php

declare(strict_types=1);

namespace App\Modules\Sales\Services;

use App\Core\Contracts\CustomerQuotations;
use App\Modules\Sales\Models\SalesQuotation;
use Illuminate\Database\Eloquent\Model;
use InvalidArgumentException;

/** বিক্রির কোটেশন, CRM-এর জন্য — রাজি/না আর আদেশ [[SalesQuotationService]]-এই ([[CustomerQuotations]], CRM রিভিউ ৫) */
final class SalesCustomerQuotations implements CustomerQuotations
{
    public function __construct(private readonly SalesQuotationService $quotations) {}

    public function find(int $id, array $with = []): ?Model
    {
        return SalesQuotation::query()->with($with)->find($id);
    }

    public function findForGuest(int $id, array $with = []): ?Model
    {
        return SalesQuotation::query()->withoutGlobalScopes()->with($with)->find($id);
    }

    public function findAcrossBranches(int $id, bool $lock = false): ?Model
    {
        return SalesQuotation::acrossBranches()->whereKey($id)->when($lock, fn ($q) => $q->lockForUpdate())->first();
    }

    public function isOpen(Model $quotation): bool
    {
        return in_array($this->own($quotation)->status, [SalesQuotation::APPROVED, SalesQuotation::SENT], true);
    }

    public function isExpired(Model $quotation): bool
    {
        return $this->own($quotation)->isExpired();
    }

    public function isAccepted(Model $quotation): bool
    {
        return $this->own($quotation)->status === SalesQuotation::ACCEPTED;
    }

    public function accept(Model $quotation, string $note): void
    {
        $this->quotations->accept($this->own($quotation), $note);
    }

    public function reject(Model $quotation, string $note): void
    {
        $this->quotations->reject($this->own($quotation), $note);
    }

    public function orderOf(Model $quotation): int
    {
        $own = $this->own($quotation);

        return $own->sales_order_id !== null ? (int) $own->sales_order_id : (int) $this->quotations->convert($own)->getKey();
    }

    private function own(Model $quotation): SalesQuotation
    {
        if (! $quotation instanceof SalesQuotation) {
            throw new InvalidArgumentException('Not a sales quotation.');
        }

        return $quotation;
    }
}
