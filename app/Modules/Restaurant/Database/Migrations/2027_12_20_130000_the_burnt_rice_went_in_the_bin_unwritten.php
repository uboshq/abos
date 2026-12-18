<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * ⭐ রেস্টুরেন্টের অপচয় — কী, কত, কেন, কত টাকার (মালিক, ১৭ ডিসেম্বর ২০২৬; [[WastageBook]])।
 * ⓘ মজুদ থেকে নামে মজুদের নিজের পথে ([[StockAdjustmentService::issue()]], কারণের কোড ধরে খাতায়); এখানে রেস্টুরেন্টের
 *   নিজের কথা: কারণের ধরন (পচা, পোড়া, পড়ে যাওয়া…), কোন অর্ডারের লাইন, খরচ।
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('rest_wastage')) {
            Schema::create('rest_wastage', function (Blueprint $table): void {
                $table->id();
                $table->foreignId('company_id')->constrained('companies')->cascadeOnDelete();
                $table->foreignId('branch_id')->nullable()->constrained('branches')->nullOnDelete();
                $table->string('waste_no', 20)->nullable();
                $table->date('trx_date');
                $table->foreignId('product_id')->constrained('inv_products')->restrictOnDelete();
                $table->decimal('qty', 18, 4);
                $table->string('cause', 16);
                $table->foreignId('reason_code_id')->constrained('mdm_reason_codes')->restrictOnDelete();
                $table->foreignId('warehouse_id')->constrained('inv_warehouses')->restrictOnDelete();
                $table->decimal('cost', 18, 4)->default(0);
                $table->boolean('by_recipe')->default(false);
                $table->foreignId('order_line_id')->nullable()->constrained('rest_order_lines')->nullOnDelete();
                $table->string('note', 300)->nullable();
                $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
                $table->timestamps();

                $table->index(['company_id', 'trx_date'], 'rest_wastage_date_idx');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('rest_wastage');
    }
};
