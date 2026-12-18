<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * ⭐ CRM পঞ্চম ফাঁক ৩২ — আবার কেনার মনে করানো ([[Repurchase]])।
 * ⓘ নিয়ম: পণ্যের শ্রেণি আর দিন (যেমন ফেস ওয়াশ ৪৫ দিন), কার হাতে কাজ যাবে। মনে করানো: একটা কেনার জন্য একবারই একটা কাজ —
 *   একই নিয়ম, একই গ্রাহক, একই শেষ-কেনার দিন দুবার নয় (অনন্য চাবি)। নিজে থেকে কোনো SMS যায় না, কেবল কর্মীর কাজ।
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('crm_repurchase_rules')) {
            Schema::create('crm_repurchase_rules', function (Blueprint $table): void {
                $table->id();
                $table->publicId();
                $table->foreignId('company_id')->constrained('companies', 'id', 'crmrr_co_fk')->cascadeOnDelete();
                /* ⛔ শাখার দেয়াল — নিয়ম একটা শাখার গ্রাহকদের জন্যই, কাজও সেই শাখায় */
                $table->foreignId('branch_id')->constrained('branches', 'id', 'crmrr_br_b_fk')->cascadeOnDelete();
                $table->foreignId('category_id')->constrained('mdm_product_categories', 'id', 'crmrr_cat_fk')->cascadeOnDelete();
                $table->unsignedSmallInteger('days');
                $table->foreignId('owner_user_id')->constrained('users', 'id', 'crmrr_owner_fk')->cascadeOnDelete();
                $table->boolean('is_active')->default(true);
                $table->foreignId('created_by')->nullable()->constrained('users', 'id', 'crmrr_by_fk')->nullOnDelete();
                $table->timestamps();

                $table->unique(['company_id', 'branch_id', 'category_id'], 'crmrr_cat_uq');
            });
        }

        if (! Schema::hasTable('crm_repurchase_reminders')) {
            Schema::create('crm_repurchase_reminders', function (Blueprint $table): void {
                $table->id();
                $table->publicId();
                $table->foreignId('company_id')->constrained('companies', 'id', 'crmrm_co_fk')->cascadeOnDelete();
                $table->foreignId('branch_id')->constrained('branches', 'id', 'crmrm_br_fk')->cascadeOnDelete();
                $table->foreignId('rule_id')->constrained('crm_repurchase_rules', 'id', 'crmrm_rule_fk')->cascadeOnDelete();
                $table->foreignId('customer_id')->constrained('customers', 'id', 'crmrm_cust_fk')->cascadeOnDelete();
                $table->date('bought_on');
                $table->foreignId('activity_id')->nullable()->constrained('crm_activities', 'id', 'crmrm_act_fk')->nullOnDelete();
                $table->timestamps();

                $table->unique(['rule_id', 'customer_id', 'bought_on'], 'crmrm_once_uq');
                $table->index(['company_id', 'created_at'], 'crmrm_co_at_ix');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('crm_repurchase_reminders');
        Schema::dropIfExists('crm_repurchase_rules');
    }
};
