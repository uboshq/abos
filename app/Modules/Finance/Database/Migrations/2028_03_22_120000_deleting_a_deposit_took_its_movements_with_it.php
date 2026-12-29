<?php

declare(strict_types=1);

use App\Core\Support\SafeForeignKeys;
use Illuminate\Database\Migrations\Migration;

/** ⛔ আমানত, ব্যাংক সুবিধা, হাতের ঋণ, বিমা আর ভাড়ার টাকার সারি — মূল হিসাবটা মুছলেও থাকে: CASCADE → RESTRICT, ডাটাবেস মোছাটাই থামায় ([[SafeForeignKeys::lock()]], ৩০ ডিসেম্বর ২০২৬)। ⓘ কোনো সারি বদলায় না। */
return new class extends Migration
{
    private const LINKS = [
        ['fin_facility_statements', 'bank_facility_id', 'fin_bank_facilities'],
        ['fin_interest_accruals', 'bank_facility_id', 'fin_bank_facilities'],
        ['fin_deposit_accruals', 'deposit_id', 'fin_deposits'],
        ['fin_deposit_movements', 'deposit_id', 'fin_deposits'],
        ['fin_hand_loan_movements', 'account_id', 'fin_hand_loan_accounts'],
        ['fin_insurance_claims', 'policy_id', 'fin_insurance_policies'],
        ['fin_insurance_premiums', 'policy_id', 'fin_insurance_policies'],
        ['fin_insurance_prepayments', 'policy_id', 'fin_insurance_policies'],
        ['fin_rental_accruals', 'rental_contract_id', 'fin_rental_contracts'],
        ['fin_rental_adjustments', 'rental_contract_id', 'fin_rental_contracts'],
        ['fin_tenancy_charges', 'tenancy_id', 'fin_tenancies'],
        ['fin_tenancy_moves', 'tenancy_id', 'fin_tenancies'],
    ];

    public function up(): void
    {
        SafeForeignKeys::lock(self::LINKS);
    }

    public function down(): void
    {
        SafeForeignKeys::unlock(self::LINKS);
    }
};
