<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * ⭐ abos-64-র পড়া (31 Dec 2026) — A/B-তে বারবার দেখে "জিতেছে" বলা যেত (peeking)।
 *    এখন আগে ঠিক করা নমুনা (প্রতি দিকে, ডিফল্ট ৪০০) পূর্ণ হলে বা থামানোর পরে তবেই রায়; সীমা p < 0.01 ([[Experiments]])।
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('commerce_experiments', 'sample_size')) {
            Schema::table('commerce_experiments', function (Blueprint $table) {
                $table->unsignedInteger('sample_size')->default(400)->after('split_b');
            });
        }
    }

    public function down(): void
    {
        Schema::table('commerce_experiments', function (Blueprint $table) {
            $table->dropColumn('sample_size');
        });
    }
};
