<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * ⭐ D5ঘ (23 Dec 2026) — অনলাইন অর্ডারে গিফট কার্ড / স্টোর ক্রেডিট: কোন কার্ড, কত, কোন খরচের সারি, ফেরত গেলে কোন সারি।
 * ⓘ ব্যালান্স আর খাতা কাউন্টারের কার্ডের ইঞ্জিনে ([[GiftCardService]]); এখানে কেবল অর্ডারের সাথে বাঁধন।
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('commerce_order_gift_cards')) {
            Schema::create('commerce_order_gift_cards', function (Blueprint $table) {
                $table->id();
                $table->foreignId('company_id')->constrained('companies', 'id', 'cmogc_co_fk')->cascadeOnDelete();
                $table->foreignId('online_order_id')->constrained('commerce_orders', 'id', 'cmogc_or_fk')->restrictOnDelete();
                $table->foreignId('gift_card_id')->constrained('pos_gift_cards', 'id', 'cmogc_gc_fk')->restrictOnDelete();
                $table->foreignId('spend_move_id')->constrained('pos_gift_card_moves', 'id', 'cmogc_sp_fk')->restrictOnDelete();
                $table->foreignId('restore_move_id')->nullable()->constrained('pos_gift_card_moves', 'id', 'cmogc_rs_fk')->nullOnDelete();
                $table->decimal('amount', 18, 4);
                $table->foreignId('created_by')->nullable()->constrained('users', 'id', 'cmogc_by_fk')->nullOnDelete();
                $table->timestamps();

                $table->unique('spend_move_id', 'cmogc_spend_uq');
                $table->index(['company_id', 'online_order_id'], 'cmogc_order_ix');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('commerce_order_gift_cards');
    }
};
