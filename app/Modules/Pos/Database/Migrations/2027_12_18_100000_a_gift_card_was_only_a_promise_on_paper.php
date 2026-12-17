<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * ⭐ গিফট কার্ড আর স্টোর ক্রেডিট — একটা কার্ড, একটা ব্যালান্স, আর প্রতিটা নড়াচড়ার খাতা (মালিক, ১৮ ডিসেম্বর ২০২৬)।
 * ⓘ `kind`: gift = টাকা দিয়ে কেনা (বাহকের), credit = নামের ক্রেতার পাওনা থেকে। দায় খাতে ২১৫১ ([[StandardChart::GIFT_CARD_LIABILITY]])।
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('pos_gift_cards', function (Blueprint $table): void {
            $table->id();
            $table->publicId();
            $table->foreignId('company_id')->constrained('companies')->cascadeOnDelete();
            $table->foreignId('branch_id')->nullable()->constrained('branches')->nullOnDelete();
            $table->string('kind', 10);
            $table->string('code', 24);
            $table->foreignId('customer_id')->nullable()->constrained('customers')->nullOnDelete();
            $table->decimal('amount', 18, 4);
            $table->decimal('balance', 18, 4);
            $table->string('status', 10)->default('active');
            $table->date('expires_on')->nullable();
            $table->string('note', 300)->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->unique(['company_id', 'code'], 'pos_gift_cards_code_unique');
            $table->index(['company_id', 'kind', 'status'], 'pos_gift_cards_kind_idx');
        });

        Schema::create('pos_gift_card_moves', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('company_id')->constrained('companies')->cascadeOnDelete();
            $table->foreignId('gift_card_id')->constrained('pos_gift_cards')->cascadeOnDelete();
            $table->string('kind', 10);
            $table->decimal('amount', 18, 4);
            $table->decimal('balance_after', 18, 4);
            $table->unsignedBigInteger('voucher_id')->nullable();
            $table->unsignedBigInteger('invoice_id')->nullable();
            $table->string('note', 300)->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['company_id', 'gift_card_id'], 'pos_gift_card_moves_card_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('pos_gift_card_moves');
        Schema::dropIfExists('pos_gift_cards');
    }
};
