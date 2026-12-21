<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * ⭐ বিউটি — প্যাকেজের পণ্য-সারি বিলে খরচ হয় (CO, ১৯ ডিসেম্বর ২০২৬): প্যাকেজে "শ্যাম্পু ×২" থাকলে বিলের পণ্যের লাইনে "প্যাকেজ থেকে" বাছা যায়;
 *   লাইন শূন্য দামে, প্যাকেজের "p<id>" সারি কাটে বিল নিশ্চিত হলে ([[\App\Modules\Beauty\Services\BeautyCheckout::settle()]])।
 * - bw_prepaid_uses.product_id — কোন পণ্যে খরচ হলো (সেবার বদলে); উল্টালে সেই সারিই ফেরে।
 * - bw_bill_lines.prepaid_pick / prepaid_units / settle_failed_reason — বিলের পণ্যের লাইনে বাছা প্যাকেজ, কয় একক, আর কাটা আটকালে কারণ।
 * ⓘ প্রতিটা কলাম নিজের পাহারায়; শেষে যোগ (->after() নয়); FK নেই (খাতার সারি — পণ্য মুছলেও ইতিহাস থাকে)।
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('bw_prepaid_uses') && ! Schema::hasColumn('bw_prepaid_uses', 'product_id')) {
            Schema::table('bw_prepaid_uses', function (Blueprint $t): void {
                $t->unsignedBigInteger('product_id')->nullable();
            });
        }
        if (! Schema::hasTable('bw_bill_lines')) {
            return;
        }
        if (! Schema::hasColumn('bw_bill_lines', 'prepaid_pick')) {
            Schema::table('bw_bill_lines', function (Blueprint $t): void {
                $t->string('prepaid_pick', 40)->nullable();
            });
        }
        if (! Schema::hasColumn('bw_bill_lines', 'prepaid_units')) {
            Schema::table('bw_bill_lines', function (Blueprint $t): void {
                $t->unsignedInteger('prepaid_units')->nullable();
            });
        }
        if (! Schema::hasColumn('bw_bill_lines', 'settle_failed_reason')) {
            Schema::table('bw_bill_lines', function (Blueprint $t): void {
                $t->string('settle_failed_reason', 255)->nullable();
            });
        }
        if (! Schema::hasIndex('bw_bill_lines', 'bwbl_prepaid_pick_idx')) {
            Schema::table('bw_bill_lines', function (Blueprint $t): void {
                $t->index(['company_id', 'prepaid_pick'], 'bwbl_prepaid_pick_idx');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('bw_bill_lines')) {
            if (Schema::hasIndex('bw_bill_lines', 'bwbl_prepaid_pick_idx')) {
                /*
                 * ⛔ MySQL company_id-র বিদেশি চাবির জন্য এই সূচকটাই ধরে নেয় (প্রথম কলাম company_id) — একা ফেলতে গেলে
                 *   "1553 needed in a foreign key constraint" (Mac run rt21x, ২১ ডিসেম্বর ২০২৬: ফেরানোয় দুই টেস্ট ভাঙল)।
                 *   আগে company_id-র নিজের সূচক, তারপর এটা ফেলা ([[migration-guard-every-step]])।
                 */
                if (! Schema::hasIndex('bw_bill_lines', 'bwbl_company_only_idx')) {
                    Schema::table('bw_bill_lines', fn (Blueprint $t) => $t->index('company_id', 'bwbl_company_only_idx'));
                }
                Schema::table('bw_bill_lines', fn (Blueprint $t) => $t->dropIndex('bwbl_prepaid_pick_idx'));
            }
            foreach (['prepaid_pick', 'prepaid_units', 'settle_failed_reason'] as $col) {
                if (Schema::hasColumn('bw_bill_lines', $col)) {
                    Schema::table('bw_bill_lines', fn (Blueprint $t) => $t->dropColumn($col));
                }
            }
        }
        if (Schema::hasTable('bw_prepaid_uses') && Schema::hasColumn('bw_prepaid_uses', 'product_id')) {
            Schema::table('bw_prepaid_uses', fn (Blueprint $t) => $t->dropColumn('product_id'));
        }
    }
};
