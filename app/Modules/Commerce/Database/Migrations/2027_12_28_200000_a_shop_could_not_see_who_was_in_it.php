<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * ⭐ D6ঙ (28 Dec 2026) — দোকানে কে আছেন (লাইভ ভিউ) আর দিনের ভিজিটর (কনভার্শনের হর) ([[ShopReports]])।
 * ⛔ IP, ফোন বা নাম রাখা হয় না — কেবল সেশন + দোকানের এক-দিকের ছাপ (hash); ৯০ দিন পরে মোছা।
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('commerce_visits')) {
            Schema::create('commerce_visits', function (Blueprint $table) {
                $table->id();
                $table->foreignId('company_id')->constrained('companies', 'id', 'cmvis_co_fk')->cascadeOnDelete();
                $table->foreignId('storefront_id')->constrained('commerce_storefronts', 'id', 'cmvis_sf_fk')->cascadeOnDelete();
                $table->char('visitor', 40);
                $table->date('day');
                $table->unsignedInteger('views')->default(1);
                $table->timestamp('last_seen_at');

                $table->unique(['storefront_id', 'visitor', 'day'], 'cmvis_one_uq');
                $table->index(['storefront_id', 'last_seen_at'], 'cmvis_live_ix');
                $table->index(['company_id', 'day'], 'cmvis_day_ix');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('commerce_visits');
    }
};
