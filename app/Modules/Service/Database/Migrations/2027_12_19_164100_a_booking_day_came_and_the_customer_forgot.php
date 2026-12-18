<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * ⭐ সার্ভিসের ফাঁক ৪১ (১৯ ডিসেম্বর ২০২৬) — অনুরোধের আগের দিন গ্রাহককে মনে করানো; একবারই (`reminded_at`)।
 * ⓘ টেবিলের নাম মডেলের `$table` থেকে (svc_bookings)।
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('svc_bookings', 'reminded_at')) {
            Schema::table('svc_bookings', function (Blueprint $table) {
                $table->timestamp('reminded_at')->nullable();
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('svc_bookings', 'reminded_at')) {
            Schema::table('svc_bookings', function (Blueprint $table) {
                $table->dropColumn('reminded_at');
            });
        }
    }
};
