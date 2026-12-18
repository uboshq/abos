<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * ⭐ সার্ভিসের ফাঁক ৩২৯ — দুজনের ভিজিট (ServiceTitan / Salesforce FSM-এর "crew / multi-technician appointment"): ভারী যন্ত্র, এসি বসানো —
 *   প্রধান টেকনিশিয়ানের সাথে একজন সহকারী; সহকারীর সময়ও আটকে যায় (একই সময়ে অন্য ভিজিট নয়)।
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('svc_field_visits', 'helper_technician_id')) {
            Schema::table('svc_field_visits', function (Blueprint $t) {
                $t->foreignId('helper_technician_id')->nullable()->constrained('svc_technicians', 'id', 'svcfvhelp_technician_fk')->nullOnDelete();
            });
        }
    }

    public function down(): void
    {
        Schema::table('svc_field_visits', function (Blueprint $t) {
            $t->dropForeign('svcfvhelp_technician_fk');
            $t->dropColumn('helper_technician_id');
        });
    }
};
