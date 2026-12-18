<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * ⭐ গ্যাপ ৩০ — আগাম টাকার অর্ডারে টাকা না এলে কত ঘণ্টা পরে নিজে বাতিল, দোকানপিছু ([[UnpaidOrderCancels]])।
 * ⓘ খালি = বন্ধ (ডিফল্ট) — কোনো দোকান নিজে না চাইলে কিছুই বাতিল হয় না; ⛔ মাইগ্রেশন কোনো দোকানে মান বসায় না।
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('commerce_storefronts', 'unpaid_cancel_hours')) {
            Schema::table('commerce_storefronts', function (Blueprint $table) {
                $table->unsignedSmallInteger('unpaid_cancel_hours')->nullable();
            });
        }

        // ⓘ রিভিউ — সুইচ চালুর মুহূর্ত: তার আগের পুরনো অর্ডার এক ঝটকায় বাতিল হয় না
        if (! Schema::hasColumn('commerce_storefronts', 'unpaid_cancel_since')) {
            Schema::table('commerce_storefronts', function (Blueprint $table) {
                $table->timestamp('unpaid_cancel_since')->nullable();
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('commerce_storefronts', 'unpaid_cancel_since')) {
            Schema::table('commerce_storefronts', function (Blueprint $table) {
                $table->dropColumn('unpaid_cancel_since');
            });
        }

        if (Schema::hasColumn('commerce_storefronts', 'unpaid_cancel_hours')) {
            Schema::table('commerce_storefronts', function (Blueprint $table) {
                $table->dropColumn('unpaid_cancel_hours');
            });
        }
    }
};
