<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * ⭐ কোম্পানির নিজের মাসিক দাম — প্ল্যানের দাম থেকে ছাড় (মালিক, ১৪ ডিসেম্বর ২০২৬: "মিস্টার গ্যাজেট সিটিকে ৫০০ টাকা ডিসকাউন্ট দিয়ে
 * ১০০০ টাকা করে দিছি")। খালি = প্ল্যানের দাম; কারণটা পাশে, আর প্রতিটা বদল platform_events-এ।
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('companies', function (Blueprint $table): void {
            $table->decimal('monthly_price', 12, 2)->nullable()->after('storage_mb');
            $table->string('price_note', 200)->nullable()->after('monthly_price');
        });
    }

    public function down(): void
    {
        Schema::table('companies', function (Blueprint $table): void {
            $table->dropColumn(['monthly_price', 'price_note']);
        });
    }
};
