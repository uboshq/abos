<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * ⭐ গ্যাপ ২১ — নির্দিষ্ট ক্রেতার ক্যাশ অন ডেলিভারি বন্ধ (বারবার মাল না নেওয়া, ভুয়া অর্ডার): তিনি আগাম টাকায় কিনতে পারেন,
 * হাতে টাকা দিয়ে নয় ([[CodBlocks]])। গ্রাহকের সারিতে হাত নেই — আলাদা টেবিল, কারণসহ।
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('commerce_cod_blocks')) {
            Schema::create('commerce_cod_blocks', function (Blueprint $table) {
                $table->id();
                $table->publicId();
                $table->foreignId('company_id')->constrained('companies', 'id', 'cmcb_co_fk')->cascadeOnDelete();
                $table->foreignId('customer_id')->constrained('customers', 'id', 'cmcb_cu_fk')->cascadeOnDelete();
                $table->string('reason', 300);
                $table->boolean('is_active')->default(true);
                $table->foreignId('created_by')->nullable()->constrained('users', 'id', 'cmcb_us_fk')->nullOnDelete();
                $table->timestamps();

                $table->index(['customer_id', 'is_active'], 'cmcb_cu_ac_ix');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('commerce_cod_blocks');
    }
};
