<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * ⭐ সার্ভিসের ফাঁক ৩৩৯ — যন্ত্র বন্ধ থাকার খাতা (Salesforce FSM / Zoho FSM-এর "asset downtime"): কবে বন্ধ হলো, কবে চালু হলো, কেন, কে লিখলেন —
 *   চুক্তির uptime আর বন্ধ থাকার দিন গোনার জন্য।
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('svc_equipment_downtimes')) {
            Schema::create('svc_equipment_downtimes', function (Blueprint $t) {
                $t->id();
                $t->publicId();
                $t->foreignId('company_id')->constrained('companies', 'id', 'svceqdown_company_fk')->cascadeOnDelete();
                $t->foreignId('equipment_id')->constrained('svc_equipment', 'id', 'svceqdown_equipment_fk')->cascadeOnDelete();
                $t->timestamp('down_at');
                $t->timestamp('up_at')->nullable();
                $t->string('note', 200)->nullable();
                $t->foreignId('down_by')->nullable()->constrained('users', 'id', 'svceqdown_down_by_fk')->nullOnDelete();
                $t->foreignId('up_by')->nullable()->constrained('users', 'id', 'svceqdown_up_by_fk')->nullOnDelete();
                $t->timestamps();

                $t->index(['equipment_id', 'up_at'], 'svceqdown_open');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('svc_equipment_downtimes');
    }
};
