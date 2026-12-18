<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * ⭐ গ্যাপ ৩২ — দোকান থেকে নেওয়ার কোড (BOPIS): অর্ডার তৈরি হলে ক্রেতা ৬ অঙ্কের কোড পান, হাতে দেওয়ার সময় সেটা বলতে হয়।
 * ⓘ দোকানপিছু সুইচ, ডিফল্ট বন্ধ ([[PickupCodes]])। ⓘ কোড এনক্রিপ্ট করা, কর্মীর পর্দায় বা অডিটে নয়।
 * ⛔ মাইগ্রেশন কোনো দোকানে সুইচ চালু করে না।
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('commerce_storefronts', 'pickup_code_required')) {
            Schema::table('commerce_storefronts', function (Blueprint $table) {
                $table->boolean('pickup_code_required')->default(false);
            });
        }

        if (! Schema::hasColumn('commerce_orders', 'pickup_code')) {
            Schema::table('commerce_orders', function (Blueprint $table) {
                $table->text('pickup_code')->nullable();
                $table->unsignedTinyInteger('pickup_code_misses')->default(0);
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('commerce_orders', 'pickup_code')) {
            Schema::table('commerce_orders', function (Blueprint $table) {
                $table->dropColumn(['pickup_code', 'pickup_code_misses']);
            });
        }

        if (Schema::hasColumn('commerce_storefronts', 'pickup_code_required')) {
            Schema::table('commerce_storefronts', function (Blueprint $table) {
                $table->dropColumn('pickup_code_required');
            });
        }
    }
};
