<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * ⭐ বিউটি কমিশন (Tab2-এর review, CO ১৯ ডিসেম্বর): বেতনের খসড়ায় যে সারিগুলো payslip-এ উঠল, তাদের গায়ে খসড়ার দাগ
 *   (payroll_hold = "<employee>:<YYYY-MM>")। নিশ্চিত হলে কেবল দাগওয়ালা সারি paid — খসড়ার পরে অনুমোদিত সারি পরের বেতনের জন্য খোলা থাকে।
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('bw_commission_lines', 'payroll_hold')) {
            Schema::table('bw_commission_lines', function (Blueprint $t): void {
                $t->string('payroll_hold', 40)->nullable();
            });
        }
        if (! Schema::hasIndex('bw_commission_lines', 'bwcml_payroll_hold')) {
            Schema::table('bw_commission_lines', function (Blueprint $t): void {
                $t->index(['company_id', 'payroll_hold'], 'bwcml_payroll_hold');
            });
        }
    }

    public function down(): void
    {
        Schema::table('bw_commission_lines', function (Blueprint $t) {
            if (Schema::hasColumn('bw_commission_lines', 'payroll_hold')) {
                $t->dropIndex('bwcml_payroll_hold');
                $t->dropColumn('payroll_hold');
            }
        });
    }
};
