<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** ⭐ সার্ভিসের ফাঁক ৩০৬ — ঠিক করা ভিজিট অন্য সময়ে: কতবার সরল আর শেষবার কেন। */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('svc_field_visits', 'reschedule_count')) {
            Schema::table('svc_field_visits', function (Blueprint $t) {
                $t->unsignedSmallInteger('reschedule_count')->default(0);
                $t->string('reschedule_reason', 200)->nullable();
            });
        }
    }

    public function down(): void
    {
        Schema::table('svc_field_visits', function (Blueprint $t) {
            $t->dropColumn(['reschedule_count', 'reschedule_reason']);
        });
    }
};
