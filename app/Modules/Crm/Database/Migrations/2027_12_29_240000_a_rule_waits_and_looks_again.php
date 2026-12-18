<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * ⭐ CRM চতুর্থ ফাঁক ২৭ — নিয়মে অপেক্ষার ধাপ ([[Workflows]]): "X দিন পরে, শর্ত তখনো সত্য হলে, কাজ করো"
 * (Salesforce Flow-এর scheduled path / HubSpot-এর delay + re-check)।
 *
 * ⓘ crm_workflows.wait_days — ০ মানে আগের মতোই সাথে সাথে; ১–৯০ মানে অপেক্ষা।
 * ⓘ crm_workflow_waits — অপেক্ষার সারি; ঘড়ি সময়ে জাগায়, শর্ত আবার দেখে, তারপর একটা চলার খাতা (crm_workflow_runs) লিখে সারিটা সরায়।
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('crm_workflows') && ! Schema::hasColumn('crm_workflows', 'wait_days')) {
            Schema::table('crm_workflows', function (Blueprint $table): void {
                $table->unsignedSmallInteger('wait_days')->default(0)->after('actions');
            });
        }

        if (! Schema::hasTable('crm_workflow_waits')) {
            Schema::create('crm_workflow_waits', function (Blueprint $table): void {
                $table->id();
                $table->publicId();
                $table->foreignId('company_id')->constrained('companies', 'id', 'crmww_co_fk')->cascadeOnDelete();
                $table->foreignId('workflow_id')->constrained('crm_workflows', 'id', 'crmww_wk_fk')->cascadeOnDelete();
                $table->string('subject_type', 20);
                $table->unsignedBigInteger('subject_id');
                $table->timestamp('due_at');
                $table->timestamps();

                $table->unique(['workflow_id', 'subject_type', 'subject_id'], 'crmww_once_uq');
                $table->index(['company_id', 'due_at'], 'crmww_due_ix');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('crm_workflow_waits');
        if (Schema::hasColumn('crm_workflows', 'wait_days')) {
            Schema::table('crm_workflows', fn (Blueprint $table) => $table->dropColumn('wait_days'));
        }
    }
};
