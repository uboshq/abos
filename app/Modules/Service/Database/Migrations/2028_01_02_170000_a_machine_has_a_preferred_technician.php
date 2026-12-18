<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** ⭐ সার্ভিসের ফাঁক ৩৫৯ — যন্ত্রের পছন্দের টেকনিশিয়ান (ServiceTitan / Salesforce FSM-এর "preferred resource"): যিনি যন্ত্রটা সবচেয়ে ভালো চেনেন। */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('svc_equipment', 'preferred_technician_id')) {
            Schema::table('svc_equipment', function (Blueprint $t) {
                $t->foreignId('preferred_technician_id')->nullable()->constrained('svc_technicians', 'id', 'svceqpref_technician_fk')->nullOnDelete();
            });
        }
    }

    public function down(): void
    {
        Schema::table('svc_equipment', function (Blueprint $t) {
            $t->dropForeign('svceqpref_technician_fk');
            $t->dropColumn('preferred_technician_id');
        });
    }
};
