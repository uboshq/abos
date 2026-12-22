<?php

declare(strict_types=1);

namespace App\Modules\Purchase\Services;

use App\Core\Contracts\PurchaseProposals;
use App\Core\Support\DocumentStatus;
use App\Modules\Purchase\Models\PurchaseRequisition;
use App\Modules\Purchase\Models\PurchaseRequisitionLine;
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

    /** খোলা প্রস্তাব = খসড়া বা অনুমোদিত, এখনো ক্রয় আদেশে যায়নি (আদেশ হলে সেটা আদেশের "আসছে"-তে গোনা হয়) */
    public function proposedByProduct(): array
    {
        $open = PurchaseRequisition::query()
            ->whereIn('status', [DocumentStatus::DRAFT, DocumentStatus::CONFIRMED])
            ->whereNull('purchase_order_id')
            ->select('id');

        return PurchaseRequisitionLine::query()
            ->whereIn('purchase_requisition_id', $open)
            ->groupBy('product_id')
            ->selectRaw('product_id, SUM(qty) as qty')
            ->pluck('qty', 'product_id')
            ->map(fn ($q) => (string) $q)
            ->all();
    }
}
