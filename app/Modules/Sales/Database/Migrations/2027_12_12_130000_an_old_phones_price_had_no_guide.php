<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * ⭐ পুরনো ফোনের দামের কোনো গাইড ছিল না (NEXUS-এর নিয়ম, Nexus CO ১১ ডিসেম্বর ২০২৬: "গাইডের বেশি দামে অনুমোদন লাগে")।
 *
 * ⓘ মডেল × গ্রেড → সবচেয়ে বেশি কত দেওয়া যায়। কাউন্টার গাইডের মধ্যে দিলে আর কাউকে লাগে না; বেশি দিলে, বা গাইডই না থাকলে,
 *   আরেকজনের (ম্যানেজারের) PIN ([[TradeInService::approverFor()]])।
 * ⓘ এক মডেলের এক গ্রেডে একটাই দাম — বদলালে সারিটাই বদলায়, আর IsAudited আগের দাম রাখে।
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('sal_trade_in_guides', function (Blueprint $table): void {
            $table->id();
            $table->publicId();
            $table->foreignId('company_id')->constrained('companies')->cascadeOnDelete();
            $table->foreignId('model_product_id')->constrained('inv_products')->restrictOnDelete();
            $table->foreignId('grade_id')->constrained('inv_used_grades')->restrictOnDelete();
            $table->decimal('price', 18, 4);
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->softDeletes();

            $table->unique(['company_id', 'model_product_id', 'grade_id'], 'sal_tig_company_model_grade');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('sal_trade_in_guides');
    }
};
