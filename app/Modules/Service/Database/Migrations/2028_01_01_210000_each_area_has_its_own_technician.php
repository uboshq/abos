<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** ⭐ সার্ভিসের ফাঁক ৩১১ — এলাকার নিজের টেকনিশিয়ান: কোম্পানিতে এক এলাকার একজন। */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('svc_area_technicians')) {
            Schema::create('svc_area_technicians', function (Blueprint $t) {
                $t->id();
                $t->publicId();
                $t->foreignId('company_id')->constrained('companies', 'id', 'svcareat_company_fk')->cascadeOnDelete();
                $t->string('area', 80);
                $t->foreignId('technician_id')->constrained('svc_technicians', 'id', 'svcareat_technician_fk')->cascadeOnDelete();
                $t->foreignId('created_by')->nullable()->constrained('users', 'id', 'svcareat_user_fk')->nullOnDelete();
                $t->timestamps();

                $t->unique(['company_id', 'area'], 'svcareat_company_area');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('svc_area_technicians');
    }
};
