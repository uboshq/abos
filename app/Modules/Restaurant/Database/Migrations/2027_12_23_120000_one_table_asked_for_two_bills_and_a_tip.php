<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * ⭐ এক টেবিলে দুই বিল আর টিপ — রেস্টুরেন্টের নিজের কাউন্টার (মালিক, ২২ ডিসেম্বর ২০২৬, সিদ্ধান্ত ৪ ক)।
 * ⓘ `split_of_id` — কোন অর্ডার থেকে পদ ভাগ করে আলাদা হলো; `tip_amount`/`tip_voucher_id` — বিলের পরে অতিথির দেওয়া টিপ, খাতায় ২১৫৮।
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('rest_orders', 'split_of_id')) {
            Schema::table('rest_orders', function (Blueprint $table): void {
                $table->foreignId('split_of_id')->nullable()->constrained('rest_orders', 'id', 'rord_split_of_fk')->nullOnDelete();
            });
        }

        if (! Schema::hasColumn('rest_orders', 'tip_amount')) {
            Schema::table('rest_orders', function (Blueprint $table): void {
                $table->decimal('tip_amount', 16, 4)->default(0);
            });
        }

        if (! Schema::hasColumn('rest_orders', 'tip_voucher_id')) {
            Schema::table('rest_orders', function (Blueprint $table): void {
                $table->foreignId('tip_voucher_id')->nullable()->constrained('vouchers', 'id', 'rord_tip_vch_fk')->nullOnDelete();
            });
        }
    }

    public function down(): void
    {
        foreach (['tip_voucher_id' => 'rord_tip_vch_fk', 'split_of_id' => 'rord_split_of_fk'] as $column => $fk) {
            if (Schema::hasColumn('rest_orders', $column)) {
                Schema::table('rest_orders', function (Blueprint $table) use ($column, $fk): void {
                    $table->dropForeign($fk);
                    $table->dropColumn($column);
                });
            }
        }
        if (Schema::hasColumn('rest_orders', 'tip_amount')) {
            Schema::table('rest_orders', function (Blueprint $table): void {
                $table->dropColumn('tip_amount');
            });
        }
    }
};
