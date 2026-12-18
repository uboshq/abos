<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * ⭐ সার্ভিসের ফাঁক ২৬৫ — বসানো যন্ত্র সরানো বা হাতবদল (FSM-এর "asset relocation / ownership transfer"): আগে কোথায়/কার,
 *   এখন কোথায়/কার, কবে — যন্ত্রের সাথে ইতিহাস থাকে।
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('svc_equipment_moves')) {
            Schema::create('svc_equipment_moves', function (Blueprint $t) {
                $t->id();
                $t->publicId();
                $t->foreignId('company_id')->constrained('companies', 'id', 'svceqm_company_fk')->cascadeOnDelete();
                $t->foreignId('equipment_id')->constrained('svc_equipment', 'id', 'svceqm_equipment_fk')->cascadeOnDelete();
                $t->date('moved_on');
                $t->string('from_customer', 150)->nullable();
                $t->string('from_phone', 30)->nullable();
                $t->string('from_location', 300)->nullable();
                $t->string('to_customer', 150);
                $t->string('to_phone', 30)->nullable();
                $t->string('to_location', 300)->nullable();
                $t->string('note', 200)->nullable();
                $t->foreignId('created_by')->nullable()->constrained('users', 'id', 'svceqm_user_fk')->nullOnDelete();
                $t->timestamps();

                $t->index(['equipment_id', 'moved_on'], 'svceqm_equipment_day');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('svc_equipment_moves');
    }
};
