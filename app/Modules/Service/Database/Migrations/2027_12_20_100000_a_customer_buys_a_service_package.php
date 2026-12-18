<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * ⭐ সার্ভিসের ফাঁক ১০৯ (২০ ডিসেম্বর ২০২৬) — আগে কেনা সার্ভিস প্যাকেজ (RepairDesk prepaid): "৩ বার স্ক্রিন প্রোটেক্টর"।
 *
 *  - svc_packages: কোম্পানির প্যাকেজ — কী ঢাকে (দামের তালিকার সারি, না দিলে যেকোনো মজুরির সারি), কয়বার, দাম, কত দিন।
 *  - svc_package_sales: গ্রাহকের কেনা — ⛔ এক গ্রাহক-ID, এক শাখা; ছাড় থাকলে সইয়ের পরে চালু; আগাম টাকা ২১৫৭-এ।
 *  - svc_package_uses: কোন কাজের কোন সারিতে একবার — কতটা আয়ে গেল আর কোন ভাউচারে; ফেরালে উল্টো ভাউচার।
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('svc_packages')) {
            Schema::create('svc_packages', function (Blueprint $table) {
                $table->id();
                $table->foreignId('company_id')->constrained('companies', 'id', 'svcpk_co_fk')->cascadeOnDelete();
                $table->string('code', 40);
                $table->string('name_en', 120);
                $table->string('name_bn', 120)->nullable();
                $table->foreignId('price_item_id')->nullable()->constrained('svc_price_items', 'id', 'svcpk_item_fk')->nullOnDelete();
                $table->unsignedSmallInteger('uses');
                $table->decimal('price', 18, 4);
                $table->unsignedSmallInteger('valid_days')->nullable();
                $table->boolean('is_active')->default(true);
                $table->foreignId('created_by')->nullable()->constrained('users', 'id', 'svcpk_by_fk')->nullOnDelete();
                $table->timestamps();
                $table->unique(['company_id', 'code'], 'svcpk_code_uq');
            });
        }

        if (! Schema::hasTable('svc_package_sales')) {
            Schema::create('svc_package_sales', function (Blueprint $table) {
                $table->id();
                $table->char('public_id', 36)->unique();
                $table->foreignId('company_id')->constrained('companies', 'id', 'svcps_co_fk')->cascadeOnDelete();
                $table->foreignId('branch_id')->constrained('branches', 'id', 'svcps_br_fk')->restrictOnDelete();
                $table->foreignId('customer_id')->constrained('customers', 'id', 'svcps_cus_fk')->restrictOnDelete();
                $table->foreignId('package_id')->constrained('svc_packages', 'id', 'svcps_pk_fk')->restrictOnDelete();
                $table->unsignedSmallInteger('uses_total');
                $table->unsignedSmallInteger('uses_left');
                $table->decimal('list_price', 18, 4);
                $table->decimal('discount', 18, 4)->default(0);
                $table->decimal('price', 18, 4);
                $table->foreignId('money_account_id')->nullable()->constrained('accounts', 'id', 'svcps_money_fk')->nullOnDelete();
                $table->string('status', 16)->default('waiting');
                $table->date('expires_on')->nullable();
                $table->foreignId('sale_voucher_id')->nullable()->constrained('vouchers', 'id', 'svcps_sale_v_fk')->nullOnDelete();
                $table->foreignId('close_voucher_id')->nullable()->constrained('vouchers', 'id', 'svcps_close_v_fk')->nullOnDelete();
                $table->string('note', 300)->nullable();
                $table->foreignId('sold_by')->nullable()->constrained('users', 'id', 'svcps_by_fk')->nullOnDelete();
                $table->foreignId('approved_by')->nullable()->constrained('users', 'id', 'svcps_ok_fk')->nullOnDelete();
                $table->timestamp('approved_at')->nullable();
                $table->timestamps();
                $table->index(['company_id', 'customer_id', 'status'], 'svcps_cus_ix');
            });
        }

        if (! Schema::hasTable('svc_package_uses')) {
            Schema::create('svc_package_uses', function (Blueprint $table) {
                $table->id();
                $table->foreignId('company_id')->constrained('companies', 'id', 'svcpu_co_fk')->cascadeOnDelete();
                $table->foreignId('package_sale_id')->constrained('svc_package_sales', 'id', 'svcpu_sale_fk')->cascadeOnDelete();
                $table->foreignId('job_card_id')->constrained('svc_job_cards', 'id', 'svcpu_job_fk')->cascadeOnDelete();
                $table->foreignId('quote_line_id')->nullable()->constrained('svc_job_quote_lines', 'id', 'svcpu_line_fk')->nullOnDelete();
                $table->decimal('value', 18, 4);
                $table->foreignId('voucher_id')->nullable()->constrained('vouchers', 'id', 'svcpu_v_fk')->nullOnDelete();
                $table->timestamp('reversed_at')->nullable();
                $table->foreignId('reverse_voucher_id')->nullable()->constrained('vouchers', 'id', 'svcpu_rv_fk')->nullOnDelete();
                $table->foreignId('used_by')->nullable()->constrained('users', 'id', 'svcpu_by_fk')->nullOnDelete();
                $table->timestamps();
                $table->index(['job_card_id', 'reversed_at'], 'svcpu_job_ix');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('svc_package_uses');
        Schema::dropIfExists('svc_package_sales');
        Schema::dropIfExists('svc_packages');
    }
};
