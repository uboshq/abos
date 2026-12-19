<?php

declare(strict_types=1);

namespace App\Modules\Customer\Imports;

use App\Modules\Accounts\Imports\PartyOpeningDueImporter;
use App\Modules\Customer\Models\Customer;
use App\Modules\Customer\Services\CustomerService;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/** ⭐ খাতায় থাকা গ্রাহকের পুরনো বাকি — প্রাপ্য (MRG, ২১ ডিসেম্বর ২০২৬; [[PartyOpeningDueImporter]]) */
final class CustomerOpeningDueImporter extends PartyOpeningDueImporter
{
    /** ⛔ নতুন গ্রাহকের শুরুর জেরের একই চাবি ([[CustomerService::OPENING_KEY]]) */
    public static function requiredPermissions(): array
    {
        return [CustomerService::OPENING_KEY];
    }

    public static function label(): string
    {
        return 'accounts::opening_due.customer_kind';
    }

    protected function partyClass(): string
    {
        return Customer::class;
    }

    protected function partyType(): string
    {
        return Customer::drillSourceType();
    }

    protected function post(Model $party, string $amount, ?Carbon $date): void
    {
        $this->openings->forReceivable(
            Customer::drillSourceType(),
            (int) $party->getKey(),
            (string) $party->getAttribute('code'),
            $amount,
            $date,
            // ⓘ গ্রাহকের নিজের শাখায় — তৈরির পথের মতোই
            branchId: $party->getAttribute('branch_id') === null ? null : (int) $party->getAttribute('branch_id'),
        );
    }
}
