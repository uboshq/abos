<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** ⭐ সার্ভিসের ফাঁক ৩৪৪ — ভিজিট শেষে গ্রাহকের রেটিং (ServiceTitan / Zoho FSM-এর "on-site customer rating"): সইয়ের সাথেই ১–৫ আর এক লাইন; ঐচ্ছিক। */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('svc_field_visits', 'visit_rating')) {
            Schema::table('svc_field_visits', function (Blueprint $t) {
                $t->unsignedTinyInteger('visit_rating')->nullable();
                $t->string('visit_comment', 300)->nullable();
            });
        }
    }

    public function down(): void
    {
        Schema::table('svc_field_visits', function (Blueprint $t) {
            $t->dropColumn(['visit_rating', 'visit_comment']);
        });
    }
};
