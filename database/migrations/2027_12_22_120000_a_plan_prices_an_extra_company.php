<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * ⭐ বাড়তি কোম্পানির দাম — charge প্ল্যানে প্যাকেজের বেশি কোম্পানি মাসের বিলে ওঠে, মানুষ আর শাখার মতোই
 *   (CO, মালিকের সিদ্ধান্ত ২০ ডিসেম্বর ২০২৬; [[PlatformBilling::preview()]])। ⛔ পাহারায়, `->after()` নেই।
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('platform_plans') && ! Schema::hasColumn('platform_plans', 'extra_company_price')) {
            Schema::table('platform_plans', function (Blueprint $table): void {
                $table->decimal('extra_company_price', 14, 2)->default(0);
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('platform_plans') && Schema::hasColumn('platform_plans', 'extra_company_price')) {
            Schema::table('platform_plans', function (Blueprint $table): void {
                $table->dropColumn('extra_company_price');
            });
        }
    }
};
