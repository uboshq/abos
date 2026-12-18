<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * ⭐ সার্ভিসের ফাঁক ২৬২ — বসানো যন্ত্রের প্রতিটা সার্ভিসের খাতা (ServiceTitan-এর "maintenance history"): কবে, কে, কী করা হলো,
 *   তখন মিটার কত, সময়মতো না দেরিতে (পরের সার্ভিসের দিনের সাথে মিলিয়ে)।
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('svc_equipment_services')) {
            Schema::create('svc_equipment_services', function (Blueprint $t) {
                $t->id();
                $t->publicId();
                $t->foreignId('company_id')->constrained('companies', 'id', 'svceqs_company_fk')->cascadeOnDelete();
                $t->foreignId('equipment_id')->constrained('svc_equipment', 'id', 'svceqs_equipment_fk')->cascadeOnDelete();
                $t->date('done_on');
                $t->date('was_due_on')->nullable();
                $t->decimal('reading', 14, 2)->nullable();
                $t->string('note', 300)->nullable();
                $t->foreignId('done_by')->nullable()->constrained('users', 'id', 'svceqs_user_fk')->nullOnDelete();
                $t->timestamps();

                $t->index(['company_id', 'done_on'], 'svceqs_company_day');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('svc_equipment_services');
    }
};
