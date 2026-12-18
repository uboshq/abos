<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * ⭐ D6 A/B (30 Dec 2026) — দোকানের পাতার দুই রূপ: উপরের বার্তা বা পণ্যের ক্রম ([[Experiments]])।
 * ⓘ ক্রেতা সেশনে একই রূপ দেখেন; দেখা আর অর্ডার রূপ ধরে গোনা। ⛔ দাম পরীক্ষা নয় — দামের ইঞ্জিন অক্ষত।
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('commerce_experiments')) {
            Schema::create('commerce_experiments', function (Blueprint $table) {
                $table->id();
                $table->foreignId('company_id')->constrained('companies', 'id', 'cmexp_co_fk')->cascadeOnDelete();
                $table->foreignId('storefront_id')->constrained('commerce_storefronts', 'id', 'cmexp_sf_fk')->cascadeOnDelete();
                $table->string('name', 80);
                $table->string('kind', 10);
                $table->json('variant_a');
                $table->json('variant_b');
                $table->unsignedTinyInteger('split_b')->default(50);
                $table->string('status', 10)->default('draft');
                $table->timestamp('started_at')->nullable();
                $table->timestamp('stopped_at')->nullable();
                $table->foreignId('created_by')->nullable()->constrained('users', 'id', 'cmexp_by_fk')->nullOnDelete();
                $table->timestamps();

                $table->index(['storefront_id', 'status'], 'cmexp_run_ix');
            });
        }

        if (! Schema::hasTable('commerce_experiment_hits')) {
            Schema::create('commerce_experiment_hits', function (Blueprint $table) {
                $table->id();
                $table->foreignId('company_id')->constrained('companies', 'id', 'cmexh_co_fk')->cascadeOnDelete();
                $table->foreignId('experiment_id')->constrained('commerce_experiments', 'id', 'cmexh_exp_fk')->cascadeOnDelete();
                $table->char('visitor', 40);
                $table->char('variant', 1);
                $table->foreignId('online_order_id')->nullable()->constrained('commerce_orders', 'id', 'cmexh_ord_fk')->nullOnDelete();
                $table->decimal('revenue', 18, 4)->default(0);
                $table->timestamp('seen_at');

                $table->unique(['experiment_id', 'visitor'], 'cmexh_one_uq');
                $table->index(['experiment_id', 'variant'], 'cmexh_var_ix');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('commerce_experiment_hits');
        Schema::dropIfExists('commerce_experiments');
    }
};
