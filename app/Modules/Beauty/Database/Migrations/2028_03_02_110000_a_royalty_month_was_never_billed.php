<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * ⭐ বিউটি ফ্র্যাঞ্চাইজ — অনুমোদিত মাসের রয়্যালটি দুই খাতায় চালান হয়ে বসে: ফ্র্যাঞ্চাইজরের ভাউচার আর ফ্র্যাঞ্চাইজির ভাউচার
 *   ([[\App\Core\Engines\Settlement\SettlementEngine::invoiceRun()]])।
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('bw_royalty_runs', function (Blueprint $t) {
            if (! Schema::hasColumn('bw_royalty_runs', 'franchisor_voucher_id')) {
                $t->foreignId('franchisor_voucher_id')->nullable()->constrained('vouchers', 'id', 'bwfrr_our_voucher_fk')->nullOnDelete();
            }
            if (! Schema::hasColumn('bw_royalty_runs', 'franchisee_voucher_id')) {
                $t->foreignId('franchisee_voucher_id')->nullable()->constrained('vouchers', 'id', 'bwfrr_their_voucher_fk')->nullOnDelete();
            }
            if (! Schema::hasColumn('bw_royalty_runs', 'invoiced_at')) {
                $t->timestamp('invoiced_at')->nullable();
            }
        });
    }

    public function down(): void
    {
        Schema::table('bw_royalty_runs', function (Blueprint $t) {
            if (Schema::hasColumn('bw_royalty_runs', 'franchisor_voucher_id')) {
                $t->dropForeign('bwfrr_our_voucher_fk');
                $t->dropForeign('bwfrr_their_voucher_fk');
                $t->dropColumn(['franchisor_voucher_id', 'franchisee_voucher_id', 'invoiced_at']);
            }
        });
    }
};
