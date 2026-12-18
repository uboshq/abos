<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * ⭐ গ্যাপ ৪০-এর রিভিউ (abos-64) — সম্মতির মুহূর্তে শর্তের লেখার sha256: পরে পাতা বদলালেও কোন লেখায় সম্মতি ছিল প্রমাণ থাকে।
 * ⛔ পুরনো অর্ডারে মান বসানো হয় না।
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('commerce_orders', 'terms_hash')) {
            Schema::table('commerce_orders', function (Blueprint $table) {
                $table->char('terms_hash', 64)->nullable();
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('commerce_orders', 'terms_hash')) {
            Schema::table('commerce_orders', function (Blueprint $table) {
                $table->dropColumn('terms_hash');
            });
        }
    }
};
