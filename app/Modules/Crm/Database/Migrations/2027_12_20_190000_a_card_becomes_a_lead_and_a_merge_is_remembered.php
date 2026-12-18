<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * ⭐ CRM দ্বিতীয় ফাঁক ৯ — দুই লিড এক করা হলে কী ছিল, কী এল, কী সরল, কে করলেন — খাতায় থাকে ([[LeadDuplicates::merge()]])।
 *
 * ⓘ আগে একত্র করলে বাদ পড়া লিডটা কেবল "হারা — Merged into LD-…" হয়ে থাকত; কোন ঘর রাখা লিডে গেল, কয়টা কাজ সরল, তা কোথাও ছিল না।
 * ⓘ ভিজিটিং কার্ডের ছবি লিডের সংযুক্তি হয় (AttachmentEngine, entity crm_lead_card) — আলাদা টেবিল লাগে না।
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('crm_lead_merges')) {
            Schema::create('crm_lead_merges', function (Blueprint $table): void {
                $table->id();
                $table->publicId();
                $table->foreignId('company_id')->constrained('companies')->cascadeOnDelete();
                $table->foreignId('branch_id')->nullable()->constrained('branches')->nullOnDelete();
                $table->foreignId('kept_lead_id')->constrained('sal_leads')->cascadeOnDelete();
                $table->foreignId('dropped_lead_id')->constrained('sal_leads')->cascadeOnDelete();
                $table->string('dropped_no', 64);
                $table->json('dropped_before');
                $table->json('filled');
                $table->json('moved');
                $table->foreignId('merged_by')->nullable()->constrained('users')->nullOnDelete();
                $table->timestamp('merged_at');
                $table->timestamps();

                $table->index(['company_id', 'kept_lead_id']);
                $table->index(['company_id', 'dropped_lead_id']);
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('crm_lead_merges');
    }
};
