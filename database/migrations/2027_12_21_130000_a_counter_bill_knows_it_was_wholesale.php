<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * ⭐ দোকান খুচরাও বেচে, পাইকারিও (মালিক, MRG ২০ ডিসেম্বর ২০২৬) — কাউন্টারের বিল মনে রাখে সে পাইকারি বিক্রি ছিল কি না;
 *   রসিদ আর বিলে লেখা থাকে, রাখা বিল ফিরলে কাউন্টারও পাইকারিতেই খোলে ([[PosController::keepExtra()]])।
 * ⓘ খালি = সাধারণ (খুচরা) বিক্রি।
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('sal_invoice_extras') && ! Schema::hasColumn('sal_invoice_extras', 'sale_kind')) {
            Schema::table('sal_invoice_extras', function (Blueprint $table): void {
                $table->string('sale_kind', 12)->nullable();
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('sal_invoice_extras', 'sale_kind')) {
            Schema::table('sal_invoice_extras', function (Blueprint $table): void {
                $table->dropColumn('sale_kind');
            });
        }
    }
};
