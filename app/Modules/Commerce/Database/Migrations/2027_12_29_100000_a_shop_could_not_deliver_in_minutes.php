<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * ⭐ D7 (29 Dec 2026) — কুইক কমার্স ([[QuickCommerce]]):
 *    হাব/ডার্ক স্টোর = দোকানের একটা গুদাম যে কিছু এলাকায় মিনিটে পৌঁছায়; তোলার সারি; নিজের রাইডার, প্রতি ডেলিভারিতে পাওনা।
 * ⓘ রাইডারের পার্সেল কুরিয়ারের একই ইঞ্জিনে (courier = own) — COD-এর রসিদ সেখানকার নিজের পথে।
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('commerce_hubs')) {
            Schema::create('commerce_hubs', function (Blueprint $table) {
                $table->id();
                $table->foreignId('company_id')->constrained('companies', 'id', 'cmhub_co_fk')->cascadeOnDelete();
                $table->foreignId('storefront_id')->constrained('commerce_storefronts', 'id', 'cmhub_sf_fk')->cascadeOnDelete();
                $table->foreignId('warehouse_id')->constrained('inv_warehouses', 'id', 'cmhub_wh_fk')->restrictOnDelete();
                $table->string('name', 80);
                $table->json('areas');
                $table->unsignedSmallInteger('promise_minutes')->default(30);
                $table->time('opens_at')->nullable();
                $table->time('closes_at')->nullable();
                $table->unsignedSmallInteger('max_open')->default(0);
                $table->boolean('is_active')->default(true);
                $table->timestamps();

                $table->unique(['storefront_id', 'warehouse_id'], 'cmhub_one_uq');
            });
        }

        if (! Schema::hasTable('commerce_riders')) {
            Schema::create('commerce_riders', function (Blueprint $table) {
                $table->id();
                $table->foreignId('company_id')->constrained('companies', 'id', 'cmrdr_co_fk')->cascadeOnDelete();
                $table->foreignId('hub_id')->nullable()->constrained('commerce_hubs', 'id', 'cmrdr_hub_fk')->nullOnDelete();
                $table->string('name', 80);
                $table->string('phone', 20);
                $table->decimal('pay_per_drop', 12, 4)->default(0);
                $table->boolean('is_active')->default(true);
                $table->timestamps();

                $table->unique(['company_id', 'phone'], 'cmrdr_phone_uq');
            });
        }

        if (! Schema::hasTable('commerce_rider_runs')) {
            Schema::create('commerce_rider_runs', function (Blueprint $table) {
                $table->id();
                $table->foreignId('company_id')->constrained('companies', 'id', 'cmrun_co_fk')->cascadeOnDelete();
                $table->foreignId('rider_id')->constrained('commerce_riders', 'id', 'cmrun_rdr_fk')->restrictOnDelete();
                $table->foreignId('online_order_id')->constrained('commerce_orders', 'id', 'cmrun_ord_fk')->cascadeOnDelete();
                $table->foreignId('shipment_id')->nullable()->constrained('commerce_shipments', 'id', 'cmrun_shp_fk')->nullOnDelete();
                $table->string('status', 12)->default('assigned');
                $table->string('note', 255)->nullable();
                $table->decimal('pay', 12, 4)->default(0);
                $table->timestamp('out_at')->nullable();
                $table->timestamp('done_at')->nullable();
                $table->timestamp('settled_at')->nullable();
                $table->string('settled_ref', 60)->nullable();
                $table->foreignId('settled_by')->nullable()->constrained('users', 'id', 'cmrun_setby_fk')->nullOnDelete();
                $table->foreignId('created_by')->nullable()->constrained('users', 'id', 'cmrun_by_fk')->nullOnDelete();
                $table->timestamps();

                $table->index(['rider_id', 'status', 'settled_at'], 'cmrun_pay_ix');
                $table->index('shipment_id', 'cmrun_shp_ix');
            });
        }

        if (! Schema::hasColumn('commerce_orders', 'hub_id')) {
            Schema::table('commerce_orders', function (Blueprint $table) {
                $table->foreignId('hub_id')->nullable()->after('warehouse_id')->constrained('commerce_hubs', 'id', 'cmor_hub_fk')->nullOnDelete();
                $table->timestamp('promised_at')->nullable()->after('hub_id');
                $table->timestamp('pick_started_at')->nullable()->after('promised_at');
                $table->timestamp('picked_at')->nullable()->after('pick_started_at');
                $table->foreignId('picked_by')->nullable()->after('picked_at')->constrained('users', 'id', 'cmor_pickby_fk')->nullOnDelete();
                $table->index(['hub_id', 'status', 'promised_at'], 'cmor_hubq_ix');
            });
        }
    }

    public function down(): void
    {
        Schema::table('commerce_orders', function (Blueprint $table) {
            // ⛔ আগে FK, তারপর সূচি — cmor_hubq_ix-এর প্রথম কলাম hub_id-এর FK ওই সূচিতেই ভর দেয় (MySQL 1553)
            $table->dropForeign('cmor_pickby_fk');
            $table->dropForeign('cmor_hub_fk');
            $table->dropIndex('cmor_hubq_ix');
            $table->dropColumn(['hub_id', 'promised_at', 'pick_started_at', 'picked_at', 'picked_by']);
        });
        Schema::dropIfExists('commerce_rider_runs');
        Schema::dropIfExists('commerce_riders');
        Schema::dropIfExists('commerce_hubs');
    }
};
