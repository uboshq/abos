<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** ⭐ সার্ভিসের ফাঁক ৩৫১ — যন্ত্র কতটা জরুরি (Salesforce FSM / ServiceTitan-এর "asset criticality"): low, normal, critical। */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('svc_equipment', 'criticality')) {
            Schema::table('svc_equipment', function (Blueprint $t) {
                $t->string('criticality', 10)->default('normal');
            });
        }
    }

    public function down(): void
    {
        Schema::table('svc_equipment', function (Blueprint $t) {
            $t->dropColumn('criticality');
        });
    }
};
