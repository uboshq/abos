<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * ⭐ স্ট্যাম্প কার্ড (Retail-এর লয়্যালটি, ১৮ ডিসেম্বর ২০২৬; [[CustomerGates]]) — প্রতিটা মেলা বিলে একটা স্ট্যাম্প,
 * উপহার পেলে সেই কার্ডের স্ট্যাম্পগুলো "খরচ" (`used_at`)। ⓘ বিল ফেরত হলে স্ট্যাম্প বাতিল (`voided_at`)।
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('promotion_stamps')) {
            return;
        }
        Schema::create('promotion_stamps', function (Blueprint $t): void {
            $t->id();
            $t->foreignId('company_id')->constrained('companies')->cascadeOnDelete();
            $t->foreignId('promotion_id')->constrained('promotions')->cascadeOnDelete();
            $t->foreignId('customer_id')->constrained('customers')->cascadeOnDelete();
            $t->string('source_type', 60);
            $t->unsignedBigInteger('source_id');
            $t->dateTime('used_at')->nullable();
            $t->dateTime('voided_at')->nullable();
            $t->timestamps();
            $t->unique(['promotion_id', 'source_type', 'source_id'], 'pstamp_once_per_bill');
            $t->index(['promotion_id', 'customer_id', 'used_at'], 'pstamp_open_ix');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('promotion_stamps');
    }
};
