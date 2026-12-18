<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** ⭐ সার্ভিসের ফাঁক ৩৩৬ — টেকনিশিয়ানের দিনে সর্বোচ্চ ভিজিট (ServiceTitan / Zoho FSM-এর "daily capacity"): ফাঁকা = সীমা নেই। */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('svc_technicians', 'max_visits_per_day')) {
            Schema::table('svc_technicians', function (Blueprint $t) {
                $t->unsignedTinyInteger('max_visits_per_day')->nullable();
            });
        }
    }

    public function down(): void
    {
        Schema::table('svc_technicians', function (Blueprint $t) {
            $t->dropColumn('max_visits_per_day');
        });
    }
};
