<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * ⭐ মজুদ ধরে রাখা — কারও জন্য মাল আলাদা (মালিক, MRG, ২০ ডিসেম্বর ২০২৬; [[CustomerHold]] · [[CustomerHolds]])।
 *
 * ⓘ online: একটা নতুন টেবিল, পুরনো কিছু বদলায় না। মাল আটকায় মজুদের নিজের খাতায় ([[StockService::hold()]]), এই টেবিল কেবল
 *   বলে কার জন্য, কতদিন, কেন। ফেরত: টেবিল মোছে; খাতার আটকানো সারি থাকে (মুক্ত করুন আগে)।
 * ⛔ FK-র নাম `sch_` দিয়ে — MySQL-এ নাম গোটা ডাটাবেসে একটাই।
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('sal_customer_holds')) {
            return;
        }

        Schema::create('sal_customer_holds', function (Blueprint $table) {
            $table->id();
            $table->publicId();
            $table->foreignId('company_id')->constrained('companies', indexName: 'sch_company_fk')->cascadeOnDelete();
            $table->unsignedBigInteger('branch_id')->nullable();
            $table->unsignedBigInteger('customer_id');
            $table->unsignedBigInteger('product_id');
            $table->unsignedBigInteger('warehouse_id');
            $table->unsignedBigInteger('batch_id')->nullable();
            $table->unsignedBigInteger('reason_code_id');
            $table->decimal('qty', 18, 4);
            $table->date('keep_until');
            $table->string('note', 300);
            $table->string('status', 16)->default('held');
            $table->dateTime('released_at')->nullable();
            $table->unsignedBigInteger('released_by')->nullable();
            // ⓘ hand = "মুক্ত করুন" চাপা; expired = দিন পেরিয়ে রাতের কমান্ড
            $table->string('released_why', 16)->nullable();
            $table->unsignedBigInteger('created_by')->nullable();
            $table->timestamps();

            $table->foreign('customer_id', 'sch_customer_fk')->references('id')->on('customers');
            $table->foreign('product_id', 'sch_product_fk')->references('id')->on('inv_products');
            $table->foreign('warehouse_id', 'sch_warehouse_fk')->references('id')->on('inv_warehouses');
            $table->index(['company_id', 'status', 'keep_until'], 'sch_open_by_day');
            $table->index(['company_id', 'product_id', 'status'], 'sch_open_by_product');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('sal_customer_holds');
    }
};
