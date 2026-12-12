<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * ⭐ ক্রয় বিলের সারি মনে রাখে পাকা হওয়ার মুহূর্তে পণ্যের বিক্রয় দাম কত ছিল — রিটেইল ক্রয় কাউন্টার, কোঅর্ডিনেটরের শর্ত (ক),
 * ১২ ডিসেম্বর ২০২৬ ([[SalesPriceSetter]])। ⓘ বিলের কাগজে "আগের দাম → নতুন দাম"; শূন্য-যোগ্য — দাম না বদলালে, বা আজকের পুরনো সারিতে, কিছু নেই।
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('pur_bill_lines', 'prior_sale_price')) {
            Schema::table('pur_bill_lines', function (Blueprint $table): void {
                $table->decimal('prior_sale_price', 18, 4)->nullable();
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('pur_bill_lines', 'prior_sale_price')) {
            Schema::table('pur_bill_lines', function (Blueprint $table): void {
                $table->dropColumn('prior_sale_price');
            });
        }
    }
};
