<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * CRM দ্বিতীয় ফাঁক ৭ (২০ ডিসেম্বর ২০২৬): পাঠানো কাগজ কে কখন খুলল, কতক্ষণ দেখল (HubSpot Documents, Zoho) — কোটেশনের লিংক আর
 * বিক্রয়কর্মীর ভাগ করা PDF, দুটোরই প্রতিটি দেখা এক সারি ([[DocViews]])।
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('crm_shared_docs')) {
            Schema::create('crm_shared_docs', function (Blueprint $table) {
                $table->id();
                $table->publicId();
                $table->foreignId('company_id')->constrained('companies', 'id', 'crmsd_co_fk')->cascadeOnDelete();
                $table->foreignId('branch_id')->nullable()->constrained('branches', 'id', 'crmsd_br_fk')->nullOnDelete();
                $table->string('title', 160);
                $table->foreignId('lead_id')->nullable()->constrained('sal_leads', 'id', 'crmsd_ld_fk')->nullOnDelete();
                $table->foreignId('customer_id')->nullable()->constrained('customers', 'id', 'crmsd_cu_fk')->nullOnDelete();
                $table->foreignId('opportunity_id')->nullable()->constrained('sal_opportunities', 'id', 'crmsd_op_fk')->nullOnDelete();
                /* ⓘ লিংকের চাবি কেবল sha256 — আসলটা একবারই দেখানো হয় */
                $table->char('token_hash', 64)->unique('crmsd_tok_uq');
                $table->timestamp('expires_at');
                $table->timestamp('revoked_at')->nullable();
                $table->foreignId('created_by')->constrained('users', 'id', 'crmsd_us_fk')->restrictOnDelete();
                $table->timestamps();

                $table->index(['company_id', 'opportunity_id'], 'crmsd_op_ix');
                $table->index(['company_id', 'customer_id'], 'crmsd_cu_ix');
                $table->index(['company_id', 'lead_id'], 'crmsd_ld_ix');
            });
        }

        if (! Schema::hasTable('crm_doc_views')) {
            Schema::create('crm_doc_views', function (Blueprint $table) {
                $table->id();
                $table->publicId();
                $table->foreignId('company_id')->constrained('companies', 'id', 'crmdv_co_fk')->cascadeOnDelete();
                $table->foreignId('quote_link_id')->nullable()->constrained('crm_quote_links', 'id', 'crmdv_ql_fk')->cascadeOnDelete();
                $table->foreignId('shared_doc_id')->nullable()->constrained('crm_shared_docs', 'id', 'crmdv_sd_fk')->cascadeOnDelete();
                $table->timestamp('viewed_at');
                $table->unsignedInteger('seconds')->default(0);
                $table->timestamp('last_beat_at')->nullable();
                $table->char('ip_hash', 64)->nullable();
                $table->string('agent', 120)->nullable();
                $table->timestamps();

                $table->index(['quote_link_id', 'viewed_at'], 'crmdv_ql_ix');
                $table->index(['shared_doc_id', 'viewed_at'], 'crmdv_sd_ix');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('crm_doc_views');
        Schema::dropIfExists('crm_shared_docs');
    }
};
