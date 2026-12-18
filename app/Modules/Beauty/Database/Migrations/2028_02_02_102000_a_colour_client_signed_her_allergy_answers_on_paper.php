<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
 * ⭐ বিউটি — সম্মতি ফর্ম (B0 নকশা ১.৩ `bw_consent_forms`, `bw_consents`; নমুনা ট্যাব ৮ "সম্মতি ফর্ম · হেয়ার কালার")।
 *
 * গ্রাহক সেবার আগে নিজের ফোনে বা দোকানের ট্যাবে পূরণ করেন; উত্তর আর সই স্বাস্থ্যের তথ্য — এনক্রিপ্ট করে রাখা,
 * দেখা কেবল `beauty.consent.view_sensitive`-এ, প্রতিটা দেখা অডিটে।
 * ⓘ ফর্ম বদলালে সংস্করণ বাড়ে; পূরণ করা সম্মতি যে সংস্করণে সই হয়েছিল সেটাই রাখে (প্রশ্নসহ)।
 * ⛔ FK-র নাম `bwc_` দিয়ে।
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('bw_consent_forms')) {
            Schema::create('bw_consent_forms', function (Blueprint $t): void {
                $t->id();
                $t->publicId();
                $t->foreignId('company_id')->constrained('companies', 'id', 'bwc_form_company_fk')->cascadeOnDelete();
                $t->string('name', 120);
                $t->unsignedInteger('version')->default(1);
                $t->json('questions');
                $t->boolean('photo_question')->default(true);
                $t->boolean('is_active')->default(true);
                $t->foreignId('created_by')->nullable()->constrained('users', 'id', 'bwc_form_created_by_fk')->nullOnDelete();
                $t->timestamps();
            });
        }

        if (! Schema::hasTable('bw_consents')) {
            Schema::create('bw_consents', function (Blueprint $t): void {
                $t->id();
                $t->publicId();
                $t->foreignId('company_id')->constrained('companies', 'id', 'bwc_company_fk')->cascadeOnDelete();
                $t->foreignId('branch_id')->constrained('branches', 'id', 'bwc_branch_fk')->cascadeOnDelete();
                $t->foreignId('form_id')->constrained('bw_consent_forms', 'id', 'bwc_form_fk')->cascadeOnDelete();
                $t->unsignedInteger('version');
                $t->json('questions');
                $t->foreignId('customer_id')->nullable()->constrained('customers', 'id', 'bwc_customer_fk')->nullOnDelete();
                $t->foreignId('appointment_id')->nullable()->constrained('bw_appointments', 'id', 'bwc_appointment_fk')->nullOnDelete();
                $t->foreignId('queue_ticket_id')->nullable()->constrained('bw_queue_tickets', 'id', 'bwc_queue_ticket_fk')->nullOnDelete();
                $t->string('signer_name', 80)->nullable();
                $t->string('phone', 20)->nullable();
                $t->string('token', 64)->unique('bwc_token_unique');
                $t->text('answers')->nullable();
                $t->longText('signature')->nullable();
                $t->boolean('photo_consent')->default(false);
                $t->timestamp('sent_at')->nullable();
                $t->timestamp('signed_at')->nullable();
                $t->foreignId('created_by')->nullable()->constrained('users', 'id', 'bwc_created_by_fk')->nullOnDelete();
                $t->timestamps();

                $t->index(['company_id', 'appointment_id'], 'bwc_appointment_idx');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('bw_consents');
        Schema::dropIfExists('bw_consent_forms');
    }
};
