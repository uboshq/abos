<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * ⭐ সার্ভিসের ফাঁক ৩৯ (১৯ ডিসেম্বর ২০২৬) — গ্রাহক নিজের লিংক থেকে অনুরোধের দিন বদলাবেন বা বাতিল করবেন।
 *   ⛔ আগে দিন বদলাতে বা আসবেন না বলতে দোকানে ফোন করতে হতো; বেলাটা ভরা থাকত, অন্য কেউ নিতে পারতেন না।
 * ⓘ টেবিলের নাম মডেলের `$table` থেকে (svc_bookings)। লিংকের চাবি আলাদা — public_id সময়-ক্রমে, অনুমেয়।
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('svc_bookings', 'manage_token')) {
            Schema::table('svc_bookings', function (Blueprint $table) {
                $table->string('manage_token', 64)->nullable()->unique();
                $table->timestamp('cancelled_at')->nullable();
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('svc_bookings', 'manage_token')) {
            Schema::table('svc_bookings', function (Blueprint $table) {
                $table->dropUnique(['manage_token']);
                $table->dropColumn(['manage_token', 'cancelled_at']);
            });
        }
    }
};
