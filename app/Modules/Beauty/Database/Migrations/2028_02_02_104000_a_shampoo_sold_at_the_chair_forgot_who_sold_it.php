<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
 * ⭐ বিউটি — বিলের লাইনে কে করলেন/বেচলেন (abos-64; CO, ১৯ ডিসেম্বর): POS-এর বিল-লাইনে কর্মীর ঘর নেই, তাই চেয়ারে বেচা
 *   শ্যাম্পুর লাইন শুধু নামের বর্ণনা নিয়ে যেত — Commission ইঞ্জিন পণ্যের কমিশন ধরতে পারত না। এখানে লাইন → কর্মী।
 * ⓘ কেবল যে লাইনে কর্মী আছে; বিক্রয়ের টেবিলে হাত নেই।
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('bw_bill_lines')) {
            return;
        }
        Schema::create('bw_bill_lines', function (Blueprint $t): void {
            $t->id();
            $t->foreignId('company_id')->constrained('companies', 'id', 'bwbl_company_fk')->cascadeOnDelete();
            $t->foreignId('branch_id')->nullable()->constrained('branches', 'id', 'bwbl_branch_fk')->nullOnDelete();
            $t->foreignId('sales_invoice_id')->constrained('sal_invoices', 'id', 'bwbl_invoice_fk')->cascadeOnDelete();
            $t->foreignId('sales_invoice_line_id')->constrained('sal_invoice_lines', 'id', 'bwbl_line_fk')->cascadeOnDelete();
            $t->unsignedBigInteger('product_id');
            $t->foreignId('professional_id')->constrained('bw_professionals', 'id', 'bwbl_professional_fk')->cascadeOnDelete();
            $t->string('kind', 10);
            $t->publicId();
            $t->timestamps();
            $t->unique('sales_invoice_line_id', 'bwbl_line_unique');
            $t->index(['professional_id', 'created_at'], 'bwbl_pro_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('bw_bill_lines');
    }
};
