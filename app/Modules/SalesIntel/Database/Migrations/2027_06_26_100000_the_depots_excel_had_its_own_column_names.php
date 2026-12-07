<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
 * ⭐ বিক্রয়ের ফাইল — পরিকল্পনার গ-৬ (মালিক, ৭ ডিসেম্বর ২০২৬: "তাদের নিজের Excel একবার কলাম মিলিয়ে")।
 *
 * - `file_columns`  ডিপোর নিজের Excel-এর কোন কলাম আমাদের কোন ঘর (date → "Tarikh" …) — একবার মেলালে
 *                   এই সংযোগের পরের ফাইলে নিজে চেনে ([[SalesFileController::columns()]])।
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('si_api_keys', function (Blueprint $table) {
            $table->json('file_columns')->nullable()->after('per_day');
        });
    }

    public function down(): void
    {
        Schema::table('si_api_keys', function (Blueprint $table) {
            $table->dropColumn('file_columns');
        });
    }
};
