<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
 * ⭐ বিউটি — ব্রাইডাল কোটেশন আর কিস্তিতে জমা (পরিকল্পনা §13 সারি 52, CO 19 ডিসেম্বর 2026; [[\App\Core\Engines\Quote\QuoteEngine]])
 *
 * - bw_quotes              — এক বুকিংয়ের দামের কাগজ: মোট, মেয়াদ, শর্ত, রাজি হওয়া; নতুন কাগজ এলে পুরনোটা "replaced"
 * - bw_quote_installments  — কিস্তির সূচি: তারিখ, অঙ্ক, শেষ পাঠানো পে-লিংক (টাকা এলো কি না লিংকেই লেখা)
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('bw_quotes')) {
            Schema::create('bw_quotes', function (Blueprint $t): void {
                $t->id();
                $t->foreignId('company_id')->constrained('companies', 'id', 'bwqt_company_fk')->cascadeOnDelete();
                $t->unsignedBigInteger('branch_id');
                $t->foreignId('appointment_id')->constrained('bw_appointments', 'id', 'bwqt_appt_fk')->cascadeOnDelete();
                $t->string('number', 40);
                $t->string('state', 16)->default('open');
                $t->decimal('total', 18, 4);
                $t->date('valid_until');
                $t->text('terms')->nullable();
                $t->timestamp('accepted_at')->nullable();
                $t->foreignId('accepted_by')->nullable()->constrained('users', 'id', 'bwqt_accepted_by_fk')->nullOnDelete();
                $t->foreignId('created_by')->nullable()->constrained('users', 'id', 'bwqt_created_by_fk')->nullOnDelete();
                $t->publicId();
                $t->timestamps();
                $t->index(['appointment_id', 'state'], 'bwqt_appt_state_idx');
                $t->unique(['company_id', 'number'], 'bwqt_number_uq');
            });
        }

        if (! Schema::hasTable('bw_quote_installments')) {
            Schema::create('bw_quote_installments', function (Blueprint $t): void {
                $t->id();
                $t->foreignId('company_id')->constrained('companies', 'id', 'bwqi_company_fk')->cascadeOnDelete();
                $t->foreignId('quote_id')->constrained('bw_quotes', 'id', 'bwqi_quote_fk')->cascadeOnDelete();
                $t->unsignedTinyInteger('seq');
                $t->date('due_on');
                $t->decimal('amount', 18, 4);
                $t->foreignId('pay_link_id')->nullable()->constrained('bw_pay_links', 'id', 'bwqi_link_fk')->nullOnDelete();
                $t->publicId();
                $t->timestamps();
                $t->unique(['quote_id', 'seq'], 'bwqi_quote_seq_uq');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('bw_quote_installments');
        Schema::dropIfExists('bw_quotes');
    }
};
