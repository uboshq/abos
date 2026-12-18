<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * ⭐ গ্যাপ ৪০ — চেকআউটে দোকানের শর্তে সম্মতি (Magento "Terms and Conditions"): দোকানে শর্তের পাতা, অর্ডারে কোন পাতা আর কখন।
 * ⓘ খালি = শর্ত চাওয়া হয় না (ডিফল্ট); ⛔ মাইগ্রেশন কোনো দোকান বা অর্ডারে মান বসায় না।
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('commerce_storefronts', 'terms_slug')) {
            Schema::table('commerce_storefronts', function (Blueprint $table) {
                $table->string('terms_slug', 120)->nullable();
            });
        }

        if (! Schema::hasColumn('commerce_orders', 'terms_slug')) {
            Schema::table('commerce_orders', function (Blueprint $table) {
                $table->string('terms_slug', 120)->nullable();
            });
        }

        if (! Schema::hasColumn('commerce_orders', 'terms_accepted_at')) {
            Schema::table('commerce_orders', function (Blueprint $table) {
                $table->timestamp('terms_accepted_at')->nullable();
            });
        }
    }

    public function down(): void
    {
        foreach ([['commerce_orders', 'terms_accepted_at'], ['commerce_orders', 'terms_slug'], ['commerce_storefronts', 'terms_slug']] as [$t, $c]) {
            if (Schema::hasColumn($t, $c)) {
                Schema::table($t, function (Blueprint $table) use ($c) {
                    $table->dropColumn($c);
                });
            }
        }
    }
};
