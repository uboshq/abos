<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * ⭐ ক্যাটালগ থেকে আসা পণ্য মনে রাখে কোন সংস্করণ থেকে এল — মালিক, ১৩ ডিসেম্বর ২০২৬ (রেডিমেড ক্যাটালগ)।
 *
 * ⓘ কাজে লাগে দুই জায়গায়: একই মডেল দুইবার আনা যায় না ("আপনার দোকানে আছে"), আর পরে নতুন রং/বাজারদরের খবর কার কাছে যাবে।
 * ⓘ ক্যাটালগের সারি মুছলে পণ্য থাকে, কেবল জোড়াটা খালি হয় (nullOnDelete) — দোকানের পণ্য দোকানের।
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('inv_products', function (Blueprint $table) {
            $table->foreignId('catalog_version_id')->nullable()->after('variant_swatch')
                ->constrained('platform_catalog_versions')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('inv_products', function (Blueprint $table) {
            $table->dropForeign(['catalog_version_id']);
            $table->dropColumn('catalog_version_id');
        });
    }
};
