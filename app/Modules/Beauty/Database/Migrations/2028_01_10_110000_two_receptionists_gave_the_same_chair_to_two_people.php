<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * ⭐ বিউটি B2 — রোস্টার, বুকিং, লাইন, অবস্থার ইতিহাস, অপেক্ষার তালিকা, আর দ্বৈত বুকিংয়ের দেয়াল (নকশার অংশ ১.২)।
 * ⛔ bw_slot_holds-এর unique(holder, holder_id, slot_minute) = একই কর্মী/রিসোর্সের একই ৫ মিনিটে দুটো বুকিং ডাটাবেসই ফিরিয়ে দেয়।
 * ⓘ ওয়াক-ইনের টোকেন (bw_queue_tickets) আর টিপ abos-64-এর migration-এ (fe/beauty-foh)।
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('bw_shifts')) {
            Schema::create('bw_shifts', function (Blueprint $t): void {
                $t->id();
                $t->foreignId('company_id')->constrained('companies')->cascadeOnDelete();
                $t->foreignId('professional_id')->constrained('bw_professionals')->cascadeOnDelete();
                $t->foreignId('branch_id')->constrained('branches')->cascadeOnDelete();
                $t->date('date');
                $t->time('start');
                $t->time('end');
                $t->json('breaks')->nullable();
                $t->uuid('public_id')->unique();
                $t->timestamps();
                $t->index(['branch_id', 'date']);
                $t->index(['professional_id', 'date']);
            });
        }

        if (! Schema::hasTable('bw_appointments')) {
            Schema::create('bw_appointments', function (Blueprint $t): void {
                $t->id();
                $t->foreignId('company_id')->constrained('companies')->cascadeOnDelete();
                $t->foreignId('branch_id')->constrained('branches')->cascadeOnDelete();
                $t->unsignedBigInteger('customer_id')->nullable();
                $t->string('channel', 12);
                $t->string('state', 16);
                $t->dateTime('starts_at');
                $t->dateTime('ends_at');
                $t->string('group_key', 40)->nullable();
                $t->string('idempotency_key', 80)->nullable();
                $t->decimal('deposit_due', 18, 4)->default(0);
                $t->decimal('deposit_paid', 18, 4)->default(0);
                $t->text('notes')->nullable();
                $t->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
                $t->uuid('public_id')->unique();
                $t->timestamps();
                $t->index(['branch_id', 'starts_at']);
                $t->index(['customer_id']);
                $t->index(['company_id', 'state']);
                $t->unique(['company_id', 'idempotency_key']);
            });
        }

        if (! Schema::hasTable('bw_appointment_lines')) {
            Schema::create('bw_appointment_lines', function (Blueprint $t): void {
                $t->id();
                $t->foreignId('company_id')->constrained('companies')->cascadeOnDelete();
                $t->foreignId('appointment_id')->constrained('bw_appointments')->cascadeOnDelete();
                $t->foreignId('service_id')->constrained('bw_services');
                $t->foreignId('variant_id')->nullable()->constrained('bw_service_variants')->nullOnDelete();
                $t->foreignId('professional_id')->nullable()->constrained('bw_professionals')->nullOnDelete();
                $t->dateTime('starts_at');
                $t->dateTime('ends_at');
                $t->decimal('price', 18, 4)->default(0);
                $t->boolean('any_pro')->default(false);
                $t->uuid('public_id')->unique();
                $t->timestamps();
                $t->index(['professional_id', 'starts_at']);
            });
        }

        if (! Schema::hasTable('bw_slot_holds')) {
            Schema::create('bw_slot_holds', function (Blueprint $t): void {
                $t->id();
                $t->foreignId('company_id')->constrained('companies')->cascadeOnDelete();
                $t->foreignId('branch_id')->constrained('branches')->cascadeOnDelete();
                $t->string('holder', 10);
                $t->unsignedBigInteger('holder_id');
                $t->dateTime('slot_minute');
                $t->foreignId('appointment_line_id')->nullable()->constrained('bw_appointment_lines')->cascadeOnDelete();
                $t->dateTime('expires_at')->nullable();
                $t->uuid('public_id')->unique();
                $t->timestamps();
                $t->index(['appointment_line_id']);
                $t->unique(['holder', 'holder_id', 'slot_minute']);
            });
        }

        if (! Schema::hasTable('bw_appointment_states')) {
            Schema::create('bw_appointment_states', function (Blueprint $t): void {
                $t->id();
                $t->foreignId('company_id')->constrained('companies')->cascadeOnDelete();
                $t->foreignId('appointment_id')->constrained('bw_appointments')->cascadeOnDelete();
                $t->string('from', 16)->nullable();
                $t->string('to', 16);
                $t->foreignId('by')->nullable()->constrained('users')->nullOnDelete();
                $t->dateTime('at');
                $t->string('reason', 300)->nullable();
                $t->uuid('public_id')->unique();
                $t->timestamps();
                $t->index(['appointment_id']);
            });
        }

        if (! Schema::hasTable('bw_waitlist')) {
            Schema::create('bw_waitlist', function (Blueprint $t): void {
                $t->id();
                $t->foreignId('company_id')->constrained('companies')->cascadeOnDelete();
                $t->foreignId('branch_id')->constrained('branches')->cascadeOnDelete();
                $t->unsignedBigInteger('customer_id')->nullable();
                $t->foreignId('service_id')->constrained('bw_services')->cascadeOnDelete();
                $t->dateTime('wanted_from');
                $t->dateTime('wanted_to');
                $t->dateTime('notified_at')->nullable();
                $t->uuid('public_id')->unique();
                $t->timestamps();
                $t->index(['branch_id', 'wanted_from']);
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('bw_waitlist');
        Schema::dropIfExists('bw_appointment_states');
        Schema::dropIfExists('bw_slot_holds');
        Schema::dropIfExists('bw_appointment_lines');
        Schema::dropIfExists('bw_appointments');
        Schema::dropIfExists('bw_shifts');
    }
};
