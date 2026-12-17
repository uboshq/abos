<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
 * ⭐ ভ্যাটমুক্ত বিক্রির কারণ আর কাগজ (১৮ ডিসেম্বর ২০২৬, Retail "ট্যাক্স-ফ্রি ও কূটনৈতিক বিক্রি")।
 *
 * ⛔ আগে "ভ্যাট নেই" বাছলে বিলে শুধু শূন্য ভ্যাট বসত — কেন, কোন সনদে, লেখা থাকত না।
 * রাজস্ব কর্মকর্তা জিজ্ঞেস করলে দোকানের হাতে কিছু থাকত না।
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('sal_invoices', function (Blueprint $table) {
            $table->string('vat_exempt_reason', 20)->nullable()->index();
            $table->string('vat_exempt_ref', 60)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('sal_invoices', function (Blueprint $table) {
            $table->dropIndex(['vat_exempt_reason']);
            $table->dropColumn(['vat_exempt_reason', 'vat_exempt_ref']);
        });
    }
};
