<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * ⭐ সার্ভিসের ফাঁক ১২৩ (১৯ ডিসেম্বর ২০২৬) — অফিস-সময়ের বাইরে বা জরুরি মাঠ-ভিজিটে বাড়তি চার্জ (ServiceTitan after-hours/emergency rate)।
 * ⓘ টেবিলের নাম মডেলের `$table` থেকে (svc_field_visits — [[FieldVisit]])।
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('svc_field_visits', function (Blueprint $table) {
            if (! Schema::hasColumn('svc_field_visits', 'surcharge')) {
                $table->decimal('surcharge', 18, 4)->default(0);
                $table->string('surcharge_reason', 20)->nullable();
            }
        });
    }

    public function down(): void
    {
        if (Schema::hasColumn('svc_field_visits', 'surcharge')) {
            Schema::table('svc_field_visits', fn (Blueprint $table) => $table->dropColumn(['surcharge', 'surcharge_reason']));
        }
    }
};
