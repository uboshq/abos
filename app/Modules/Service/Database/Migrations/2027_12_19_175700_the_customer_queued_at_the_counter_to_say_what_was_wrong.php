<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * ⭐ সার্ভিসের ফাঁক ৫৭ (১৯ ডিসেম্বর ২০২৬) — দোকানের QR স্ক্যান করে গ্রাহক নিজে জমার ফর্ম ভরেন ([[BookingController::here()]])।
 *   ⛔ আগে কাউন্টারের সামনে লাইনে দাঁড়িয়ে নাম-ফোন-সমস্যা মুখে বলতে হতো; এখন খসড়া আসে, কাউন্টার মিলিয়ে জমা নেয়।
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasColumn('svc_bookings', 'walk_in')) {
            return;
        }
        Schema::table('svc_bookings', function (Blueprint $table) {
            $table->boolean('walk_in')->default(false);
        });
    }

    public function down(): void
    {
        if (! Schema::hasColumn('svc_bookings', 'walk_in')) {
            return;
        }
        Schema::table('svc_bookings', function (Blueprint $table) {
            $table->dropColumn('walk_in');
        });
    }
};
