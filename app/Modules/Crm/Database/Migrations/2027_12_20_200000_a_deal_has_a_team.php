<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * ⭐ CRM দ্বিতীয় ফাঁক ১০ — সুযোগের দল আর গ্রাহকের দল (SF Opportunity/Account Teams): কে, কোন ভূমিকায়, দেখা না লেখা ([[Teams]])।
 *
 * ⓘ একটা সারি হয় একটা সুযোগের, নয়তো একটা গ্রাহকের (দুটোর একটা ঠিক); একই মানুষ একই দলে একবারই।
 * ⓘ গ্রাহকের দলে থাকা মানে সেই গ্রাহকের সব সুযোগ — নতুনগুলোও — একই অধিকারে।
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('crm_team_members')) {
            Schema::create('crm_team_members', function (Blueprint $table): void {
                $table->id();
                $table->publicId();
                $table->foreignId('company_id')->constrained('companies')->cascadeOnDelete();
                $table->foreignId('opportunity_id')->nullable()->constrained('sal_opportunities')->cascadeOnDelete();
                $table->foreignId('customer_id')->nullable()->constrained('customers')->cascadeOnDelete();
                $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
                $table->string('role', 32);
                $table->string('access', 8);
                $table->foreignId('added_by')->nullable()->constrained('users')->nullOnDelete();
                $table->timestamps();

                $table->unique(['opportunity_id', 'user_id']);
                $table->unique(['customer_id', 'user_id']);
                $table->index(['company_id', 'user_id']);
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('crm_team_members');
    }
};
