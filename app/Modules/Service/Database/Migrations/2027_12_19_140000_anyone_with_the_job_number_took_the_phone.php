<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * ⭐ সার্ভিসের ফাঁক ১৯ (১৯ ডিসেম্বর ২০২৬) — নেওয়ার কোড: প্রস্তুত হলে গ্রাহকের ফোনে ৬ অঙ্কের কোড, হাতে দেওয়ার সময় মেলানো।
 *   ⛔ আগে জব নম্বর জানা যে কেউ এসে যন্ত্র নিয়ে যেতে পারত (স্লিপ হারালে বা কেউ নম্বর দেখে ফেললে)।
 * ⓘ কোড রাখা হয় না, কেবল তার hash। টেবিলের নাম মডেলের `$table` থেকে (svc_job_cards)।
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasColumn('svc_job_cards', 'pickup_code_hash')) {
            return; // ⓘ আবার চালালে ভাঙে না
        }
        Schema::table('svc_job_cards', function (Blueprint $table) {
            $table->string('pickup_code_hash', 64)->nullable();
            $table->string('pickup_checked_by', 12)->nullable();
        });
    }

    public function down(): void
    {
        if (! Schema::hasColumn('svc_job_cards', 'pickup_code_hash')) {
            return;
        }
        Schema::table('svc_job_cards', function (Blueprint $table) {
            $table->dropColumn(['pickup_code_hash', 'pickup_checked_by']);
        });
    }
};
