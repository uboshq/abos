<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * ⭐ বিউটি একাডেমি (পরিকল্পনা ১৭: "কোর্স, ব্যাচ, ছাত্র, কিস্তিতে ফি, হাজিরা, সার্টিফিকেট"; B0 নকশা ১.৪) — Service Mgt।
 * ⛔ FK-র নাম bwac* দিয়ে (MySQL-এ নাম গোটা ডাটাবেজে এক)।
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('bw_courses')) {
            Schema::create('bw_courses', function (Blueprint $t) {
                $t->id();
                $t->publicId();
                $t->foreignId('company_id')->constrained('companies', 'id', 'bwacc_company_fk')->cascadeOnDelete();
                $t->string('code', 30);
                $t->string('name', 150);
                $t->unsignedSmallInteger('hours')->nullable();
                $t->decimal('fee', 18, 4)->default(0);
                $t->unsignedTinyInteger('installments')->default(1);
                $t->decimal('min_attendance', 5, 2)->default(80);
                $t->boolean('active')->default(true);
                $t->timestamps();
                $t->unique(['company_id', 'code'], 'bwacc_code_uq');
            });
        }

        if (! Schema::hasTable('bw_batches')) {
            Schema::create('bw_batches', function (Blueprint $t) {
                $t->id();
                $t->publicId();
                $t->foreignId('company_id')->constrained('companies', 'id', 'bwacb_company_fk')->cascadeOnDelete();
                $t->foreignId('course_id')->constrained('bw_courses', 'id', 'bwacb_course_fk')->restrictOnDelete();
                $t->foreignId('branch_id')->constrained('branches', 'id', 'bwacb_branch_fk')->restrictOnDelete();
                $t->string('name', 120);
                $t->date('starts_on');
                $t->date('ends_on')->nullable();
                $t->unsignedSmallInteger('capacity')->default(20);
                $t->foreignId('trainer_id')->nullable()->constrained('bw_professionals', 'id', 'bwacb_trainer_fk')->nullOnDelete();
                $t->string('state', 12)->default('open'); // open | running | closed
                $t->string('recognized_ref', 60)->nullable();
                $t->timestamps();
                $t->index(['company_id', 'state'], 'bwacb_state_idx');
            });
        }

        if (! Schema::hasTable('bw_students')) {
            Schema::create('bw_students', function (Blueprint $t) {
                $t->id();
                $t->publicId();
                $t->foreignId('company_id')->constrained('companies', 'id', 'bwacs_company_fk')->cascadeOnDelete();
                $t->unsignedBigInteger('customer_id')->nullable();
                $t->string('name', 120);
                $t->string('phone', 30)->nullable();
                $t->timestamps();
                $t->index(['company_id', 'phone'], 'bwacs_phone_idx');
            });
        }

        if (! Schema::hasTable('bw_enrolments')) {
            Schema::create('bw_enrolments', function (Blueprint $t) {
                $t->id();
                $t->publicId();
                $t->foreignId('company_id')->constrained('companies', 'id', 'bwace_company_fk')->cascadeOnDelete();
                $t->foreignId('batch_id')->constrained('bw_batches', 'id', 'bwace_batch_fk')->restrictOnDelete();
                $t->foreignId('student_id')->constrained('bw_students', 'id', 'bwace_student_fk')->restrictOnDelete();
                $t->decimal('fee', 18, 4);
                $t->decimal('discount', 18, 4)->default(0);
                $t->string('state', 12)->default('active'); // active | completed | dropped
                $t->string('certificate_no', 40)->nullable();
                $t->date('certified_on')->nullable();
                $t->foreignId('created_by')->nullable()->constrained('users', 'id', 'bwace_created_by_fk')->nullOnDelete();
                $t->timestamps();
                $t->unique(['batch_id', 'student_id'], 'bwace_once');
                $t->unique(['company_id', 'certificate_no'], 'bwace_cert_uq');
            });
        }

        if (! Schema::hasTable('bw_enrolment_dues')) {
            Schema::create('bw_enrolment_dues', function (Blueprint $t) {
                $t->id();
                $t->publicId();
                $t->foreignId('company_id')->constrained('companies', 'id', 'bwacd_company_fk')->cascadeOnDelete();
                $t->foreignId('enrolment_id')->constrained('bw_enrolments', 'id', 'bwacd_enrolment_fk')->cascadeOnDelete();
                $t->unsignedTinyInteger('seq');
                $t->date('due_on');
                $t->decimal('amount', 18, 4);
                $t->decimal('paid', 18, 4)->default(0);
                $t->timestamps();
                $t->unique(['enrolment_id', 'seq'], 'bwacd_seq_uq');
            });
        }

        if (! Schema::hasTable('bw_enrolment_payments')) {
            Schema::create('bw_enrolment_payments', function (Blueprint $t) {
                $t->id();
                $t->publicId();
                $t->foreignId('company_id')->constrained('companies', 'id', 'bwacp_company_fk')->cascadeOnDelete();
                $t->foreignId('enrolment_id')->constrained('bw_enrolments', 'id', 'bwacp_enrolment_fk')->restrictOnDelete();
                $t->decimal('amount', 18, 4);
                $t->date('paid_on');
                $t->foreignId('voucher_id')->nullable()->constrained('vouchers', 'id', 'bwacp_voucher_fk')->nullOnDelete();
                $t->string('booked_to', 10); // advance (২১৬১) | income (৪৩৮০)
                $t->string('recognized_ref', 60)->nullable();
                $t->foreignId('created_by')->nullable()->constrained('users', 'id', 'bwacp_created_by_fk')->nullOnDelete();
                $t->timestamps();
            });
        }

        if (! Schema::hasTable('bw_attendances')) {
            Schema::create('bw_attendances', function (Blueprint $t) {
                $t->id();
                $t->publicId();
                $t->foreignId('company_id')->constrained('companies', 'id', 'bwaca_company_fk')->cascadeOnDelete();
                $t->foreignId('enrolment_id')->constrained('bw_enrolments', 'id', 'bwaca_enrolment_fk')->cascadeOnDelete();
                $t->date('date');
                $t->boolean('present')->default(false);
                $t->timestamps();
                $t->unique(['enrolment_id', 'date'], 'bwaca_once');
            });
        }
    }

    public function down(): void
    {
        foreach (['bw_attendances', 'bw_enrolment_payments', 'bw_enrolment_dues', 'bw_enrolments', 'bw_students', 'bw_batches', 'bw_courses'] as $table) {
            Schema::dropIfExists($table);
        }
    }
};
