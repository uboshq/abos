<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * ⭐ সার্ভিসের ফাঁক ৭১ — নষ্ট বা DOA যন্ত্রাংশ সরবরাহকারীর কাছে ফেরত ([[PartReturns]]): কোন কাজ, কোন সারি, কত, কেন,
 *   আর কোন ক্রয়-ফেরতের কাগজ (Purchase-এর নিয়মিত পথ)।
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('svc_part_returns')) {
            return;
        }
        Schema::create('svc_part_returns', function (Blueprint $table) {
            $table->id();
            $table->char('public_id', 36)->nullable()->unique();
            $table->foreignId('company_id')->constrained('companies')->restrictOnDelete();
            $table->foreignId('branch_id')->nullable()->constrained('branches')->restrictOnDelete();
            $table->foreignId('job_card_id')->constrained('svc_job_cards')->restrictOnDelete();
            $table->foreignId('quote_line_id')->nullable()->constrained('svc_job_quote_lines')->nullOnDelete();
            $table->foreignId('product_id')->constrained('inv_products')->restrictOnDelete();
            $table->decimal('qty', 18, 4);
            $table->string('reason', 20);
            $table->string('outcome', 20);
            $table->string('note', 300)->nullable();
            $table->foreignId('purchase_return_id')->constrained('pur_returns')->restrictOnDelete();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->index(['company_id', 'job_card_id'], 'svc_part_returns_job_ix');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('svc_part_returns');
    }
};
