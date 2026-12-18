<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * CRM C7 — কোটেশনে অনলাইনে "রাজি" (e-accept, ১৮ ডিসেম্বর ২০২৬; আন্তর্জাতিক মানের ফাঁক)।
 *
 * ⭐ লিংকটাই চাবি: টোকেন কেবল হ্যাশে রাখা (sha256), খোলা লেখা কোথাও নয়। একটা কোটেশনে একটাই চালু লিংক — নতুন বানালে আগেরটা ফেরানো।
 * ⓘ উত্তর কোটেশনের নিজের খাতায় যায় (বিক্রির accept/reject) — এখানে কেবল কে, কখন, কোন নামে আর কোন ঠিকানা থেকে।
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('crm_quote_links')) {
            Schema::create('crm_quote_links', function (Blueprint $table) {
                $table->id();
                $table->foreignId('company_id')->constrained('companies', 'id', 'crmql_co_fk')->cascadeOnDelete();
                $table->unsignedBigInteger('branch_id')->nullable();
                $table->foreignId('quotation_id')->constrained('sal_quotations', 'id', 'crmql_q_fk')->cascadeOnDelete();
                $table->char('token_hash', 64)->unique('crmql_tok_uq');
                $table->string('sent_by_road', 8)->nullable();
                $table->string('sent_to', 190)->nullable();
                $table->timestamp('expires_at');
                $table->timestamp('opened_at')->nullable();
                $table->timestamp('answered_at')->nullable();
                $table->string('answer', 10)->nullable();
                $table->string('signer_name', 120)->nullable();
                $table->char('signer_ip_hash', 64)->nullable();
                $table->string('answer_note', 1000)->nullable();
                $table->timestamp('revoked_at')->nullable();
                $table->unsignedBigInteger('created_by')->nullable();
                $table->timestamps();

                $table->index(['company_id', 'quotation_id'], 'crmql_q_ix');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('crm_quote_links');
    }
};
