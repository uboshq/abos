<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * ⭐ প্রিয় ডকুমেন্ট (§২ "Favourite Documents"; নমুনা, মালিক "ok", ১ ডিসেম্বর ২০২৬) — প্রত্যেক মানুষের নিজের তারকা দেওয়া তালিকা।
 *
 * ⓘ একজন মানুষ একটা কাগজে একবারই তারকা দেন (unique); কাগজ মুছলে বা মানুষ চলে গেলে সারিটাও যায় (cascade)।
 * ⓘ কাগজ তারকা পেয়েছে মানেই দেখা যাবে না — তালিকা সবসময় দেখার দেয়ালের ভিতর দিয়ে পড়ে ([[DocumentFinder]])।
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('dms_favourites', function (Blueprint $table) {
            $table->id();
            $table->publicId();
            $table->foreignId('company_id')->constrained('companies')->cascadeOnDelete();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('document_id')->constrained('dms_documents')->cascadeOnDelete();
            $table->timestamp('created_at')->nullable();

            $table->unique(['user_id', 'document_id']);
            $table->index(['company_id', 'user_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('dms_favourites');
    }
};
