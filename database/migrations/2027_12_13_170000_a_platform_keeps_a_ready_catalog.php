<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * ⭐ রেডিমেড ক্যাটালগ — মালিক, ১৩ ডিসেম্বর ২০২৬ ("ব্র্যান্ড, ক্যাটাগরি, প্রোডাক্ট … রেডিমেড … যার লাগবে সে এক ক্লিকে বাল্কে
 * add করে নিল"; নমুনা ওকে: মালিকের-ফাইল/গ্যাজেট-রেডিমেড-ক্যাটালগ-নমুনা-১৩-ডিসেম্বর)।
 *
 * ⓘ প্ল্যাটফর্মের নিজের সারি — কোনো কোম্পানির নয়। দোকান বাছলে **কপি** হয় তার নিজের পণ্যে ([[CatalogCopy]]), তাই এক দোকানের
 *   বদল আরেক দোকানে যায় না, আর ক্যাটালগ বদলালেও কারো পণ্য নিজে থেকে বদলায় না।
 *   platform_catalog_categories — স্মার্টফোন, ইয়ারবাড … (দোকানের "শ্রেণি" হয়ে বসে)
 *   platform_catalog_brands     — Samsung, Xiaomi …
 *   platform_catalog_models     — Galaxy A15 (খসড়া → প্রকাশিত; কেবল প্রকাশিত দোকানে দেখা যায়)
 *   platform_catalog_versions   — 6/128, 8/256 — প্রতিটায় বাজারদর (পরামর্শ, `decimal(14,2)`)
 *   platform_catalog_colours    — সংস্করণের রং (দোকানে রঙের ভ্যারিয়েন্ট হয়ে বসে — [[ProductVariants]])
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('platform_catalog_categories', function (Blueprint $table) {
            $table->id();
            $table->publicId();
            $table->string('name_en', 80)->unique();
            $table->string('name_bn', 80)->nullable();
            $table->unsignedSmallInteger('sort')->default(0);
            $table->timestamps();
        });

        Schema::create('platform_catalog_brands', function (Blueprint $table) {
            $table->id();
            $table->publicId();
            $table->string('name', 80)->unique();
            $table->unsignedSmallInteger('sort')->default(0);
            $table->timestamps();
        });

        Schema::create('platform_catalog_models', function (Blueprint $table) {
            $table->id();
            $table->publicId();
            $table->foreignId('brand_id')->constrained('platform_catalog_brands')->restrictOnDelete();
            $table->foreignId('category_id')->constrained('platform_catalog_categories')->restrictOnDelete();
            $table->string('name', 120);
            $table->boolean('track_serial')->default(false);     // IMEI/সিরিয়াল ধরা — দোকানের পণ্যে বসে
            $table->string('status', 12)->default('draft')->index();   // draft · published
            $table->timestamp('published_at')->nullable();
            $table->timestamps();

            $table->unique(['brand_id', 'name'], 'platform_catalog_models_once');
        });

        Schema::create('platform_catalog_versions', function (Blueprint $table) {
            $table->id();
            $table->publicId();
            $table->foreignId('model_id')->constrained('platform_catalog_models')->cascadeOnDelete();
            $table->string('label', 40)->default('');          // খালি = সংস্করণ নেই (একটাই পণ্য)
            $table->decimal('mrp', 14, 2)->nullable();        // বাজারদর — কেবল পরামর্শ
            $table->unsignedSmallInteger('sort')->default(0);
            $table->timestamps();

            $table->unique(['model_id', 'label'], 'platform_catalog_versions_once');
        });

        Schema::create('platform_catalog_colours', function (Blueprint $table) {
            $table->id();
            $table->publicId();
            $table->foreignId('version_id')->constrained('platform_catalog_versions')->cascadeOnDelete();
            $table->string('label', 40);
            $table->string('swatch', 7)->nullable();
            $table->unsignedSmallInteger('sort')->default(0);
            $table->timestamps();

            $table->unique(['version_id', 'label'], 'platform_catalog_colours_once');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('platform_catalog_colours');
        Schema::dropIfExists('platform_catalog_versions');
        Schema::dropIfExists('platform_catalog_models');
        Schema::dropIfExists('platform_catalog_brands');
        Schema::dropIfExists('platform_catalog_categories');
    }
};
