<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** ⭐ প্ল্যানের সুবিধা — কোন মডিউল এই প্ল্যানে আছে (খালি = সব); পরিকল্পনা ধাপ A, ১৫ ডিসেম্বর ২০২৬ */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('platform_plans', function (Blueprint $table) {
            $table->json('modules')->nullable()->after('trial_days');
        });
    }

    public function down(): void
    {
        Schema::table('platform_plans', fn (Blueprint $t) => $t->dropColumn('modules'));
    }
};
