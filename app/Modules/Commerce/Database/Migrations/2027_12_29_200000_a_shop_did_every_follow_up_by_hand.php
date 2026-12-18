<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * ⭐ D6 Flow (29 Dec 2026) — "এটা হলে, এই শর্তে, এটা করো" ([[Flows]]):
 *    অর্ডার/পার্সেলের ঘটনা → শর্ত → ক্রেতাকে SMS, কর্মীকে SMS/মেইল, অর্ডারে ট্যাগ। প্রতি ঘটনায় একটা flow একবারই।
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('commerce_flows')) {
            Schema::create('commerce_flows', function (Blueprint $table) {
                $table->id();
                $table->foreignId('company_id')->constrained('companies', 'id', 'cmflow_co_fk')->cascadeOnDelete();
                $table->foreignId('storefront_id')->nullable()->constrained('commerce_storefronts', 'id', 'cmflow_sf_fk')->cascadeOnDelete();
                $table->string('name', 80);
                $table->string('trigger', 40);
                $table->json('conditions');
                $table->json('actions');
                $table->boolean('is_active')->default(true);
                $table->unsignedInteger('runs')->default(0);
                $table->timestamp('last_run_at')->nullable();
                $table->foreignId('created_by')->nullable()->constrained('users', 'id', 'cmflow_by_fk')->nullOnDelete();
                $table->timestamps();

                $table->index(['company_id', 'trigger', 'is_active'], 'cmflow_trig_ix');
            });
        }

        if (! Schema::hasTable('commerce_flow_runs')) {
            Schema::create('commerce_flow_runs', function (Blueprint $table) {
                $table->id();
                $table->foreignId('company_id')->constrained('companies', 'id', 'cmfrun_co_fk')->cascadeOnDelete();
                $table->foreignId('flow_id')->constrained('commerce_flows', 'id', 'cmfrun_flow_fk')->cascadeOnDelete();
                $table->foreignId('online_order_id')->constrained('commerce_orders', 'id', 'cmfrun_ord_fk')->cascadeOnDelete();
                $table->string('event', 40);
                $table->string('status', 10);
                $table->string('note', 255)->nullable();
                $table->timestamp('created_at')->nullable();

                $table->unique(['flow_id', 'online_order_id', 'event'], 'cmfrun_once_uq');
            });
        }

        if (! Schema::hasColumn('commerce_orders', 'tags')) {
            Schema::table('commerce_orders', function (Blueprint $table) {
                $table->json('tags')->nullable()->after('note');
            });
        }
    }

    public function down(): void
    {
        Schema::table('commerce_orders', function (Blueprint $table) {
            $table->dropColumn('tags');
        });
        Schema::dropIfExists('commerce_flow_runs');
        Schema::dropIfExists('commerce_flows');
    }
};
