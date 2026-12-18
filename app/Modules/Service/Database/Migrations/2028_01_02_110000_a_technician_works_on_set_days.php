<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** ⭐ সার্ভিসের ফাঁক ৩৩৭ — টেকনিশিয়ানের কাজের দিন (Salesforce FSM-এর "operating hours", ServiceTitan-এর "technician shifts"): সপ্তাহের কোন দিনগুলো (ISO ১=সোম … ৭=রবি); ফাঁকা = সব দিন। */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('svc_technicians', 'work_days')) {
            Schema::table('svc_technicians', function (Blueprint $t) {
                $t->json('work_days')->nullable();
            });
        }
    }

    public function down(): void
    {
        Schema::table('svc_technicians', function (Blueprint $t) {
            $t->dropColumn('work_days');
        });
    }
};
