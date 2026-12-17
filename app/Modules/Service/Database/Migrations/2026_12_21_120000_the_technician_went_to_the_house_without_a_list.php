<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * ⭐ S6 (মালিকের OK, ১৭ ডিসেম্বর ২০২৬) ধাপ ৩ — মাঠের সেবা (পরিকল্পনার অংশ ১৪)।
 * ⓘ কাজটা গ্রাহকের বাসা/অফিসে: ঠিকানা, দিন আর সময়, কোন টেকনিশিয়ান; পথে → পৌঁছলেন → কাজ শেষে গ্রাহকের সই।
 * ⓘ সই = পর্দায় আঁকা ছবি (PNG), সঙ্গে সইকারীর নাম; গ্রাহক না থাকলে "ব্যর্থ" আর কারণ।
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('svc_field_visits')) {
            return;
        }
        Schema::create('svc_field_visits', function (Blueprint $t): void {
            $t->id();
            $t->foreignId('company_id')->constrained('companies')->cascadeOnDelete();
            $t->foreignId('branch_id')->nullable()->constrained('branches')->nullOnDelete();
            $t->foreignId('job_card_id')->constrained('svc_job_cards')->cascadeOnDelete();
            $t->foreignId('technician_id')->nullable()->constrained('svc_technicians')->nullOnDelete();
            $t->text('address');
            $t->string('contact_phone', 30)->nullable();
            $t->decimal('latitude', 10, 7)->nullable();
            $t->decimal('longitude', 10, 7)->nullable();
            $t->dateTime('scheduled_at');
            $t->unsignedSmallInteger('duration_minutes')->default(60);
            $t->string('state', 20)->default('planned');
            $t->string('purpose', 300)->nullable();
            $t->dateTime('started_at')->nullable();
            $t->dateTime('arrived_at')->nullable();
            $t->dateTime('finished_at')->nullable();
            $t->text('work_done')->nullable();
            $t->string('signer_name', 120)->nullable();
            $t->longText('signature')->nullable();
            $t->string('fail_reason', 300)->nullable();
            $t->foreignId('finished_by')->nullable()->constrained('users')->nullOnDelete();
            $t->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $t->uuid('public_id')->unique();
            $t->timestamps();
            $t->index(['company_id', 'scheduled_at', 'state']);
            $t->index(['technician_id', 'scheduled_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('svc_field_visits');
    }
};
