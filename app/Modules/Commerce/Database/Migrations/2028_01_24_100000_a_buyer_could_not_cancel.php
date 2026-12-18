<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * ⭐ গ্যাপ ৩৩ — ক্রেতা নিজে অর্ডার বাতিল করতে পারেন অর্ডারের পরে কত মিনিট পর্যন্ত, দোকানপিছু ([[BuyerCancels]])।
 * ⓘ খালি = বন্ধ (ডিফল্ট); ⛔ মাইগ্রেশন কোনো দোকানে মান বসায় না।
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('commerce_storefronts', 'buyer_cancel_minutes')) {
            Schema::table('commerce_storefronts', function (Blueprint $table) {
                $table->unsignedSmallInteger('buyer_cancel_minutes')->nullable();
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('commerce_storefronts', 'buyer_cancel_minutes')) {
            Schema::table('commerce_storefronts', function (Blueprint $table) {
                $table->dropColumn('buyer_cancel_minutes');
            });
        }
    }
};
