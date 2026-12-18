<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * ⭐ CRM তৃতীয় ফাঁক ১৯ — লিড আর গ্রাহকের রেকর্ডের নিজের নিয়ম ([[RecordRuleBook]])।
 *
 * ⓘ শাখা ফাঁকা = সব শাখায়। শর্ত (when_field = when_value) দিলে তবেই নিয়ম খাটে। regex নেই, ইচ্ছাকৃত — বাইরের লেখা
 *   ধাঁধা সার্ভার আটকে দিতে পারত; বাঁধা নিয়মের তালিকাই।
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('crm_record_rules')) {
            Schema::create('crm_record_rules', function (Blueprint $table): void {
                $table->id();
                $table->publicId();
                $table->foreignId('company_id')->constrained('companies')->cascadeOnDelete();
                $table->foreignId('branch_id')->nullable()->constrained('branches', 'id', 'crmrr_br_fk')->nullOnDelete();
                $table->string('object', 10);
                $table->string('field', 40);
                $table->string('rule', 20);
                $table->string('value', 200)->nullable();
                $table->string('when_field', 40)->nullable();
                $table->string('when_value', 100)->nullable();
                $table->string('message', 200);
                $table->boolean('is_active')->default(true);
                $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
                $table->timestamps();

                $table->index(['company_id', 'object', 'is_active'], 'crmrr_co_obj_ix');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('crm_record_rules');
    }
};
