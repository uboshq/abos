<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * ⭐ সার্ভিসের ফাঁক ২৩৬ — গ্রাহকের জায়গায় বসানো যন্ত্রের খাতা (ServiceTitan / Salesforce FSM-এর "installed base / customer assets"):
 *   অফিসের এসি, জেনারেটর, সার্ভার, সিসিটিভি — কার, কোথায়, সিরিয়াল, কবে বসানো, কত মাস পরপর সার্ভিস, পরের সার্ভিস কবে।
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('svc_equipment')) {
            Schema::create('svc_equipment', function (Blueprint $t) {
                $t->id();
                $t->publicId();
                $t->foreignId('company_id')->constrained()->cascadeOnDelete();
                $t->unsignedBigInteger('customer_id')->nullable()->index();
                $t->string('customer_name', 150);
                $t->string('customer_phone', 30)->nullable();
                $t->string('name', 120);
                $t->string('brand', 60)->nullable();
                $t->string('model', 80)->nullable();
                $t->string('serial_no', 80)->nullable();
                $t->string('location', 300)->nullable();
                $t->date('installed_on')->nullable();
                $t->unsignedSmallInteger('interval_months')->nullable();
                $t->date('last_service_on')->nullable();
                $t->date('next_service_on')->nullable();
                $t->string('note', 300)->nullable();
                $t->boolean('is_active')->default(true);
                $t->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
                $t->timestamps();

                $t->index(['company_id', 'is_active', 'next_service_on'], 'svc_equipment_due');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('svc_equipment');
    }
};
