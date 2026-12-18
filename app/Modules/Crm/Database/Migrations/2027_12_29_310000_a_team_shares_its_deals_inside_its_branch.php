<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * ⭐ CRM পঞ্চম ফাঁক ৩৮ — শেয়ারিং নিয়ম (Salesforce sharing rules; [[SharingRules]])।
 *
 *  - crm_sharing_rules: এক দলের (এলাকার দল, crm_territories) ডিল আরেক দল দেখবে বা বদলাবে — একটা শাখার ভেতরেই।
 * ⛔ শাখা বাধ্যতামূলক; শাখার দেয়াল আর ডিলারের দেয়াল নিয়ম পেরোয় না — শেয়ার কেবল তার ভেতরে।
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('crm_sharing_rules')) {
            Schema::create('crm_sharing_rules', function (Blueprint $table): void {
                $table->id();
                $table->publicId();
                $table->foreignId('company_id')->constrained('companies', 'id', 'crmshr_co_fk')->cascadeOnDelete();
                $table->foreignId('branch_id')->constrained('branches', 'id', 'crmshr_br_fk')->cascadeOnDelete();
                $table->foreignId('from_territory_id')->constrained('crm_territories', 'id', 'crmshr_from_fk')->cascadeOnDelete();
                $table->foreignId('to_territory_id')->constrained('crm_territories', 'id', 'crmshr_to_fk')->cascadeOnDelete();
                /* ⓘ view — দেখা; edit — দেখা আর বদলানো */
                $table->string('access', 10)->default('view');
                $table->boolean('is_active')->default(true);
                $table->foreignId('created_by')->nullable()->constrained('users', 'id', 'crmshr_by_fk')->nullOnDelete();
                $table->timestamps();

                $table->unique(['company_id', 'branch_id', 'from_territory_id', 'to_territory_id'], 'crmshr_uq');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('crm_sharing_rules');
    }
};
