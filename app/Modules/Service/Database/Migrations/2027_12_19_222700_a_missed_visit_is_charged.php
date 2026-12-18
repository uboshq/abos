<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * ⭐ সার্ভিসের ফাঁক ১২৫ (১৯ ডিসেম্বর ২০২৬) — গ্রাহকের কারণে ভিজিট ব্যর্থ (বাসায় নেই) বা দেরিতে বাতিল হলে ফি (ServiceTitan/Jobber no-show fee)।
 * ⓘ টেবিলের নাম মডেলের `$table` থেকে (svc_field_visits — [[FieldVisit]])।
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('svc_field_visits', function (Blueprint $table) {
            if (! Schema::hasColumn('svc_field_visits', 'penalty')) {
                $table->decimal('penalty', 18, 4)->default(0);
                $table->string('penalty_reason', 20)->nullable();
            }
        });
    }

    public function down(): void
    {
        if (Schema::hasColumn('svc_field_visits', 'penalty')) {
            Schema::table('svc_field_visits', fn (Blueprint $table) => $table->dropColumn(['penalty', 'penalty_reason']));
        }
    }
};
