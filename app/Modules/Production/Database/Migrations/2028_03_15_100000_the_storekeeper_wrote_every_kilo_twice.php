<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * ⭐ Backflush (প্রোডাকশন স্যুট দ্বিতীয় ভাগ — ২৩ ডিসেম্বর ২০২৬).
 *
 * ⓘ BOM-এ চালু থাকলে তৈরি মাল নেওয়ার মুহূর্তে BOM ধরে কাঁচামাল নিজে কাটে (যতটা বানানো হলো ততটার জন্য, যা আগে হাতে দেওয়া
 *   হয়েছে তা বাদ), লট FEFO-তে। ⛔ আগে ছোট কারখানায় গুদামরক্ষক প্রতিটা কেজি দুবার লিখতেন — একবার মেঝেতে দেওয়ার সময়,
 *   আরেকবার খাতায় — আর দিনের শেষে দুটো মিলত না।
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('prd_boms') && ! Schema::hasColumn('prd_boms', 'backflush')) {
            Schema::table('prd_boms', function (Blueprint $table): void {
                $table->boolean('backflush')->default(false);
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('prd_boms') && Schema::hasColumn('prd_boms', 'backflush')) {
            Schema::table('prd_boms', function (Blueprint $table): void {
                $table->dropColumn('backflush');
            });
        }
    }
};
