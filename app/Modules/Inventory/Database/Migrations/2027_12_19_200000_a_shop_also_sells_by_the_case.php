<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
 * ⭐ পাইকারি দর — দোকান খুচরাও বেচে, পাইকারিও (মালিক, ১৯ ডিসেম্বর ২০২৬)।
 * ⓘ বিক্রয়মূল্যের (MRP/খুচরা) পাশে আলাদা একটা দর; খালি = পাইকারি দর বলা নেই।
 * ⛔ শতাংশ (মার্কআপ/মার্জিন) কলাম নয় — বিক্রয়মূল্যের মতোই দুই দর থেকে গোনা হয়।
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('inv_products') && ! Schema::hasColumn('inv_products', 'wholesale_price')) {
            Schema::table('inv_products', function (Blueprint $table): void {
                $table->decimal('wholesale_price', 18, 4)->nullable();
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('inv_products', 'wholesale_price')) {
            Schema::table('inv_products', function (Blueprint $table): void {
                $table->dropColumn('wholesale_price');
            });
        }
    }
};
