<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
 * ⭐ প্রক্রিয়ার মাঝে পরিদর্শন আর পণ্যের মাপকাঠির ছক (প্রোডাকশন স্যুট, ২৩ ডিসেম্বর ২০২৬; SAP QM inspection plan + master
 *   inspection characteristics + inspection points, D365 quality orders, Odoo quality control points)।
 *
 * - prd_qc_specs / prd_qc_spec_lines — পণ্য ধরে মাপকাঠি: ওজন, আর্দ্রতা, রং… প্রতিটার একক আর নিচের/উপরের সীমা, বা হ্যাঁ/না।
 * - prd_bom_steps.qc_spec_id — BOM-এর ধাপে পরিদর্শন-বিন্দু: এই ধাপে এই ছক ধরে মাপা হয়।
 * - prd_inprocess_checks / prd_inprocess_check_values — আদেশের এক ধাপে এক পরিদর্শন: পরিদর্শক যা মাপলেন, তখনকার সীমাসহ
 *   (ছক পরে বদলালেও পুরনো রায় বদলায় না); সীমার বাইরে একটাও = নিজে থেকে ফেল।
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('prd_qc_specs')) {
            Schema::create('prd_qc_specs', function (Blueprint $table): void {
                $table->id();
                $table->publicId();
                $table->foreignId('company_id')->constrained('companies', 'id', 'prdqcs_co_fk')->cascadeOnDelete();
                $table->foreignId('product_id')->constrained('inv_products', 'id', 'prdqcs_prod_fk')->restrictOnDelete();
                $table->string('code', 30);
                $table->string('name', 120);
                $table->boolean('is_active')->default(true);
                $table->string('note', 300)->nullable();
                $table->foreignId('created_by')->nullable()->constrained('users', 'id', 'prdqcs_by_fk')->nullOnDelete();
                $table->timestamps();
                $table->unique(['company_id', 'code'], 'prdqcs_code_uq');
                $table->index('product_id', 'prdqcs_prod_idx');
            });
        }

        if (! Schema::hasTable('prd_qc_spec_lines')) {
            Schema::create('prd_qc_spec_lines', function (Blueprint $table): void {
                $table->id();
                $table->publicId();
                $table->foreignId('spec_id')->constrained('prd_qc_specs', 'id', 'prdqcl_spec_fk')->cascadeOnDelete();
                $table->string('name', 80);
                // number · check
                $table->string('kind', 10)->default('number');
                $table->string('unit', 20)->nullable();
                $table->decimal('min_value', 18, 4)->nullable();
                $table->decimal('max_value', 18, 4)->nullable();
                $table->unsignedSmallInteger('sort')->default(0);
                $table->timestamps();
            });
        }

        if (! Schema::hasColumn('prd_bom_steps', 'qc_spec_id')) {
            Schema::table('prd_bom_steps', function (Blueprint $t): void {
                $t->foreignId('qc_spec_id')->nullable()->constrained('prd_qc_specs', 'id', 'prdbs_qcspec_fk')->nullOnDelete();
            });
        }

        if (! Schema::hasTable('prd_inprocess_checks')) {
            Schema::create('prd_inprocess_checks', function (Blueprint $table): void {
                $table->id();
                $table->publicId();
                $table->foreignId('company_id')->constrained('companies', 'id', 'prdipc_co_fk')->cascadeOnDelete();
                $table->foreignId('branch_id')->nullable()->constrained('branches', 'id', 'prdipc_br_fk')->nullOnDelete();
                $table->string('document_no', 40);
                $table->foreignId('order_id')->constrained('prd_orders', 'id', 'prdipc_order_fk')->restrictOnDelete();
                // ⓘ ধাপ BOM-এর সারি — BOM বদলালে সারি নতুন হয়, তাই ধাপের ক্রম আর নামও রাখা
                $table->foreignId('bom_step_id')->nullable()->constrained('prd_bom_steps', 'id', 'prdipc_step_fk')->nullOnDelete();
                $table->unsignedSmallInteger('step_sort')->default(0);
                $table->string('step_name', 120);
                $table->foreignId('spec_id')->constrained('prd_qc_specs', 'id', 'prdipc_spec_fk')->restrictOnDelete();
                $table->date('checked_on');
                // pass · fail
                $table->string('result', 8);
                $table->string('note', 300)->nullable();
                $table->foreignId('created_by')->nullable()->constrained('users', 'id', 'prdipc_by_fk')->nullOnDelete();
                $table->timestamps();
                $table->unique(['company_id', 'document_no'], 'prdipc_no_uq');
                $table->index(['order_id', 'step_sort'], 'prdipc_order_idx');
            });
        }

        if (! Schema::hasTable('prd_inprocess_check_values')) {
            Schema::create('prd_inprocess_check_values', function (Blueprint $table): void {
                $table->id();
                $table->publicId();
                $table->foreignId('check_id')->constrained('prd_inprocess_checks', 'id', 'prdipv_check_fk')->cascadeOnDelete();
                $table->foreignId('spec_line_id')->nullable()->constrained('prd_qc_spec_lines', 'id', 'prdipv_line_fk')->nullOnDelete();
                $table->string('name', 80);
                $table->string('kind', 10);
                $table->string('unit', 20)->nullable();
                $table->decimal('min_value', 18, 4)->nullable();
                $table->decimal('max_value', 18, 4)->nullable();
                $table->decimal('value', 18, 4)->nullable();
                $table->boolean('ok')->nullable();
                $table->boolean('passed');
                $table->timestamps();
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('prd_inprocess_check_values');
        Schema::dropIfExists('prd_inprocess_checks');
        if (Schema::hasColumn('prd_bom_steps', 'qc_spec_id')) {
            Schema::table('prd_bom_steps', function (Blueprint $t): void {
                $t->dropForeign('prdbs_qcspec_fk');
                $t->dropColumn('qc_spec_id');
            });
        }
        Schema::dropIfExists('prd_qc_spec_lines');
        Schema::dropIfExists('prd_qc_specs');
    }
};
