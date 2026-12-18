<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * CRM বাড়তি অংশ — নিয়মে চলা কাজ (workflow builder, ১৭ ডিসেম্বর ২০২৬; আন্তর্জাতিক মানের ফাঁক, C6+):
 * "যখন X ঘটে, আর এই শর্তগুলো মেলে, তখন এই কাজগুলো করো" — কোম্পানি নিজে লেখে, কোড বদলাতে হয় না।
 *
 * ⓘ শর্ত আর কাজ জানা তালিকা থেকেই (যা খুশি কোড নয়); প্রতিটা নিয়ম একই জিনিসে একবারই চলে, ফল খাতায় থাকে।
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('crm_workflows')) {
            Schema::create('crm_workflows', function (Blueprint $table) {
                $table->id();
                $table->foreignId('company_id')->constrained('companies', 'id', 'crmwk_co_fk')->cascadeOnDelete();
                $table->string('name', 150);
                $table->string('trigger', 40);
                $table->json('conditions')->nullable();
                $table->json('actions');
                $table->unsignedSmallInteger('sort_order')->default(100);
                $table->boolean('is_active')->default(true);
                $table->foreignId('created_by')->nullable()->constrained('users', 'id', 'crmwk_by_fk')->nullOnDelete();
                $table->timestamps();

                $table->index(['company_id', 'trigger', 'is_active'], 'crmwk_trg_ix');
            });
        }

        if (! Schema::hasTable('crm_workflow_runs')) {
            Schema::create('crm_workflow_runs', function (Blueprint $table) {
                $table->id();
                $table->foreignId('company_id')->constrained('companies', 'id', 'crmwr_co_fk')->cascadeOnDelete();
                $table->foreignId('workflow_id')->constrained('crm_workflows', 'id', 'crmwr_wk_fk')->cascadeOnDelete();
                $table->string('subject_type', 20);
                $table->unsignedBigInteger('subject_id');
                $table->string('status', 10);
                $table->json('detail')->nullable();
                $table->timestamp('at');

                $table->unique(['workflow_id', 'subject_type', 'subject_id'], 'crmwr_once_uq');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('crm_workflow_runs');
        Schema::dropIfExists('crm_workflows');
    }
};
