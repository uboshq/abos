<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
 * ⭐ বদল — ক্রেতার পুরনো ফোন নতুন বিলের একটা অংশ শোধ করে (মালিক, ১১ ডিসেম্বর ২০২৬; গ্যাজেট কাউন্টার, NEXUS-এর একই হিসাব)।
 *
 * ⓘ `inv_products.used_twin_of` — পুরনো ফোনের নিজের পণ্য ("… (পুরনো)", কোড `-U`), নতুনটার জোড়া। ⛔ একই পণ্যে রাখলে নতুন
 *   আর পুরনো ফোনের দাম এক FIFO স্তরে মিশত: পুরনো ফোন বেচলে নতুনের দাম খরচে যেত, মুনাফা দুইদিকেই মিথ্যা।
 * ⓘ `sal_trade_ins` — বদলের কাগজ (EX-…): কার ফোন, কোন নম্বর, কোন গ্রেড, কত টাকায়, কোন বিলে খরচ হল।
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('inv_products', function (Blueprint $t): void {
            $t->foreignId('used_twin_of')->nullable()->constrained('inv_products')->nullOnDelete();
            $t->unique(['company_id', 'used_twin_of']);
        });

        Schema::create('sal_trade_ins', function (Blueprint $t): void {
            $t->id();
            $t->publicId();
            $t->foreignId('company_id')->constrained('companies')->cascadeOnDelete();
            $t->foreignId('branch_id')->nullable()->constrained('branches')->nullOnDelete();
            $t->string('document_no', 40)->nullable();
            $t->date('trx_date');
            $t->string('status', 12)->default('spent');

            // কার ফোন — নামের ক্রেতা; পরিচয় আর ঘোষণা
            $t->foreignId('customer_id')->constrained('customers')->restrictOnDelete();
            $t->string('seller_nid', 30);
            $t->boolean('declared')->default(false);
            $t->boolean('data_wiped')->default(false);
            $t->foreignId('neir_checked_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamp('neir_checked_at')->nullable();

            // কোন ফোন
            $t->foreignId('model_product_id')->constrained('inv_products')->restrictOnDelete();
            $t->foreignId('used_product_id')->constrained('inv_products')->restrictOnDelete();
            $t->foreignId('serial_number_id')->nullable()->constrained('inv_serial_numbers')->nullOnDelete();
            $t->foreignId('grade_id')->constrained('inv_used_grades')->restrictOnDelete();
            $t->foreignId('warehouse_id')->constrained('inv_warehouses')->restrictOnDelete();
            $t->string('accessories', 300)->nullable();

            // কত টাকায়, আর কোন বিলে খরচ
            $t->decimal('price', 18, 4);
            $t->foreignId('sales_invoice_id')->nullable()->constrained('sal_invoices')->nullOnDelete();

            $t->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamps();
            $t->softDeletes();

            $t->unique(['company_id', 'document_no']);
            $t->index(['company_id', 'sales_invoice_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('sal_trade_ins');

        Schema::table('inv_products', function (Blueprint $t): void {
            $t->dropUnique(['company_id', 'used_twin_of']);
            $t->dropConstrainedForeignId('used_twin_of');
        });
    }
};
