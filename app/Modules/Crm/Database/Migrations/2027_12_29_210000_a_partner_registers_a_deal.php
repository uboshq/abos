<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * ⭐ CRM তৃতীয় ফাঁক ২০ — পার্টনার পোর্টাল আর ডিল রেজিস্ট্রেশন (Salesforce PRM / HubSpot partner deal registration)।
 *
 * ⓘ পার্টনারের নিজের দরজা: ব্যক্তিগত লিংক (৪০ অক্ষর, ডাটাবেজে কেবল sha256) + নিজের পাসওয়ার্ড। লিংক কোম্পানি চেনায়
 *   (picks_its_company), পাসওয়ার্ড মানুষটাকে। প্রথম পাসওয়ার্ড পার্টনার নিজেই বসান — আমন্ত্রণ ৭ দিনের; কর্মী পাসওয়ার্ড জানেন না।
 * ⓘ রেজিস্ট্রেশন অনুমোদনে লিড খোলে ([[LeadIntake]]) আর পার্টনার ৯০ দিনের সুরক্ষা পান — সেই সময়ে একই ফোনের অন্য
 *   পার্টনারের রেজিস্ট্রেশন অনুমোদন হয় না। শাখা = পার্টনারের শাখা।
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('crm_partners')) {
            Schema::create('crm_partners', function (Blueprint $table): void {
                $table->id();
                $table->publicId();
                $table->foreignId('company_id')->constrained('companies')->cascadeOnDelete();
                $table->foreignId('branch_id')->constrained('branches', 'id', 'crmptn_br_fk')->restrictOnDelete();
                $table->string('name', 150);
                $table->string('contact_name', 150)->nullable();
                $table->string('email', 190);
                $table->string('phone', 32)->nullable();
                $table->char('door_hash', 64)->unique('crmptn_door_uq');
                $table->string('password')->nullable();
                $table->timestamp('invite_until')->nullable();
                $table->boolean('is_active')->default(true);
                $table->timestamp('last_login_at')->nullable();
                $table->foreignId('owner_user_id')->constrained('users', 'id', 'crmptn_own_fk')->restrictOnDelete();
                $table->foreignId('created_by')->nullable()->constrained('users', 'id', 'crmptn_by_fk')->nullOnDelete();
                $table->timestamps();

                $table->unique(['company_id', 'email'], 'crmptn_mail_uq');
            });
        }

        if (! Schema::hasTable('crm_deal_registrations')) {
            Schema::create('crm_deal_registrations', function (Blueprint $table): void {
                $table->id();
                $table->publicId();
                $table->foreignId('company_id')->constrained('companies')->cascadeOnDelete();
                $table->foreignId('branch_id')->constrained('branches', 'id', 'crmdr_br_fk')->restrictOnDelete();
                $table->foreignId('partner_id')->constrained('crm_partners', 'id', 'crmdr_ptn_fk')->restrictOnDelete();
                $table->string('prospect', 150);
                $table->string('contact_person', 150)->nullable();
                $table->string('phone', 32);
                $table->string('phone_digits', 20);
                $table->string('email', 190)->nullable();
                $table->decimal('expected_value', 15, 2)->nullable();
                $table->date('expected_close')->nullable();
                $table->text('notes')->nullable();
                $table->string('status', 12)->default('pending');
                $table->string('clash', 20)->nullable();
                $table->foreignId('decided_by')->nullable()->constrained('users', 'id', 'crmdr_dec_fk')->nullOnDelete();
                $table->timestamp('decided_at')->nullable();
                $table->string('decision_note', 300)->nullable();
                $table->date('protected_until')->nullable();
                $table->foreignId('lead_id')->nullable()->constrained('sal_leads', 'id', 'crmdr_lead_fk')->nullOnDelete();
                $table->timestamps();

                $table->index(['company_id', 'status'], 'crmdr_co_st_ix');
                $table->index(['company_id', 'phone_digits'], 'crmdr_co_ph_ix');
                $table->index(['partner_id', 'created_at'], 'crmdr_ptn_ix');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('crm_deal_registrations');
        Schema::dropIfExists('crm_partners');
    }
};
