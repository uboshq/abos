<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * ⭐ সার্ভিসের ফাঁক ৩৫৩ — টেকনিশিয়ানের পরামর্শ (ServiceTitan-এর "recommendations" / Salesforce FSM-এর "opportunities from the field"):
 *   ভিজিটে চোখে পড়া আর কোনো কাজ — কী, আনুমানিক দাম, কত তাড়াতাড়ি; পরে বিক্রি হলো, না "না" বললেন।
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('svc_visit_recommendations')) {
            Schema::create('svc_visit_recommendations', function (Blueprint $t) {
                $t->id();
                $t->publicId();
                $t->foreignId('company_id')->constrained('companies', 'id', 'svcvrec_company_fk')->cascadeOnDelete();
                $t->foreignId('branch_id')->nullable()->constrained('branches', 'id', 'svcvrec_branch_fk')->nullOnDelete();
                $t->foreignId('field_visit_id')->constrained('svc_field_visits', 'id', 'svcvrec_visit_fk')->cascadeOnDelete();
                $t->foreignId('job_card_id')->nullable()->constrained('svc_job_cards', 'id', 'svcvrec_job_fk')->nullOnDelete();
                $t->foreignId('equipment_id')->nullable()->constrained('svc_equipment', 'id', 'svcvrec_equipment_fk')->nullOnDelete();
                $t->foreignId('technician_id')->nullable()->constrained('svc_technicians', 'id', 'svcvrec_technician_fk')->nullOnDelete();
                $t->string('work', 300);
                $t->decimal('est_amount', 14, 4)->nullable();
                $t->string('urgency', 10)->default('soon');
                $t->string('state', 10)->default('open');
                $t->string('decided_note', 200)->nullable();
                $t->timestamp('decided_at')->nullable();
                $t->foreignId('decided_by')->nullable()->constrained('users', 'id', 'svcvrec_decided_by_fk')->nullOnDelete();
                $t->foreignId('created_by')->nullable()->constrained('users', 'id', 'svcvrec_created_by_fk')->nullOnDelete();
                $t->timestamps();

                $t->index(['state', 'created_at'], 'svcvrec_state');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('svc_visit_recommendations');
    }
};
