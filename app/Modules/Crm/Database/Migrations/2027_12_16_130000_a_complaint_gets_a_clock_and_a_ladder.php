<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * CRM ধাপ C3 (১৬ ডিসেম্বর ২০২৬): সেবা ও অভিযোগের ভিত — NEXUS-এর portal_support_tickets, crm_ticket_messages,
 * crm_sla_policies, crm_ticket_escalations, crm_ticket_routes-এর গড়ন থেকে (nexus-kit/crm)।
 *
 *  - crm_desk_settings: কোম্পানির এক সারি — সতর্ক করার ভাগ (%), আর টিকিটের তত্ত্বাবধায়ক।
 *  - crm_desk_members: কে টিকিট ধরেন, একসাথে কয়টা, আর তাঁর দলনেতা কে।
 *  - crm_sla_policies: অগ্রাধিকার প্রতি প্রথম উত্তর আর সমাধানের ঘণ্টা (না লিখলে পণ্যের শুরুর ঘণ্টা)।
 *  - crm_tickets: অভিযোগ বা সেবার অনুরোধ — শাখার গ্রাহক (বা শুধু নাম-ফোন), ঘড়ি, অবস্থা, CSAT।
 *  - crm_ticket_messages: গ্রাহককে উত্তর বা ভেতরের নোট — শুধু যোগ হয়।
 *  - crm_ticket_escalations: দেরির সিঁড়ি — প্রতি টিকিটে প্রতি ধাপ একবার।
 *  - crm_ticket_routes: কে কখন টিকিট পেলেন, কেন — শুধু যোগ হয়।
 *
 * ⛔ শাখা: টিকিট শাখার (`branch_id` বাধ্যতামূলক), গ্রাহক-ID সেই শাখারই। অন্য শাখার একই মানুষ = আলাদা গ্রাহক।
 * ⓘ মেরামতের জব কার্ড এখানে নয় — সেটা সার্ভিস ম্যানেজমেন্ট মডিউলের।
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('crm_desk_settings')) {
            Schema::create('crm_desk_settings', function (Blueprint $table) {
                $table->id();
                $table->foreignId('company_id')->constrained('companies', 'id', 'crmds_co_fk')->cascadeOnDelete();
                /* ⓘ প্রথম উত্তরের সময়ের কত ভাগ পেরোলে ধরা মানুষকে সতর্ক করা হবে; ০ = কখনো না */
                $table->unsignedTinyInteger('warn_percent')->default(75);
                $table->foreignId('supervisor_user_id')->nullable()->constrained('users', 'id', 'crmds_sup_fk')->nullOnDelete();
                $table->timestamps();

                $table->unique('company_id', 'crmds_co_uq');
            });
        }

        if (! Schema::hasTable('crm_desk_members')) {
            Schema::create('crm_desk_members', function (Blueprint $table) {
                $table->id();
                $table->foreignId('company_id')->constrained('companies', 'id', 'crmdm_co_fk')->cascadeOnDelete();
                $table->foreignId('user_id')->constrained('users', 'id', 'crmdm_user_fk')->cascadeOnDelete();
                $table->foreignId('lead_user_id')->nullable()->constrained('users', 'id', 'crmdm_lead_fk')->nullOnDelete();
                $table->unsignedSmallInteger('capacity')->default(10);
                $table->boolean('is_active')->default(true);
                $table->timestamps();

                $table->unique(['company_id', 'user_id'], 'crmdm_uq');
            });
        }

        if (! Schema::hasTable('crm_sla_policies')) {
            Schema::create('crm_sla_policies', function (Blueprint $table) {
                $table->id();
                $table->foreignId('company_id')->constrained('companies', 'id', 'crmsla_co_fk')->cascadeOnDelete();
                /* ⓘ low, normal, high, urgent */
                $table->string('priority', 10);
                $table->unsignedSmallInteger('first_response_hours');
                $table->unsignedSmallInteger('resolve_hours');
                $table->timestamps();

                $table->unique(['company_id', 'priority'], 'crmsla_uq');
            });
        }

        if (! Schema::hasTable('crm_tickets')) {
            Schema::create('crm_tickets', function (Blueprint $table) {
                $table->id();
                $table->publicId();
                $table->foreignId('company_id')->constrained('companies', 'id', 'crmtk_co_fk')->cascadeOnDelete();
                $table->foreignId('branch_id')->constrained('branches', 'id', 'crmtk_br_fk')->restrictOnDelete();
                $table->string('ticket_no', 30);
                $table->foreignId('customer_id')->nullable()->constrained('customers', 'id', 'crmtk_cus_fk')->restrictOnDelete();
                $table->string('contact_name', 200)->nullable();
                $table->string('contact_mobile', 30)->nullable();
                /* ⓘ কোন বিলের অভিযোগ — ঐচ্ছিক */
                $table->foreignId('invoice_id')->nullable()->constrained('sal_invoices', 'id', 'crmtk_inv_fk')->nullOnDelete();
                $table->string('subject', 255);
                $table->text('description')->nullable();
                $table->string('category', 80)->nullable();
                /* ⓘ phone, walk_in, shop, email, whatsapp, facebook, instagram, chat, portal */
                $table->string('channel', 12)->default('phone');
                /* ⓘ low, normal, high, urgent */
                $table->string('priority', 10)->default('normal');
                /* ⓘ open, in_progress, resolved, closed */
                $table->string('status', 12)->default('open');
                $table->foreignId('assignee_user_id')->nullable()->constrained('users', 'id', 'crmtk_as_fk')->nullOnDelete();
                $table->timestamp('first_response_due')->nullable();
                $table->timestamp('resolve_due')->nullable();
                $table->timestamp('first_responded_at')->nullable();
                $table->timestamp('resolved_at')->nullable();
                $table->timestamp('closed_at')->nullable();
                $table->timestamp('escalated_at')->nullable();
                $table->unsignedTinyInteger('csat_score')->nullable();
                $table->foreignId('created_by')->nullable()->constrained('users', 'id', 'crmtk_cb_fk')->nullOnDelete();
                $table->timestamps();

                $table->unique(['company_id', 'ticket_no'], 'crmtk_no_uq');
                $table->index(['company_id', 'status', 'resolve_due'], 'crmtk_due_ix');
                $table->index(['customer_id', 'created_at'], 'crmtk_cus_ix');
            });
        }

        if (! Schema::hasTable('crm_ticket_messages')) {
            Schema::create('crm_ticket_messages', function (Blueprint $table) {
                $table->id();
                $table->foreignId('company_id')->constrained('companies', 'id', 'crmtm_co_fk')->cascadeOnDelete();
                $table->foreignId('ticket_id')->constrained('crm_tickets', 'id', 'crmtm_tk_fk')->cascadeOnDelete();
                $table->text('body');
                $table->boolean('is_internal')->default(false);
                $table->foreignId('author_user_id')->nullable()->constrained('users', 'id', 'crmtm_au_fk')->nullOnDelete();
                $table->timestamps();

                $table->index(['ticket_id', 'id'], 'crmtm_tk_ix');
            });
        }

        if (! Schema::hasTable('crm_ticket_escalations')) {
            Schema::create('crm_ticket_escalations', function (Blueprint $table) {
                $table->id();
                $table->foreignId('company_id')->constrained('companies', 'id', 'crmte_co_fk')->cascadeOnDelete();
                $table->foreignId('ticket_id')->constrained('crm_tickets', 'id', 'crmte_tk_fk')->cascadeOnDelete();
                /* ⓘ warning, first_answer_late, resolution_late */
                $table->string('level', 20);
                $table->foreignId('holder_user_id')->nullable()->constrained('users', 'id', 'crmte_hd_fk')->nullOnDelete();
                $table->json('told_user_ids');
                $table->timestamp('due_at');
                $table->timestamp('at');

                $table->unique(['ticket_id', 'level'], 'crmte_uq');
            });
        }

        if (! Schema::hasTable('crm_ticket_routes')) {
            Schema::create('crm_ticket_routes', function (Blueprint $table) {
                $table->id();
                $table->foreignId('company_id')->constrained('companies', 'id', 'crmtr_co_fk')->cascadeOnDelete();
                $table->foreignId('ticket_id')->constrained('crm_tickets', 'id', 'crmtr_tk_fk')->cascadeOnDelete();
                /* ⓘ auto, manual, waiting */
                $table->string('kind', 8);
                $table->foreignId('user_id')->nullable()->constrained('users', 'id', 'crmtr_us_fk')->nullOnDelete();
                $table->unsignedSmallInteger('load_before')->nullable();
                $table->unsignedSmallInteger('capacity')->nullable();
                $table->string('reason', 255)->nullable();
                $table->foreignId('routed_by')->nullable()->constrained('users', 'id', 'crmtr_by_fk')->nullOnDelete();
                $table->timestamp('routed_at');

                $table->index(['ticket_id', 'id'], 'crmtr_tk_ix');
            });
        }
    }

    public function down(): void
    {
        foreach (['crm_ticket_routes', 'crm_ticket_escalations', 'crm_ticket_messages', 'crm_tickets', 'crm_sla_policies',
            'crm_desk_members', 'crm_desk_settings'] as $table) {
            Schema::dropIfExists($table);
        }
    }
};
