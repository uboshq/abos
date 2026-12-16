<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * ⭐ S6 ধাপ ২ — সেবা চুক্তি (AMC) আর বাড়তি ওয়ারেন্টি, সাথে নিয়মিত রক্ষণাবেক্ষণের সূচি (পরিকল্পনার অংশ ১৪)।
 * ⓘ চুক্তি একজন খাতার গ্রাহকের সাথে; কোন কোন যন্ত্র (IMEI/সিরিয়াল) ঢাকা, কী ঢাকা (কেবল মজুরি, না যন্ত্রাংশও), কত দিন।
 * ⓘ চুক্তির দাম কাউন্টারে বিল হয় (বিক্রয়ের ধরে রাখা বিল, সেবা পণ্য); জব কার্ডে চুক্তি বাঁধা থাকলে ঢাকা অংশের দাম ওঠে না।
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('svc_contracts')) {
            Schema::create('svc_contracts', function (Blueprint $t): void {
                $t->id();
                $t->foreignId('company_id')->constrained('companies')->cascadeOnDelete();
                $t->foreignId('branch_id')->nullable()->constrained('branches')->nullOnDelete();
                $t->string('document_no', 40);
                $t->string('kind', 20);
                $t->foreignId('customer_id')->constrained('customers');
                $t->string('title', 160);
                $t->date('starts_on');
                $t->date('ends_on');
                $t->decimal('price', 18, 4)->default(0);
                $t->string('covers', 20);
                $t->unsignedSmallInteger('visits_per_year')->default(0);
                $t->text('terms')->nullable();
                $t->string('status', 20)->default('draft');
                $t->foreignId('sales_invoice_id')->nullable()->constrained('sal_invoices')->nullOnDelete();
                $t->string('cancel_reason', 300)->nullable();
                $t->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
                $t->uuid('public_id')->unique();
                $t->timestamps();
                $t->softDeletes();
                $t->unique(['company_id', 'document_no']);
                $t->index(['company_id', 'status', 'ends_on']);
            });
        }

        if (! Schema::hasTable('svc_contract_items')) {
            Schema::create('svc_contract_items', function (Blueprint $t): void {
                $t->id();
                $t->foreignId('company_id')->constrained('companies')->cascadeOnDelete();
                $t->foreignId('contract_id')->constrained('svc_contracts')->cascadeOnDelete();
                $t->string('code', 60);
                $t->string('device_type', 20)->nullable();
                $t->string('brand', 60)->nullable();
                $t->string('model', 120)->nullable();
                $t->string('location', 200)->nullable();
                $t->timestamps();
                $t->index(['company_id', 'code']);
            });
        }

        if (! Schema::hasTable('svc_contract_visits')) {
            Schema::create('svc_contract_visits', function (Blueprint $t): void {
                $t->id();
                $t->foreignId('company_id')->constrained('companies')->cascadeOnDelete();
                $t->foreignId('contract_id')->constrained('svc_contracts')->cascadeOnDelete();
                $t->date('due_on');
                $t->string('state', 20)->default('due');
                $t->foreignId('job_card_id')->nullable()->constrained('svc_job_cards')->nullOnDelete();
                $t->date('done_on')->nullable();
                $t->string('note', 300)->nullable();
                $t->timestamp('reminded_at')->nullable();
                $t->timestamps();
                $t->index(['company_id', 'state', 'due_on']);
            });
        }

        Schema::table('svc_job_cards', function (Blueprint $t): void {
            if (! Schema::hasColumn('svc_job_cards', 'contract_id')) {
                $t->foreignId('contract_id')->nullable()->after('serial_number_id')->constrained('svc_contracts')->nullOnDelete();
            }
        });
    }

    public function down(): void
    {
        Schema::table('svc_job_cards', function (Blueprint $t): void {
            if (Schema::hasColumn('svc_job_cards', 'contract_id')) {
                $t->dropConstrainedForeignId('contract_id');
            }
        });
        Schema::dropIfExists('svc_contract_visits');
        Schema::dropIfExists('svc_contract_items');
        Schema::dropIfExists('svc_contracts');
    }
};
