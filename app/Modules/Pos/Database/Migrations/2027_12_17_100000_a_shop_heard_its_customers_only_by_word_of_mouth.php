<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * ⭐ গ্রাহকের মতামত — ১ থেকে ৫ তারা আর একটা কথা, যে বিলের পর দিলেন সেটা ধরে (মালিক, ১৭ ডিসেম্বর ২০২৬:
 *   Retail মেনুর "শীঘ্রই" সারিগুলো শেষ করো)। ⓘ শাখা ধরে — হেডারের শাখার তালিকায় কেবল নিজেরগুলো।
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('pos_feedback', function (Blueprint $table): void {
            $table->id();
            $table->publicId();
            $table->foreignId('company_id')->constrained('companies')->cascadeOnDelete();
            $table->foreignId('branch_id')->nullable()->constrained('branches')->nullOnDelete();
            $table->foreignId('invoice_id')->nullable()->constrained('sal_invoices')->nullOnDelete();
            $table->foreignId('customer_id')->nullable()->constrained('customers')->nullOnDelete();
            $table->unsignedTinyInteger('rating');
            $table->string('comment', 500)->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['company_id', 'branch_id', 'created_at'], 'pos_feedback_company_branch_when');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('pos_feedback');
    }
};
