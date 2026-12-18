<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * ⭐ বিউটি — বুকিংয়ের মনে-করানো SMS একবারই ([[BeautyReminders]]); কোনো ->after() নেই।
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('bw_appointments') && ! Schema::hasColumn('bw_appointments', 'reminded_at')) {
            Schema::table('bw_appointments', function (Blueprint $t): void {
                $t->timestamp('reminded_at')->nullable();
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('bw_appointments', 'reminded_at')) {
            Schema::table('bw_appointments', function (Blueprint $t): void {
                $t->dropColumn('reminded_at');
            });
        }
    }
};
