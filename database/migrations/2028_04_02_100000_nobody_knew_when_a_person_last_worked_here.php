<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
 * ⭐ অচল লগইনের নিয়ম (মালিক, ২ জানুয়ারি ২০২৭; [[IdleLogins]])।
 *
 * ⓘ `users.last_seen_on` — শেষ কোন দিন কাজ করেছেন, ওয়েব বা ফোন। `last_login_at` তা বলে না: ফোনের অ্যাপ আর "মনে রাখুন" মাসের পর মাস
 *    নতুন লগইন ছাড়াই চলে।
 * ⓘ `company_user.idle_warned_on` — এই কোম্পানির নিয়মে আগাম খবর কবে গেছে; খবরের আগে কাউকে বন্ধ করা হয় না।
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('users', 'last_seen_on')) {
            Schema::table('users', function (Blueprint $table): void {
                $table->date('last_seen_on')->nullable()->after('last_login_at');
            });
        }

        if (! Schema::hasColumn('company_user', 'idle_warned_on')) {
            Schema::table('company_user', function (Blueprint $table): void {
                $table->date('idle_warned_on')->nullable();
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('company_user', 'idle_warned_on')) {
            Schema::table('company_user', function (Blueprint $table): void {
                $table->dropColumn('idle_warned_on');
            });
        }

        if (Schema::hasColumn('users', 'last_seen_on')) {
            Schema::table('users', function (Blueprint $table): void {
                $table->dropColumn('last_seen_on');
            });
        }
    }
};
