<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * ⭐ কার্ড ও MFS-এর settlement কাগজ (CST) — মালিকের বিকল্প খ, 13 Dec 2026 ([[CardSettlements]])।
 *
 * ⓘ কাউন্টারের কার্ড বা MFS রসিদ বসে পদ্ধতির clearing খাতে (১১০৬-<id>)। ব্যাংক যেদিন settlement পাঠায়, সেদিনের রসিদগুলো এক কাগজে —
 *   মোট, ব্যাংকের কাটা ফি, ব্যাংকে আসা নিট — আর ব্যাংক-নিয়ন্ত্রকের শেষ সইয়ে খাতায়: Dr ব্যাংক (নিট) + Dr ফি / Cr clearing (মোট)।
 * ⓘ একটা রসিদ একটাই চলতি কাগজে (অপেক্ষায় বা বসেছে) — "না" পড়লে রসিদ আবার মুক্ত ([[CardSettlements::waitingReceipts()]])।
 * ⛔ মোছা যায় না।
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('sal_card_settlements')) {
            Schema::create('sal_card_settlements', function (Blueprint $table): void {
                $table->id();
                $table->publicId();
                $table->foreignId('company_id')->constrained('companies', 'id', 'sal_card_settlements_company_fk');
                $table->unsignedBigInteger('branch_id')->nullable();
                $table->string('document_no', 40);
                $table->foreignId('payment_method_id')->constrained('mdm_payment_methods', 'id', 'sal_card_settlements_method_fk');
                $table->foreignId('clearing_account_id')->constrained('accounts', 'id', 'sal_card_settlements_clearing_fk');
                $table->foreignId('money_account_id')->constrained('accounts', 'id', 'sal_card_settlements_money_fk');
                $table->foreignId('fee_account_id')->constrained('accounts', 'id', 'sal_card_settlements_fee_fk');
                $table->date('bank_date');
                $table->string('bank_reference', 80)->nullable();
                $table->decimal('gross', 18, 4);
                $table->decimal('fee', 18, 4)->default(0);
                $table->decimal('net', 18, 4);
                $table->unsignedInteger('lines_count')->default(0);

                // pending · posted · rejected
                $table->string('status', 16)->default('pending');
                $table->foreignId('approval_id')->nullable()->constrained('approvals', 'id', 'sal_card_settlements_approval_fk')->nullOnDelete();
                $table->unsignedBigInteger('voucher_id')->nullable();
                $table->foreignId('requested_by')->nullable()->constrained('users', 'id', 'sal_card_settlements_user_fk')->nullOnDelete();
                $table->timestamp('decided_at')->nullable();
                $table->timestamp('posted_at')->nullable();
                $table->timestamps();

                $table->unique(['company_id', 'document_no'], 'sal_card_settlements_no_unique');
                $table->index(['company_id', 'payment_method_id', 'status'], 'sal_card_settlements_method_idx');
            });
        }

        if (! Schema::hasTable('sal_card_settlement_lines')) {
            Schema::create('sal_card_settlement_lines', function (Blueprint $table): void {
                $table->id();
                $table->publicId();
                $table->foreignId('company_id')->constrained('companies', 'id', 'sal_card_settlement_lines_company_fk');
                $table->foreignId('card_settlement_id')->constrained('sal_card_settlements', 'id', 'sal_card_settlement_lines_doc_fk')->cascadeOnDelete();
                $table->foreignId('receipt_id')->constrained('vouchers', 'id', 'sal_card_settlement_lines_receipt_fk');
                $table->decimal('amount', 18, 4);
                $table->string('reference', 120)->nullable();
                $table->timestamps();

                $table->unique(['card_settlement_id', 'receipt_id'], 'sal_card_settlement_lines_once');
                $table->index(['company_id', 'receipt_id'], 'sal_card_settlement_lines_receipt_idx');
            });
        }
    }

    /** ⓘ সারির টেবিল (FK সহ) আগে, মূল পরে — MySQL-এর FK-সূচকের ফাঁদ এড়াতে */
    public function down(): void
    {
        Schema::dropIfExists('sal_card_settlement_lines');
        Schema::dropIfExists('sal_card_settlements');
    }
};
