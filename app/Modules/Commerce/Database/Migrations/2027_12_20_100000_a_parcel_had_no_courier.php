<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * ডিজিটাল কমার্স D4 (20 Dec 2026): কুরিয়ার — Pathao, Steadfast, RedX।
 *
 * `commerce_couriers` — কোম্পানির কুরিয়ারের হিসাব। ⛔ চাবি কেবল `credentials`-এ (encrypted cast) — কোডে, .env-এ, commit-এ নয়।
 *   প্রতিটা কুরিয়ার একটা কার্ড/MFS পদ্ধতির সাথে বাঁধা (`payment_method_id`): ক্যাশ অন ডেলিভারির টাকা ঐ পদ্ধতির clearing খাতে বসে,
 *   কুরিয়ারের পরিশোধ settlement মিলিয়ে সইয়ে তবেই ব্যাংকে ([[CardSettlements]]) — কুরিয়ারের চার্জ সেখানে কাটা (fee)।
 *   `hook_token` — কুরিয়ারের খবর (webhook) আসার ঠিকানার গোপন অংশ; কোম্পানি খোঁজা হয় এটা দিয়ে।
 * `commerce_delivery_zones` — এলাকা → কুরিয়ার, কুরিয়ারের শহর/জোন/এলাকার নম্বর, ক্রেতার ডেলিভারি চার্জ, সময়।
 * `commerce_shipments` — অর্ডারের পার্সেল; (courier, consignment_id) অনন্য। `cod_voucher_id` — COD-এর রসিদ, একবারই।
 * `commerce_shipment_events` — কুরিয়ারের প্রতিটা খবর, যেভাবে এল (চাবি ছাড়া)।
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('commerce_couriers')) {
            Schema::create('commerce_couriers', function (Blueprint $table) {
                $table->id();
                $table->foreignId('company_id')->constrained('companies', 'id', 'cmcr_co_fk')->cascadeOnDelete();
                /* ⓘ pathao, steadfast, redx */
                $table->string('courier', 16);
                $table->foreignId('payment_method_id')->constrained('mdm_payment_methods', 'id', 'cmcr_pm_fk')->restrictOnDelete();
                $table->text('credentials');
                $table->string('hook_token', 48);
                $table->boolean('sandbox')->default(true);
                $table->boolean('is_active')->default(true);
                $table->foreignId('created_by')->nullable()->constrained('users', 'id', 'cmcr_cby_fk')->nullOnDelete();
                $table->timestamps();

                $table->unique(['company_id', 'courier'], 'cmcr_one_uq');
                $table->unique('hook_token', 'cmcr_hook_uq');
            });
        }

        if (! Schema::hasTable('commerce_delivery_zones')) {
            Schema::create('commerce_delivery_zones', function (Blueprint $table) {
                $table->id();
                $table->foreignId('company_id')->constrained('companies', 'id', 'cmdz_co_fk')->cascadeOnDelete();
                $table->string('name', 80);
                /* ⓘ অর্ডারের এলাকার নামগুলো, কমা দিয়ে — অর্ডারের `ship_area` এর যেকোনোটার সাথে মিললে এই জোন */
                $table->text('areas');
                $table->string('courier', 16)->nullable();
                $table->unsignedInteger('city_ref')->nullable();
                $table->unsignedInteger('zone_ref')->nullable();
                $table->unsignedInteger('area_ref')->nullable();
                $table->decimal('charge', 18, 4)->default(0);
                $table->unsignedSmallInteger('days')->default(3);
                $table->boolean('is_active')->default(true);
                $table->timestamps();

                $table->unique(['company_id', 'name'], 'cmdz_name_uq');
            });
        }

        if (! Schema::hasTable('commerce_shipments')) {
            Schema::create('commerce_shipments', function (Blueprint $table) {
                $table->id();
                $table->publicId();
                $table->foreignId('company_id')->constrained('companies', 'id', 'cmsh_co_fk')->cascadeOnDelete();
                $table->foreignId('online_order_id')->constrained('commerce_orders', 'id', 'cmsh_or_fk')->restrictOnDelete();
                $table->foreignId('courier_id')->constrained('commerce_couriers', 'id', 'cmsh_cr_fk')->restrictOnDelete();
                $table->foreignId('zone_id')->nullable()->constrained('commerce_delivery_zones', 'id', 'cmsh_zn_fk')->nullOnDelete();
                $table->string('courier', 16);
                $table->string('consignment_id', 80);
                $table->string('tracking_code', 80)->nullable();
                /* ⓘ booked, picked, in_transit, hold, delivered, partial, returned, cancelled — [[ShipmentStatus]] */
                $table->string('status', 16)->default('booked');
                $table->decimal('cod_amount', 18, 4)->default(0);
                $table->decimal('collected', 18, 4)->default(0);
                $table->decimal('courier_fee', 18, 4)->nullable();
                $table->unsignedInteger('weight_grams')->default(500);
                $table->foreignId('cod_voucher_id')->nullable()->constrained('vouchers', 'id', 'cmsh_vo_fk')->nullOnDelete();
                $table->string('books_note', 255)->nullable();
                $table->timestamp('delivered_at')->nullable();
                $table->timestamp('checked_at')->nullable();
                $table->foreignId('created_by')->nullable()->constrained('users', 'id', 'cmsh_cby_fk')->nullOnDelete();
                $table->timestamps();

                $table->unique(['courier', 'consignment_id'], 'cmsh_cons_uq');
                $table->index(['company_id', 'status'], 'cmsh_status_ix');
            });
        }

        if (! Schema::hasTable('commerce_shipment_events')) {
            Schema::create('commerce_shipment_events', function (Blueprint $table) {
                $table->id();
                $table->foreignId('company_id')->constrained('companies', 'id', 'cmse_co_fk')->cascadeOnDelete();
                $table->foreignId('shipment_id')->constrained('commerce_shipments', 'id', 'cmse_sh_fk')->cascadeOnDelete();
                $table->string('status', 16);
                /* ⓘ কুরিয়ারের নিজের শব্দ (যেমন "partial_delivered", "order.delivered") */
                $table->string('said', 80)->nullable();
                /* ⓘ hook (কুরিয়ার জানাল), check (আমরা জিজ্ঞেস করলাম), book, staff */
                $table->string('via', 8);
                $table->json('raw')->nullable();
                $table->timestamp('created_at')->nullable();

                $table->index('shipment_id', 'cmse_sh_ix');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('commerce_shipment_events');
        Schema::dropIfExists('commerce_shipments');
        Schema::dropIfExists('commerce_delivery_zones');
        Schema::dropIfExists('commerce_couriers');
    }
};
