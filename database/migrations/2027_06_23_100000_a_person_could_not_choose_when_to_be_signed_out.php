<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
 * ⭐ "কতক্ষণ কিছু না করলে বেরিয়ে যাবেন?" — প্রত্যেকে নিজে বাছেন (মালিক, ৮ ডিসেম্বর ২০২৬; [[IdleClock]])।
 *
 * ⓘ খালি মানে "এখনো বাছেননি" — লগইনের পরে একবার জিজ্ঞাসা ([[AsksForIdleMinutesOnce]]), ততক্ষণ ৩০ মিনিট।
 * ⛔ এখানে যা-ই থাকুক, কোম্পানির সর্বোচ্চের বেশি কখনো খাটে না ([[IdleClock::minutesFor()]])।
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasColumn('users', 'idle_minutes')) {
            return;
        }

        Schema::table('users', function (Blueprint $table): void {
            $table->unsignedSmallInteger('idle_minutes')->nullable()->after('passkey_offer_off_at');
        });
    }

    public function down(): void
    {
        if (Schema::hasColumn('users', 'idle_minutes')) {
            Schema::table('users', function (Blueprint $table): void {
                $table->dropColumn('idle_minutes');
            });
        }
    }
};
