<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * ⭐ প্রোডাকশন স্যুট, ধাপ ১ (মালিক, ২২ ডিসেম্বর ২০২৬: ক্রয়ের ফ্যাক্টরি ভাগের পরে পুরো উৎপাদন) — BOM আর উৎপাদন আদেশ।
 *
 * ⓘ SAP PP / Dynamics 365 / Odoo MRP-এর ধারা: BOM (কী কত লাগে, অপচয় %, উপজাত, সংস্করণ) → উৎপাদন আদেশ (পরিকল্পিত → ছাড়া →
 *   কাঁচামাল দেওয়া → তৈরি মাল গ্রহণ → বন্ধ)। মজুদ আর খাতা রেস্টুরেন্টের রান্নার একই পথে ([[ProductionService]] — StockService,
 *   CostLayerService); চলতি কাজের (WIP) নিজের ঘর।
 * ⓘ প্রতিটা ধাপ নিজের hasTable পাহারায় — আধা চলা মাইগ্রেশন আবার চালালে থামে না।
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('prd_boms')) {
            Schema::create('prd_boms', function (Blueprint $table): void {
                $table->id();
                $table->publicId();
                $table->foreignId('company_id')->constrained('companies', 'id', 'prdbom_co_fk')->cascadeOnDelete();
                $table->foreignId('product_id')->constrained('inv_products', 'id', 'prdbom_prod_fk')->restrictOnDelete();
                $table->string('code', 30);
                $table->unsignedSmallInteger('version')->default(1);
                // কত একক তৈরি হয় এই তালিকায় (যেমন ১০০ কেজি)
                $table->decimal('yield_qty', 18, 4)->default(1);
                $table->boolean('is_active')->default(true);
                $table->string('note', 300)->nullable();
                $table->foreignId('created_by')->nullable()->constrained('users', 'id', 'prdbom_by_fk')->nullOnDelete();
                $table->timestamps();
                $table->softDeletes();

                $table->unique(['company_id', 'code', 'version'], 'prdbom_code_ver_uq');
                $table->index(['company_id', 'product_id'], 'prdbom_prod_idx');
            });
        }

        if (! Schema::hasTable('prd_bom_lines')) {
            Schema::create('prd_bom_lines', function (Blueprint $table): void {
                $table->id();
                $table->publicId();
                $table->foreignId('bom_id')->constrained('prd_boms', 'id', 'prdbl_bom_fk')->cascadeOnDelete();
                $table->foreignId('product_id')->constrained('inv_products', 'id', 'prdbl_prod_fk')->restrictOnDelete();
                // input = কাঁচামাল/আধা-তৈরি মাল; by_product = সাথে বেরোনো উপজাত (খরচের ভাগ নেয় না, নিজের দরে ঢোকে)
                $table->string('kind', 12)->default('input');
                $table->decimal('qty', 18, 4);
                $table->decimal('scrap_percent', 6, 2)->default(0);
                $table->unsignedSmallInteger('sort')->default(0);
                $table->timestamps();
            });
        }

        if (! Schema::hasTable('prd_orders')) {
            Schema::create('prd_orders', function (Blueprint $table): void {
                $table->id();
                $table->publicId();
                $table->foreignId('company_id')->constrained('companies', 'id', 'prdord_co_fk')->cascadeOnDelete();
                $table->foreignId('branch_id')->nullable()->constrained('branches', 'id', 'prdord_br_fk')->nullOnDelete();
                $table->string('document_no', 30);
                $table->foreignId('bom_id')->constrained('prd_boms', 'id', 'prdord_bom_fk')->restrictOnDelete();
                $table->foreignId('product_id')->constrained('inv_products', 'id', 'prdord_prod_fk')->restrictOnDelete();
                $table->foreignId('warehouse_id')->constrained('inv_warehouses', 'id', 'prdord_wh_fk')->restrictOnDelete();
                $table->date('planned_on');
                $table->decimal('planned_qty', 18, 4);
                $table->decimal('made_qty', 18, 4)->default(0);
                $table->decimal('scrap_qty', 18, 4)->default(0);
                // planned · released · in_progress · done · closed · cancelled
                $table->string('status', 12)->default('planned');
                $table->decimal('material_cost', 18, 4)->default(0);
                $table->decimal('received_cost', 18, 4)->default(0);
                $table->decimal('variance', 18, 4)->default(0);
                $table->string('note', 300)->nullable();
                $table->foreignId('created_by')->nullable()->constrained('users', 'id', 'prdord_by_fk')->nullOnDelete();
                $table->timestamp('closed_at')->nullable();
                $table->timestamps();

                $table->unique(['company_id', 'document_no'], 'prdord_no_uq');
                $table->index(['company_id', 'status'], 'prdord_status_idx');
            });
        }

        if (! Schema::hasTable('prd_order_moves')) {
            Schema::create('prd_order_moves', function (Blueprint $table): void {
                $table->id();
                $table->publicId();
                $table->foreignId('order_id')->constrained('prd_orders', 'id', 'prdmv_ord_fk')->cascadeOnDelete();
                $table->foreignId('product_id')->constrained('inv_products', 'id', 'prdmv_prod_fk')->restrictOnDelete();
                // issue = কাঁচামাল দেওয়া · return = ফেরত কাঁচামাল · output = তৈরি মাল গ্রহণ · by_product · scrap
                $table->string('kind', 12);
                $table->decimal('qty', 18, 4);
                $table->decimal('cost', 18, 4)->default(0);
                $table->date('moved_on');
                $table->foreignId('created_by')->nullable()->constrained('users', 'id', 'prdmv_by_fk')->nullOnDelete();
                $table->timestamps();

                $table->index(['order_id', 'kind'], 'prdmv_ord_kind_idx');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('prd_order_moves');
        Schema::dropIfExists('prd_orders');
        Schema::dropIfExists('prd_bom_lines');
        Schema::dropIfExists('prd_boms');
    }
};
