<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * ⭐ মেঝের পর্দা (প্রোডাকশন স্যুট দ্বিতীয় ভাগ, কাজ ১ — ২৩ ডিসেম্বর ২০২৬).
 *
 * ⓘ লাইনের কর্মী নিজের কাজের জায়গায় আদেশে "শুরু" চাপেন, "থামা" চাপলে মাঝের সময় আদেশের সময়ে বসে (চলতি কাজে, কাজের
 *   জায়গার হারে)। ⛔ আগে সময় দিনের শেষে কাগজের চিরকুটে আন্দাজে লেখা হত, অফিসে কেউ আবার তুলত।
 * ⓘ নষ্ট মালের কারণ — আদেশের চলাচলের সারিতে (নষ্ট = `scrap`), যাতে মাসের শেষে কেন নষ্ট হলো বলা যায়।
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('prd_floor_runs')) {
            Schema::create('prd_floor_runs', function (Blueprint $table): void {
                $table->id();
                $table->publicId();
                $table->foreignId('order_id')->constrained('prd_orders', 'id', 'prdfr_ord_fk')->cascadeOnDelete();
                $table->foreignId('work_center_id')->constrained('prd_work_centers', 'id', 'prdfr_wc_fk')->restrictOnDelete();
                $table->timestamp('started_at');
                $table->foreignId('started_by')->nullable()->constrained('users', 'id', 'prdfr_sby_fk')->nullOnDelete();
                $table->timestamp('stopped_at')->nullable();
                $table->foreignId('stopped_by')->nullable()->constrained('users', 'id', 'prdfr_tby_fk')->nullOnDelete();
                $table->decimal('minutes', 10, 2)->nullable();
                $table->foreignId('time_id')->nullable()->constrained('prd_order_times', 'id', 'prdfr_time_fk')->nullOnDelete();
                $table->timestamps();
                $table->index(['work_center_id', 'stopped_at'], 'prdfr_wc_open_idx');
                $table->index(['order_id', 'stopped_at'], 'prdfr_ord_open_idx');
            });
        }

        if (Schema::hasTable('prd_order_moves') && ! Schema::hasColumn('prd_order_moves', 'note')) {
            Schema::table('prd_order_moves', function (Blueprint $table): void {
                $table->string('note', 200)->nullable();
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('prd_order_moves') && Schema::hasColumn('prd_order_moves', 'note')) {
            Schema::table('prd_order_moves', function (Blueprint $table): void {
                $table->dropColumn('note');
            });
        }

        Schema::dropIfExists('prd_floor_runs');
    }
};
