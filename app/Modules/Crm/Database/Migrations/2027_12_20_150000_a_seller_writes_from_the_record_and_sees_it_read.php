<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * CRM দ্বিতীয় ফাঁক ৪ (২০ ডিসেম্বর ২০২৬): রেকর্ড থেকে ১:১ মেইল — তৈরি লেখা (টেমপ্লেট) আর খোলা/ক্লিকের খবর
 * (HubSpot sales email tracking, Zoho SalesInbox, SF Inbox) — [[SalesEmails]]।
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('crm_email_templates')) {
            Schema::create('crm_email_templates', function (Blueprint $table) {
                $table->id();
                $table->publicId();
                $table->foreignId('company_id')->constrained('companies', 'id', 'crmet_co_fk')->cascadeOnDelete();
                /* ⓘ null = সবার; না হলে কেবল এই কর্মীর নিজের */
                $table->foreignId('owner_user_id')->nullable()->constrained('users', 'id', 'crmet_ow_fk')->cascadeOnDelete();
                $table->string('name', 120);
                $table->string('subject', 200);
                $table->text('body');
                $table->unsignedInteger('uses')->default(0);
                $table->boolean('is_active')->default(true);
                $table->foreignId('created_by')->nullable()->constrained('users', 'id', 'crmet_us_fk')->nullOnDelete();
                $table->timestamps();

                $table->index(['company_id', 'is_active'], 'crmet_co_ix');
            });
        }

        if (! Schema::hasTable('crm_tracked_emails')) {
            Schema::create('crm_tracked_emails', function (Blueprint $table) {
                $table->id();
                $table->publicId();
                $table->foreignId('company_id')->constrained('companies', 'id', 'crmte_co_b_fk')->cascadeOnDelete();
                $table->foreignId('user_id')->constrained('users', 'id', 'crmte_us_fk')->restrictOnDelete();
                $table->foreignId('lead_id')->nullable()->constrained('sal_leads', 'id', 'crmte_ld_fk')->nullOnDelete();
                $table->foreignId('customer_id')->nullable()->constrained('customers', 'id', 'crmte_cu_fk')->nullOnDelete();
                $table->foreignId('opportunity_id')->nullable()->constrained('sal_opportunities', 'id', 'crmte_op_fk')->nullOnDelete();
                $table->foreignId('template_id')->nullable()->constrained('crm_email_templates', 'id', 'crmte_tp_fk')->nullOnDelete();
                $table->string('to_email', 200);
                $table->string('subject', 200);
                $table->text('body');
                $table->string('message_id', 300)->nullable();
                $table->char('track_token', 40)->unique('crmte_tok_uq');
                $table->timestamp('sent_at');
                $table->timestamp('opened_at')->nullable();
                $table->unsignedInteger('open_count')->default(0);
                $table->timestamp('clicked_at')->nullable();
                $table->unsignedInteger('click_count')->default(0);
                $table->string('last_clicked_url', 2000)->nullable();
                $table->timestamps();

                $table->index(['company_id', 'user_id', 'sent_at'], 'crmte_us_ix');
                $table->index(['company_id', 'lead_id'], 'crmte_ld_ix');
                $table->index(['company_id', 'customer_id'], 'crmte_cu_ix');
                $table->index(['company_id', 'opportunity_id'], 'crmte_op_ix');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('crm_tracked_emails');
        Schema::dropIfExists('crm_email_templates');
    }
};
