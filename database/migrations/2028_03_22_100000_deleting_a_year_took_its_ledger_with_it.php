<?php

declare(strict_types=1);

use App\Core\Support\SafeForeignKeys;
use Illuminate\Database\Migrations\Migration;

/** ⛔ খতিয়ান, নম্বরের সিরিজ আর সইয়ের প্রমাণ — অর্থবছর বা মানুষের সারি মুছলেও থাকে: CASCADE → RESTRICT, ডাটাবেস মোছাটাই থামায় ([[SafeForeignKeys::lock()]], ৩০ ডিসেম্বর ২০২৬)। ⓘ কোনো সারি বদলায় না। */
return new class extends Migration
{
    private const LINKS = [
        ['ledger_entries', 'financial_year_id', 'financial_years'],
        ['number_series', 'financial_year_id', 'financial_years'],
        ['approvals', 'requested_by', 'users'],
        ['approval_decisions', 'user_id', 'users'],
        ['sys_setting_changes', 'requested_by', 'users'],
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
