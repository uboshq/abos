<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * ⭐ CRM ষষ্ঠ তালিকা ৪২ — শাখার প্রেরক ([[BranchSender]], [[SalesEmails]])।
 *
 *  - crm_branch_senders: কোন শাখার ১:১ মেইল কোন ভাগের মেইলবক্স থেকে যায় (Mail-এর বাক্সের public_id — CRM Mail-এর টেবিল ছোঁয় না)।
 * ⓘ প্রতি শাখায় একটা; না থাকলে কর্মীর নিজের বাক্স।
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('crm_branch_senders')) {
            return;
        }
        Schema::create('crm_branch_senders', function (Blueprint $table): void {
            $table->id();
            $table->publicId();
            $table->foreignId('company_id')->constrained('companies', 'id', 'crmbs_co_fk')->cascadeOnDelete();
            $table->foreignId('branch_id')->constrained('branches', 'id', 'crmbs_br_fk')->cascadeOnDelete();
            $table->string('mailbox', 64);
            $table->foreignId('created_by')->nullable()->constrained('users', 'id', 'crmbs_by_fk')->nullOnDelete();
            $table->timestamps();

            $table->unique(['company_id', 'branch_id'], 'crmbs_branch_uq');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('crm_branch_senders');
    }
};
