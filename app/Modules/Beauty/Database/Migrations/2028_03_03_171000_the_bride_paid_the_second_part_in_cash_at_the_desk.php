<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
 * ⭐ বিউটি — কিস্তির টাকা ডেস্কে (সারি 52, CO 19 ডিসেম্বর 2026): লিংক ছাড়া নগদ/কার্ড/MFS-এ নেওয়া কিস্তি —
 *   কখন, কে নিলেন, কোন রসিদে। ⓘ প্রতিটা ঘর নিজের hasColumn পাহারায়।
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('bw_quote_installments')) {
            return;
        }
        if (! Schema::hasColumn('bw_quote_installments', 'paid_at')) {
            Schema::table('bw_quote_installments', function (Blueprint $t): void {
                $t->timestamp('paid_at')->nullable();
            });
        }
        if (! Schema::hasColumn('bw_quote_installments', 'paid_by')) {
            Schema::table('bw_quote_installments', function (Blueprint $t): void {
                $t->foreignId('paid_by')->nullable()->constrained('users', 'id', 'bwqi_paid_by_fk')->nullOnDelete();
            });
        }
        if (! Schema::hasColumn('bw_quote_installments', 'receipt_voucher_id')) {
            Schema::table('bw_quote_installments', function (Blueprint $t): void {
                $t->unsignedBigInteger('receipt_voucher_id')->nullable();
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('bw_quote_installments', 'paid_by')) {
            Schema::table('bw_quote_installments', function (Blueprint $t): void {
                $t->dropForeign('bwqi_paid_by_fk');
                $t->dropColumn('paid_by');
            });
        }
        foreach (['paid_at', 'receipt_voucher_id'] as $col) {
            if (Schema::hasColumn('bw_quote_installments', $col)) {
                Schema::table('bw_quote_installments', fn (Blueprint $t) => $t->dropColumn($col));
            }
        }
    }
};
