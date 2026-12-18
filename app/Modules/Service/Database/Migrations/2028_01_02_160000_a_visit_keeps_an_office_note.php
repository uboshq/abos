<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** ⭐ সার্ভিসের ফাঁক ৩৫৮ — ভিজিটের অফিসের টীকা (Salesforce FSM / Zoho FSM-এর "internal notes"): গ্রাহকের কাগজে যায় না, কেবল ব্যবস্থাপক আর টেকনিশিয়ান দেখেন। */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('svc_field_visits', 'internal_note')) {
            Schema::table('svc_field_visits', function (Blueprint $t) {
                $t->string('internal_note', 500)->nullable();
            });
        }
    }

    public function down(): void
    {
        Schema::table('svc_field_visits', function (Blueprint $t) {
            $t->dropColumn('internal_note');
        });
    }
};
