<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * ⭐ সার্ভিসের ফাঁক ৩২৮ — কাজের আগে নিরাপত্তা যাচাই (Salesforce FSM / ServiceTitan-এর "pre-job safety assessment"): পৌঁছে টেকনিশিয়ান কোম্পানির
 *   নিরাপত্তা-তালিকার প্রতিটা কথা নিশ্চিত করেন (বিদ্যুৎ বন্ধ, মই ঠিক, গ্যাস নেই …), বিপদ দেখলে লেখেন — কী নিশ্চিত হলো আর কী বিপদ, ভিজিটে থাকে।
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('svc_field_visits', 'safety')) {
            Schema::table('svc_field_visits', function (Blueprint $t) {
                $t->json('safety')->nullable();
                $t->string('hazard_note', 300)->nullable();
            });
        }
    }

    public function down(): void
    {
        Schema::table('svc_field_visits', function (Blueprint $t) {
            $t->dropColumn(['safety', 'hazard_note']);
        });
    }
};
