<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * ⭐ দাম বদলের কাগজ এখন একটাই — Sales-এর `sal_price_changes` (পাতাসহ, PCH), কোঅর্ডিনেটর, 13 Dec 2026।
 *
 * ⓘ 12 Dec একই কাজের দুই কাঠামো উঠেছিল: Inventory-র `inv_price_changes` (পাতা ছাড়া) আর Sales-এরটা। কেউ Inventory-রটা
 *   ডাকত না; তার একমাত্র ভালো দিক — দাম বসে [[SalesPriceSetter]] দিয়ে, অডিটে কাগজের নম্বরসহ — Sales-এরটায় নেওয়া হলো।
 * ⛔ আসল ব্যবসার ডাটা ছোঁয়া নয়: টেবিলে একটাও সারি থাকলে এই migration থামে, কিছু মোছে না — তখন মানুষ দেখে ঠিক করবেন।
 * ⓘ MySQL-এর FK-ফাঁদ: সারির টেবিল (যার FK আছে) আগে যায়, মূল টেবিল পরে; down()-এ উল্টো — মূল আগে, সারি পরে।
 */
return new class extends Migration
{
    public function up(): void
    {
        foreach (['inv_price_change_lines', 'inv_price_changes'] as $table) {
            if (Schema::hasTable($table) && DB::table($table)->exists()) {
                throw new RuntimeException("{$table} has rows — not dropped. Move them to sal_price_changes by hand first.");
            }
        }

        Schema::dropIfExists('inv_price_change_lines');
        Schema::dropIfExists('inv_price_changes');
    }

    /** ⓘ 2027_12_12_120000-এর ঠিক একই টেবিল ফিরে আসে — তারপর সেটার down() তাদের মুছতে পারে */
    public function down(): void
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
};
