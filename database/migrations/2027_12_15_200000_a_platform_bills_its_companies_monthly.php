<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * ⭐ প্ল্যাটফর্মের বিল — ছাড়, মাস শেষের বিল, টাকা পাওয়া, আর বিলের খবর (মালিক, ১৫ ডিসেম্বর ২০২৬ রাত:
 * "কাউকে কতদিন কতক্ষণের জন্য কিভাবে ডিসকাউন্টটা দেওয়া হবে … মাস শেষে বিলিং … মেইলে মেইল যাবে এবং … অটোমেটিক ভয়েস কল")।
 *
 * ⓘ টাকা সব decimal — float নয় ([[MoneyIsNeverAFloatTest]])। ⓘ বিল মোছা যায় না — বাতিল (void), কারণসহ।
 * ⓘ platform_events-এ ip আর যন্ত্র — প্ল্যাটফর্ম-কর্মীর কাজের খাতা "খুব স্পেশাল ভাবে" (মালিক, একই রাত)।
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('platform_plans', function (Blueprint $table) {
            $table->decimal('yearly_price', 14, 2)->nullable()->after('monthly_price');
            $table->decimal('setup_fee', 14, 2)->default(0)->after('yearly_price');
            $table->decimal('extra_user_price', 14, 2)->default(0)->after('setup_fee');
            $table->decimal('extra_branch_price', 14, 2)->default(0)->after('extra_user_price');
            $table->decimal('vat_percent', 5, 2)->default(0)->after('extra_branch_price');
            $table->string('description_bn', 500)->nullable()->after('for_bn');
        });

        Schema::table('companies', function (Blueprint $table) {
            // ⓘ খালি = সুপার অ্যাডমিনের ইমেইল/মোবাইল
            $table->string('billing_email', 191)->nullable()->after('price_note');
            $table->string('billing_phone', 25)->nullable()->after('billing_email');
            $table->string('billing_cycle', 8)->default('monthly')->after('billing_phone'); // monthly · yearly
            $table->string('trade_licence', 64)->nullable()->after('billing_cycle');
        });

        Schema::create('platform_discounts', function (Blueprint $table) {
            $table->id();
            $table->publicId();
            $table->foreignId('company_id')->constrained('companies')->cascadeOnDelete();
            $table->string('kind', 8);                       // percent · amount
            $table->decimal('value', 14, 2);
            $table->date('starts_on');
            $table->date('ends_on')->nullable();             // খালি = যতদিন না তোলা হয়
            $table->string('reason', 500);
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('revoked_at')->nullable();
            $table->foreignId('revoked_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('revoke_reason', 500)->nullable();
            $table->timestamps();
            $table->index(['company_id', 'starts_on']);
        });

        Schema::create('platform_invoices', function (Blueprint $table) {
            $table->id();
            $table->publicId();
            $table->string('number', 32)->unique();
            $table->foreignId('company_id')->constrained('companies')->cascadeOnDelete();
            $table->char('period', 7);                       // YYYY-MM
            $table->date('issued_on');
            $table->date('due_on');
            $table->foreignId('platform_plan_id')->nullable()->constrained('platform_plans')->nullOnDelete();
            $table->json('lines');
            $table->decimal('subtotal', 14, 2);
            $table->decimal('discount', 14, 2)->default(0);
            $table->decimal('vat', 14, 2)->default(0);
            $table->decimal('total', 14, 2);
            $table->decimal('paid', 14, 2)->default(0);
            $table->string('status', 10)->default('open')->index(); // open · partly · paid · void
            $table->string('void_reason', 500)->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->unique(['company_id', 'period']);
        });

        Schema::create('platform_payments', function (Blueprint $table) {
            $table->id();
            $table->publicId();
            $table->foreignId('platform_invoice_id')->constrained('platform_invoices')->cascadeOnDelete();
            $table->decimal('amount', 14, 2);
            $table->string('method', 12);                    // bkash · nagad · bank · cash · card
            $table->string('reference', 120)->nullable();
            $table->date('received_on');
            $table->foreignId('recorded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('platform_bill_notices', function (Blueprint $table) {
            $table->id();
            $table->foreignId('platform_invoice_id')->constrained('platform_invoices')->cascadeOnDelete();
            $table->string('channel', 8);                    // email · voice · sms
            $table->string('kind', 12);                      // issued · due_soon · overdue
            $table->string('to', 191)->nullable();
            $table->string('status', 10);                    // sent · logged · failed · skipped
            $table->string('detail', 500)->nullable();
            $table->timestamps();
            $table->index(['platform_invoice_id', 'channel', 'kind'], 'plat_bill_notice_inv_ch_kind');
        });

        Schema::table('platform_events', function (Blueprint $table) {
            $table->string('ip', 45)->nullable()->after('reason');
            $table->string('agent', 255)->nullable()->after('ip');
            $table->boolean('major')->default(false)->after('agent')->index();
        });
    }

    public function down(): void
    {
        Schema::table('platform_events', fn (Blueprint $t) => $t->dropColumn(['ip', 'agent', 'major']));
        Schema::dropIfExists('platform_bill_notices');
        Schema::dropIfExists('platform_payments');
        Schema::dropIfExists('platform_invoices');
        Schema::dropIfExists('platform_discounts');
        Schema::table('companies', fn (Blueprint $t) => $t->dropColumn(['billing_email', 'billing_phone', 'billing_cycle', 'trade_licence']));
        Schema::table('platform_plans', fn (Blueprint $t) => $t->dropColumn(['yearly_price', 'setup_fee', 'extra_user_price', 'extra_branch_price', 'vat_percent', 'description_bn']));
    }
};
