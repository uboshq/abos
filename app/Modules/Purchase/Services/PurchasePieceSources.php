<?php

declare(strict_types=1);

namespace App\Modules\Purchase\Services;

use App\Core\Contracts\PieceSources;
use App\Modules\Purchase\Models\PurchaseBill;
use App\Modules\Purchase\Models\PurchaseReceipt;

/** ⭐ [[PieceSources]]-এর ক্রয় বাস্তবায়ন — GRN বা কেনার বিল: সরবরাহকারী আর কাগজের নম্বর। */
final class PurchasePieceSources implements PieceSources
{
    public function sourceOf(string $type, int $id): ?array
    {
        $model = match ($type) {
            PurchaseReceipt::STOCK_SOURCE => PurchaseReceipt::class,
            PurchaseBill::STOCK_SOURCE => PurchaseBill::class,
            default => null,
        };
        if ($model === null) {
            return null;
        }

        $doc = $model::query()->with('supplier')->find($id);

        return $doc === null ? null : ['supplier' => (string) ($doc->supplier?->name() ?? ''), 'doc' => (string) $doc->document_no];
    }
}
