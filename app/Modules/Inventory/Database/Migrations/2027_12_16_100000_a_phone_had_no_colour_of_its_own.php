<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * ⭐ প্রতিটা পিসের নিজের রং (মালিক, ১৬ ডিসেম্বর ২০২৬: খোলা মজুদে "IMEI নাম্বার, সিরিয়াল নাম্বার, কালার … স্ক্যান করে সংরক্ষণ")।
 * ⓘ একই মডেলের বাক্সে কালো আর নীল ফোন থাকে — রং পিসের, পণ্যের নয়।
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('inv_serial_numbers', 'color')) {
            Schema::table('inv_serial_numbers', function (Blueprint $t): void {
                $t->string('color', 40)->nullable()->after('serial_no');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('inv_serial_numbers', 'color')) {
            Schema::table('inv_serial_numbers', function (Blueprint $t): void {
                $t->dropColumn('color');
            });
        }
    }
};
