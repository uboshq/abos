<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * ⭐ একসাথে বিক্রয় দাম বদল — অনুমোদনের কাগজ (রিটেইল, কোঅর্ডিনেটরের শর্ত ঘ, 12 Dec 2026; [[PriceChanges]])।
 * ⓘ কাগজে প্রতিটা পণ্যের তখনকার দাম আর চাওয়া দাম; বসে কেবল শেষ অনুমোদনে, [[SalesPriceSetter]] দিয়ে। মোছা যায় না।
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('inv_price_changes')) {
            Schema::create('inv_price_changes', function (Blueprint $table): void {
                $table->id();
                $table->uuid('public_id')->unique();
                $table->foreignId('company_id')->constrained('companies')->cascadeOnDelete();
                $table->unsignedBigInteger('branch_id')->nullable();
                $table->string('reason', 500);
                $table->string('status', 16)->default('pending')->index();
                $table->unsignedBigInteger('approval_id')->nullable();
                $table->unsignedBigInteger('requested_by')->nullable();
                $table->timestamp('decided_at')->nullable();
                $table->timestamp('applied_at')->nullable();
                $table->string('note', 500)->nullable();
                $table->timestamps();
                $table->index(['company_id', 'status']);
            });
        }

        if (! Schema::hasTable('inv_price_change_lines')) {
            Schema::create('inv_price_change_lines', function (Blueprint $table): void {
                $table->id();
                $table->foreignId('price_change_id')->constrained('inv_price_changes')->cascadeOnDelete();
                $table->unsignedBigInteger('product_id');
                $table->decimal('old_price', 18, 4);
                $table->decimal('new_price', 18, 4);
                $table->string('outcome', 16)->nullable();
                $table->publicId();
                $table->timestamps();
                $table->unique(['price_change_id', 'product_id'], 'inv_pcl_once');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('inv_price_change_lines');
        Schema::dropIfExists('inv_price_changes');
    }
};
