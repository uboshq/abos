<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * ⭐ ব্যাংকের কার্ড মেশিনকে অঙ্কটা বলার কোনো উপায় ছিল না (মালিক, ১২ ডিসেম্বর ২০২৬: "সবভাবেই যাতে করা যায়")।
 *
 * ⓘ `sal_card_terminals` — কোন মেশিন, কোন ব্যাংকের হিসাবে (পদ্ধতি) টাকা যায়, কোন পথে জোড়া (driver), আর ফেরত-খবরের গোপন চাবি।
 * ⓘ `sal_card_charges` — প্রতিটা কার্ড-চার্জ: সার্ভারের ঠিক করা অঙ্ক, মেশিনের অনুমোদন নম্বর, কার্ডের শেষ ৪ অঙ্ক, কোন রসিদে খরচ হলো।
 *   ⛔ একটা অনুমোদন একটাই রসিদে — `voucher_id` বসলে আর কোনো বিলে চলে না।
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('sal_card_terminals', function (Blueprint $table): void {
            $table->id();
            $table->publicId();
            $table->foreignId('company_id')->constrained('companies')->cascadeOnDelete();
            $table->string('name', 60);
            $table->foreignId('payment_method_id')->constrained('mdm_payment_methods')->restrictOnDelete();
            $table->string('driver', 20);
            $table->string('terminal_ref', 40)->nullable();
            $table->text('secret')->nullable();
            $table->boolean('is_active')->default(true);
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->softDeletes();

            $table->unique(['company_id', 'name']);
        });

        Schema::create('sal_card_charges', function (Blueprint $table): void {
            $table->id();
            $table->publicId();
            $table->foreignId('company_id')->constrained('companies')->cascadeOnDelete();
            $table->foreignId('card_terminal_id')->constrained('sal_card_terminals')->restrictOnDelete();
            $table->string('bill_no', 40);
            $table->decimal('amount', 18, 4);
            $table->string('status', 12)->default('sent');
            $table->string('approval_code', 12)->nullable();
            $table->char('card_last4', 4)->nullable();
            $table->string('scheme', 20)->nullable();
            $table->string('rrn', 20)->nullable();
            $table->boolean('by_hand')->default(false);
            $table->foreignId('requested_by')->nullable()->constrained('users')->nullOnDelete();
            // ⓘ হাতে লেখা হলে: কে লিখলেন, আর জোড়া মেশিনে কে অনুমোদন দিলেন (ম্যানেজারের PIN)
            $table->foreignId('typed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('decided_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('decided_at')->nullable();
            $table->foreignId('voucher_id')->nullable()->constrained('vouchers')->nullOnDelete();
            $table->timestamps();

            $table->index(['company_id', 'card_terminal_id', 'status']);
            $table->unique(['company_id', 'voucher_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('sal_card_charges');
        Schema::dropIfExists('sal_card_terminals');
    }
};
