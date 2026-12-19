<?php

declare(strict_types=1);

namespace App\Modules\Supplier\Imports;

use App\Modules\Accounts\Imports\PartyOpeningDueImporter;
use App\Modules\Supplier\Models\Supplier;
use App\Modules\Supplier\Services\SupplierService;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/** ⭐ খাতায় থাকা সরবরাহকারীর পুরনো দেনা — প্রদেয়, ধরন মেনে খাত (MRG, ২১ ডিসেম্বর ২০২৬; [[PartyOpeningDueImporter]]) */
final class SupplierOpeningDueImporter extends PartyOpeningDueImporter
{
    /** ⛔ নতুন সরবরাহকারীর শুরুর দেনার একই চাবি ([[SupplierService::OPENING_KEY]]) */
    public static function requiredPermissions(): array
    {
        return [SupplierService::OPENING_KEY];
    }

    public static function label(): string
    {
        return 'accounts::opening_due.supplier_kind';
    }

    protected function partyClass(): string
    {
        return Supplier::class;
    }

    protected function partyType(): string
    {
        return Supplier::drillSourceType();
    }

    protected function post(Model $party, string $amount, ?Carbon $date): void
    {
        $this->openings->forPayable(
            Supplier::drillSourceType(),
            (int) $party->getKey(),
            (string) $party->getAttribute('code'),
            $amount,
            $date,
            branchId: $party->getAttribute('branch_id') === null ? null : (int) $party->getAttribute('branch_id'),
            // ⓘ পরিবহনকারী/হাম্মালি ঠিকাদারের নিজের দেনার ঘর — তৈরির পথের মতোই
            account: SupplierService::openingAccountFor($party->getAttribute('party_type_id')),
        );
    }
}
