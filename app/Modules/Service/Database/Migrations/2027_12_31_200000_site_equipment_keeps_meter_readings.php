<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * ⭐ সার্ভিসের ফাঁক ২৬১ — বসানো যন্ত্রের মিটারের রিডিং (Salesforce FSM / ServiceTitan-এর "meter readings"): জেনারেটরের চলা ঘণ্টা,
 *   প্রিন্টারের পাতা — কবে, কত, কে লিখলেন; আগের চেয়ে কম লেখা যায় না।
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('svc_equipment_readings')) {
            Schema::create('svc_equipment_readings', function (Blueprint $t) {
                $t->id();
                $t->publicId();
                $t->foreignId('company_id')->constrained('companies', 'id', 'svceqr_company_fk')->cascadeOnDelete();
                $t->foreignId('equipment_id')->constrained('svc_equipment', 'id', 'svceqr_equipment_fk')->cascadeOnDelete();
                $t->decimal('reading', 14, 2);
                $t->date('read_on');
                $t->string('note', 200)->nullable();
                $t->foreignId('created_by')->nullable()->constrained('users', 'id', 'svceqr_user_fk')->nullOnDelete();
                $t->timestamps();

                $t->index(['equipment_id', 'read_on'], 'svceqr_equipment_day');
            });
        }
        if (! Schema::hasColumn('svc_equipment', 'meter_unit')) {
            Schema::table('svc_equipment', function (Blueprint $t) {
                $t->string('meter_unit', 20)->nullable();
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('svc_equipment_readings');
        Schema::table('svc_equipment', function (Blueprint $t) {
            $t->dropColumn('meter_unit');
        });
    }
};
