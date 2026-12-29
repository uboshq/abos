<?php

declare(strict_types=1);

use App\Core\Support\SafeForeignKeys;
use Illuminate\Database\Migrations\Migration;

/** ⛔ ভাউচার, টাকা স্থানান্তর, নগদ গণনা, ব্যাংক মিলকরণ, সম্পদ আর ঋণের সারি — অর্থবছর, খাত, ক্যাশ বাক্স, সম্পদ বা ঋণ মুছলেও থাকে: CASCADE → RESTRICT, ডাটাবেস মোছাটাই থামায় ([[SafeForeignKeys::lock()]], ৩০ ডিসেম্বর ২০২৬)। ⓘ কোনো সারি বদলায় না। */
return new class extends Migration
{
    private const LINKS = [
        ['vouchers', 'financial_year_id', 'financial_years'],
        ['money_transfers', 'financial_year_id', 'financial_years'],
        ['cash_counts', 'financial_year_id', 'financial_years'],
        ['cash_counts', 'cash_till_id', 'cash_tills'],
        ['acc_bank_reconciliations', 'bank_account_id', 'accounts'],
        ['acc_bank_statement_lines', 'bank_account_id', 'accounts'],
        ['acc_loan_instalments', 'loan_id', 'acc_loans'],
        ['acc_loan_movements', 'loan_id', 'acc_loans'],
        ['acc_asset_acknowledgements', 'fixed_asset_id', 'acc_fixed_assets'],
        ['acc_asset_cost_parts', 'fixed_asset_id', 'acc_fixed_assets'],
        ['acc_asset_estimate_changes', 'fixed_asset_id', 'acc_fixed_assets'],
        ['acc_asset_events', 'fixed_asset_id', 'acc_fixed_assets'],
        ['acc_asset_tax_years', 'fixed_asset_id', 'acc_fixed_assets'],
        ['acc_asset_usages', 'fixed_asset_id', 'acc_fixed_assets'],
        ['acc_asset_verification_lines', 'fixed_asset_id', 'acc_fixed_assets'],
        ['acc_asset_transfers', 'asset_id', 'acc_fixed_assets'],
        ['acc_depreciation_entries', 'fixed_asset_id', 'acc_fixed_assets'],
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
