<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * ⭐ লিড একটা শাখার (CO-র সিদ্ধান্ত, ১৯ ডিসেম্বর ২০২৬ — মালিকের নিয়ম: হেডারের শাখা সবকিছু ছাঁকে, আর একই মানুষ শাখাপিছু আলাদা খাতা)।
 *
 *  - sal_leads.branch_id: আগে ছিল না — লিড গোটা কোম্পানির ছিল, অন্য শাখার কর্মীও দেখতেন।
 *  - পুরনো লিড: জায়গার (mdm_locations) শাখা; জায়গা নেই বা জায়গা সব শাখার হলে কোম্পানির মূল শাখা
 *    ([[Company::defaultBranch()]]-এর একই নিয়ম: is_default, নইলে প্রথম চালু শাখা)।
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('sal_leads', 'branch_id')) {
            Schema::table('sal_leads', function (Blueprint $table) {
                $table->foreignId('branch_id')->nullable()->after('company_id')
                    ->constrained('branches', 'id', 'sal_leads_branch_fk')->restrictOnDelete();
                $table->index(['company_id', 'branch_id'], 'sal_leads_branch_ix');
            });
        }

        DB::table('sal_leads as l')->join('mdm_locations as p', 'p.id', '=', 'l.location_id')
            ->whereNull('l.branch_id')->whereNotNull('p.branch_id')->whereColumn('p.company_id', 'l.company_id')
            ->update(['l.branch_id' => DB::raw('p.branch_id')]);

        foreach (DB::table('sal_leads')->whereNull('branch_id')->distinct()->pluck('company_id') as $companyId) {
            $main = DB::table('branches')->where('company_id', $companyId)->where('is_default', true)->value('id')
                ?? DB::table('branches')->where('company_id', $companyId)->where('is_active', true)->orderBy('id')->value('id');

            if ($main !== null) {
                DB::table('sal_leads')->where('company_id', $companyId)->whereNull('branch_id')->update(['branch_id' => $main]);
            }
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('sal_leads', 'branch_id')) {
            Schema::table('sal_leads', function (Blueprint $table) {
                $table->dropForeign('sal_leads_branch_fk');
                $table->dropIndex('sal_leads_branch_ix');
                $table->dropColumn('branch_id');
            });
        }
    }
};
