<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
 * ⛔ "বাকি সব জায়গা থেকে বেরোন" চাপলে ঘোরে এই চিহ্ন — অন্য প্রতিটা খোলা সেশন পরের অনুরোধে শেষ
 * ([[App\Http\Middleware\RefuseInactiveAccounts::signOutEverywhereElse()]]; নিরীক্ষা ১৮ অক্টোবর, অংশ ৮)।
 * ⓘ খালি মানে কেউ কখনো চাপেননি — তখন কিছুই বদলায় না।
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('users', 'session_mark')) {
            Schema::table('users', function (Blueprint $table): void {
                $table->string('session_mark', 40)->nullable();
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('users', 'session_mark')) {
            Schema::table('users', function (Blueprint $table): void {
                $table->dropColumn('session_mark');
            });
        }
    }
};
