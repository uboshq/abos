<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
 * ⭐ কাউন্টারের বিলে "দোকানে নেবেন / বাসায় পৌঁছানো" (মালিকের ok করা নমুনা, ৮ ডিসেম্বর ২০২৬) — চিহ্ন, ঠিকানা আর ফোন।
 * ⓘ ঠিকানা বিলের নিজের: হাঁটা খদ্দেরের কোনো ঠিকানা থাকে না, আর নিয়মিত গ্রাহকও আজ অন্য জায়গায় নিতে পারেন।
 * ⓘ আলাদা ডেলিভারি-প্রবাহ (চালান, রাইডার) পরে — আজ ৮০mm রসিদে ঠিকানা ছাপা হয়, ডেলিভারির লোক ওটাই হাতে নেন।
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('sal_invoices', function (Blueprint $table) {
            $table->string('fulfilment', 10)->default('pickup')->after('parked_at');
            $table->string('delivery_address', 500)->nullable()->after('fulfilment');
            $table->string('delivery_phone', 30)->nullable()->after('delivery_address');
        });
    }

    public function down(): void
    {
        Schema::table('sal_invoices', function (Blueprint $table) {
            $table->dropColumn(['fulfilment', 'delivery_address', 'delivery_phone']);
        });
    }
};
