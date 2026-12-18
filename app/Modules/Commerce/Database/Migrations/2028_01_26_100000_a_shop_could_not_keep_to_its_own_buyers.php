<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * ⭐ গ্যাপ ৩৮ — কেবল নিজের ক্রেতার দোকান: লগইন ছাড়া কোনো পাতা নয় ([[OpensTheShopDoor]])।
 * ⓘ বন্ধ (ডিফল্ট) = আগের মতো খোলা; ⛔ মাইগ্রেশন কোনো দোকানে মান বসায় না।
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('commerce_storefronts', 'buyers_only')) {
            Schema::table('commerce_storefronts', function (Blueprint $table) {
                $table->boolean('buyers_only')->default(false);
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('commerce_storefronts', 'buyers_only')) {
            Schema::table('commerce_storefronts', function (Blueprint $table) {
                $table->dropColumn('buyers_only');
            });
        }
    }
};
