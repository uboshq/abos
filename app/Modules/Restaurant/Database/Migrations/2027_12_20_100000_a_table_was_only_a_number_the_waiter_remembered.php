<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * ⭐ রেস্টুরেন্টের টেবিল আর মেনু কার্ড (মালিক, ১৭ ডিসেম্বর ২০২৬; "শীঘ্রই" থেকে আসল পর্দা)।
 * ⓘ টেবিল: শাখার মেঝের এলাকা ধরে, আসন, আকার; "খালি/বসা/সংরক্ষিত" অর্ডার আর বুকিং থেকে আসে, কেবল "পরিষ্কার বাকি" রাখা হয়।
 * ⓘ মেনু কার্ড: কোন দিন কোন সময় কোন পথে (বসে/নিয়ে যাওয়া/ডেলিভারি) কোন পদ কত দামে — দাম ফাঁকা = পণ্যের বিক্রয়মূল্য;
 *   `is_available` বন্ধ = আজ শেষ ("86")।
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('rest_tables')) {
            Schema::create('rest_tables', function (Blueprint $table): void {
                $table->id();
                $table->foreignId('company_id')->constrained('companies')->cascadeOnDelete();
                $table->foreignId('branch_id')->constrained('branches')->cascadeOnDelete();
                $table->string('code', 20);
                $table->string('area', 40)->nullable();
                $table->unsignedSmallInteger('seats')->default(4);
                $table->string('shape', 10)->default('square');
                $table->boolean('needs_cleaning')->default(false);
                $table->boolean('is_active')->default(true);
                $table->unsignedSmallInteger('sort')->default(0);
                $table->timestamps();

                $table->unique(['company_id', 'branch_id', 'code'], 'rest_tables_code_unique');
            });
        }

        if (! Schema::hasTable('rest_menu_cards')) {
            Schema::create('rest_menu_cards', function (Blueprint $table): void {
                $table->id();
                $table->foreignId('company_id')->constrained('companies')->cascadeOnDelete();
                $table->foreignId('branch_id')->nullable()->constrained('branches')->nullOnDelete();
                $table->string('code', 20);
                $table->string('name_bn', 80)->nullable();
                $table->string('name_en', 80);
                $table->string('channel', 10)->default('all');
                $table->string('days', 7)->default('1234567');
                $table->time('starts_at')->nullable();
                $table->time('ends_at')->nullable();
                $table->boolean('is_active')->default(true);
                $table->unsignedSmallInteger('sort')->default(0);
                $table->timestamps();

                $table->unique(['company_id', 'code'], 'rest_menu_cards_code_unique');
            });
        }

        if (! Schema::hasTable('rest_menu_card_items')) {
            Schema::create('rest_menu_card_items', function (Blueprint $table): void {
                $table->id();
                $table->foreignId('company_id')->constrained('companies')->cascadeOnDelete();
                $table->foreignId('menu_card_id')->constrained('rest_menu_cards')->cascadeOnDelete();
                $table->foreignId('product_id')->constrained('inv_products')->cascadeOnDelete();
                $table->string('section', 40)->nullable();
                $table->decimal('price', 18, 4)->nullable();
                $table->boolean('is_available')->default(true);
                $table->unsignedSmallInteger('sort')->default(0);
                $table->timestamps();

                $table->unique(['menu_card_id', 'product_id'], 'rest_menu_card_items_unique');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('rest_menu_card_items');
        Schema::dropIfExists('rest_menu_cards');
        Schema::dropIfExists('rest_tables');
    }
};
