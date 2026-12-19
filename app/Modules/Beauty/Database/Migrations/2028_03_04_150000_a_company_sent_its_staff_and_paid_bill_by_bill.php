<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * ⭐ কর্পোরেট বাকি (পরিকল্পনার সারি ৫৭; ১৯ ডিসেম্বর ২০২৬; [[\App\Modules\Beauty\Customers\CorporateAccounts]])।
 *
 * - bw_corporate_accounts — কোন গ্রাহক (প্রতিষ্ঠান) সেলুনে বাকির খাতা খুলেছেন, কর্মীপ্রতি মাসের সীমা; প্রতিষ্ঠান একবারই।
 * - bw_corporate_members — প্রতিষ্ঠানের কোন কর্মী তার নামে সেবা নেন; এক অতিথি এক প্রতিষ্ঠানেই।
 * - bw_corporate_charges — কোন বিউটি বিল প্রতিষ্ঠানের নামে গেল, কার সেবা; বিলটা Sales-এর বাকি-বিক্রি (প্রতিষ্ঠানের পাওনায়), নিজের খাতা নয়।
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('bw_corporate_accounts')) {
            Schema::create('bw_corporate_accounts', function (Blueprint $t): void {
                $t->id();
                $t->publicId();
                $t->foreignId('company_id')->constrained('companies', 'id', 'bwca_company_fk')->cascadeOnDelete();
                $t->foreignId('customer_id')->constrained('customers', 'id', 'bwca_customer_fk')->restrictOnDelete();
                $t->decimal('member_monthly_limit', 18, 4)->nullable();
                $t->boolean('is_active')->default(true);
                $t->foreignId('created_by')->nullable()->constrained('users', 'id', 'bwca_user_fk')->nullOnDelete();
                $t->timestamps();
                $t->unique(['company_id', 'customer_id'], 'bwca_customer_uq');
            });
        }
        if (! Schema::hasTable('bw_corporate_members')) {
            Schema::create('bw_corporate_members', function (Blueprint $t): void {
                $t->id();
                $t->publicId();
                $t->foreignId('company_id')->constrained('companies', 'id', 'bwcm_company_fk')->cascadeOnDelete();
                $t->foreignId('corporate_account_id')->constrained('bw_corporate_accounts', 'id', 'bwcm_account_fk')->cascadeOnDelete();
                $t->foreignId('customer_id')->constrained('customers', 'id', 'bwcm_customer_fk')->cascadeOnDelete();
                $t->boolean('is_active')->default(true);
                $t->foreignId('created_by')->nullable()->constrained('users', 'id', 'bwcm_user_fk')->nullOnDelete();
                $t->timestamps();
                $t->unique(['company_id', 'customer_id'], 'bwcm_customer_uq');
            });
        }
        if (! Schema::hasTable('bw_corporate_charges')) {
            Schema::create('bw_corporate_charges', function (Blueprint $t): void {
                $t->id();
                $t->publicId();
                $t->foreignId('company_id')->constrained('companies', 'id', 'bwcc_company_fk')->cascadeOnDelete();
                $t->foreignId('corporate_account_id')->constrained('bw_corporate_accounts', 'id', 'bwcc_account_fk')->cascadeOnDelete();
                $t->foreignId('member_customer_id')->constrained('customers', 'id', 'bwcc_member_fk')->cascadeOnDelete();
                $t->unsignedBigInteger('sales_invoice_id');
                $t->unsignedBigInteger('appointment_id')->nullable();
                $t->foreignId('created_by')->nullable()->constrained('users', 'id', 'bwcc_user_fk')->nullOnDelete();
                $t->timestamps();
                $t->unique('sales_invoice_id', 'bwcc_invoice_uq');
                $t->index(['corporate_account_id', 'member_customer_id'], 'bwcc_member_idx');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('bw_corporate_charges');
        Schema::dropIfExists('bw_corporate_members');
        Schema::dropIfExists('bw_corporate_accounts');
    }
};
