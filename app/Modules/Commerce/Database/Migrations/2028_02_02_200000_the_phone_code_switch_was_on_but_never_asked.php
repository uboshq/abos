<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * ⭐ CO 18 Dec — "অর্ডারে ফোনের কোড লাগবে" (phone_code_required) এতদিন কেবল রাখা হতো, চেকআউটে দেখা হতো না।
 *    এখন দেখা হয় ([[StorefrontController::checkout()]]), তাই ডিফল্ট বন্ধ, আর আগের সব দোকানে বন্ধ —
 *    যেন কোনো দোকানের চেকআউট নিজে থেকে বদলায় না (আগেও কোড চাওয়া হতো না; আচরণ একই থাকে)। দোকান নিজে চালু করবে।
 * ⓘ এটা দোকানের ঘর, কোম্পানির সুইচ নয়। ⛔ ->after() নয়।
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('commerce_storefronts', 'phone_code_required')) {
            return;
        }

        Schema::table('commerce_storefronts', function (Blueprint $table) {
            $table->boolean('phone_code_required')->default(false)->change();
        });

        DB::table('commerce_storefronts')->where('phone_code_required', true)->update(['phone_code_required' => false]);
    }

    public function down(): void
    {
        if (Schema::hasColumn('commerce_storefronts', 'phone_code_required')) {
            Schema::table('commerce_storefronts', function (Blueprint $table) {
                $table->boolean('phone_code_required')->default(true)->change();
            });
        }
    }
};
