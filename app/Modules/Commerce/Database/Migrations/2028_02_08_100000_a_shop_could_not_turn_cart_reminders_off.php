<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Gap 76 — per-shop switch for left-cart reminder SMS/mail ([[CartReminders]]). Default OFF: marketing goes out only
 * when the shop turns it on AND the buyer ticked consent. No ->after().
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('commerce_storefronts', 'cart_reminders')) {
            Schema::table('commerce_storefronts', function (Blueprint $table) {
                $table->boolean('cart_reminders')->default(false);
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('commerce_storefronts', 'cart_reminders')) {
            Schema::table('commerce_storefronts', function (Blueprint $table) {
                $table->dropColumn('cart_reminders');
            });
        }
    }
};
