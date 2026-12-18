<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * ⭐ ওষুধের গ্রুপ — সেফালোস্পোরিন, ফ্লুরোকুইনোলন, NSAID … (মালিক, ১৮ ডিসেম্বর ২০২৬: "ফার্মাতে দরকার পড়বে … বিভিন্ন গ্রুপ")।
 *   বাঁয়ের ছাঁকনিতে "ওষুধের গ্রুপ"; ফাঁকা-যোগ্য — অন্য মালে কিছু বদলায় না।
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('platform_catalog_models', function (Blueprint $table): void {
            if (! Schema::hasColumn('platform_catalog_models', 'drug_class')) {
                $table->string('drug_class', 60)->nullable()->after('generic_name')->index('platform_catalog_models_drug_class');
            }
        });
    }

    public function down(): void
    {
        Schema::table('platform_catalog_models', function (Blueprint $table): void {
            $table->dropIndex('platform_catalog_models_drug_class');
            $table->dropColumn('drug_class');
        });
    }
};
