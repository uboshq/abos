<?php

declare(strict_types=1);

namespace App\Modules\Purchase\Services;

use App\Core\Contracts\PurchaseProposals;
use Illuminate\Support\Facades\Route;

/** ⭐ অন্য মডিউলের ক্রয়ের প্রস্তাব — খসড়া চাহিদাপত্র, অনুমোদন আর আদেশ ক্রয়ের নিজের পথে ([[PurchaseProposals]]) */
final class PurchaseRequisitionProposals implements PurchaseProposals
{
    public function __construct(private readonly PurchaseRequisitionService $requisitions) {}

    public function available(): bool
    {
        return (bool) auth()->user()?->can('purchase.requisition.create');
    }

    public function propose(array $lines, string $purpose, ?string $neededBy = null): array
    {
        $pr = $this->requisitions->create(['needed_by' => $neededBy, 'purpose' => mb_substr($purpose, 0, 250)], $lines);

        return ['no' => (string) $pr->document_no, 'url' => Route::has('purchase.requisition.show') ? route('purchase.requisition.show', $pr) : null];
    }
}
