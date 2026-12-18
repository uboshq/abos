<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * ⭐ E4 (3 Jan 2028) — ক্রেতা বাছতে পারতেন না কখন নেবেন বা পাবেন; এখন দোকানের সময়-ঘর থেকে একটা ([[TimeSlots]])।
 * ⓘ দোকানের সুইচ বন্ধ থাকলে চেকআউট আগের মতো (ডিফল্ট বন্ধ)। ঘরপ্রতি সর্বোচ্চ অর্ডার, আগাম সময়, কত দিন আগে।
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('commerce_storefronts', 'slots_on')) {
            Schema::table('commerce_storefronts', function (Blueprint $table) {
                $table->boolean('slots_on')->default(false);
                /* ⓘ ["10:00-12:00", "16:00-18:00"] — প্রতিদিন একই */
                $table->json('slot_windows')->nullable();
                $table->unsignedTinyInteger('slot_days')->default(3);
                /* ⓘ ঘরপ্রতি সর্বোচ্চ অর্ডার; 0 = সীমা নেই */
                $table->unsignedInteger('slot_capacity')->default(0);
                /* ⓘ এখন থেকে অন্তত এতক্ষণ পরের ঘর (তোলা আর পাঠানোর সময়) */
                $table->unsignedSmallInteger('slot_lead_minutes')->default(120);
            });
        }

        if (! Schema::hasColumn('commerce_orders', 'slot_date')) {
            Schema::table('commerce_orders', function (Blueprint $table) {
                $table->date('slot_date')->nullable();
                $table->string('slot_window', 11)->nullable();

                $table->index(['storefront_id', 'slot_date', 'slot_window'], 'cmord_slot_ix');
            });
        }
    }

    public function down(): void
    {
        Schema::table('commerce_orders', function (Blueprint $table) {
            $table->dropIndex('cmord_slot_ix');
            $table->dropColumn(['slot_date', 'slot_window']);
        });

        Schema::table('commerce_storefronts', function (Blueprint $table) {
            $table->dropColumn(['slots_on', 'slot_windows', 'slot_days', 'slot_capacity', 'slot_lead_minutes']);
        });
    }
};
