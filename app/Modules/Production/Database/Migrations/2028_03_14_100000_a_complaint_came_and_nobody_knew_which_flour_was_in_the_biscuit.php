<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * ⭐ লটের বংশলতিকা (প্রোডাকশন স্যুট দ্বিতীয় ভাগ, কাজ ২ — ২৩ ডিসেম্বর ২০২৬).
 *
 * ⓘ প্রতিটা আদেশে কোন কাঁচামালের কোন লট কতটা ঢুকল (`in`), আর কোন তৈরি মালের লট বেরোল (`out`)। মজুদ নিজেই FEFO-তে লট
 *   বাছে, তাই উত্তরটা কাঁচামাল দেওয়ার মুহূর্তে মজুদের ফেরত চলাচল থেকেই লেখা — পরে আন্দাজ নয়।
 * ⛔ আগে একটা অভিযোগ এলে ("এই বিস্কুটে গন্ধ") বলা যেত না কোন আটার লট ঢুকেছিল, বা সেই আটার আর কোন কোন লট বাজারে গেছে।
 *   খাদ্য আর ওষুধের কারখানায় এটা আইনের দাবি (ISO 22000, GMP)।
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('prd_order_lots')) {
            Schema::create('prd_order_lots', function (Blueprint $table): void {
                $table->id();
                $table->publicId();
                $table->foreignId('order_id')->constrained('prd_orders', 'id', 'prdlot_ord_fk')->cascadeOnDelete();
                $table->foreignId('move_id')->nullable()->constrained('prd_order_moves', 'id', 'prdlot_mv_fk')->nullOnDelete();
                // in = কাঁচামালের লট আদেশে ঢুকল · out = তৈরি মালের লট আদেশ থেকে বেরোল
                $table->string('direction', 3);
                $table->foreignId('product_id')->constrained('inv_products', 'id', 'prdlot_prod_fk')->restrictOnDelete();
                $table->foreignId('batch_id')->constrained('inv_batches', 'id', 'prdlot_batch_fk')->restrictOnDelete();
                $table->decimal('qty', 18, 4);
                $table->timestamps();
                $table->index(['batch_id', 'direction'], 'prdlot_batch_dir_idx');
                $table->index(['order_id', 'direction'], 'prdlot_ord_dir_idx');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('prd_order_lots');
    }
};
