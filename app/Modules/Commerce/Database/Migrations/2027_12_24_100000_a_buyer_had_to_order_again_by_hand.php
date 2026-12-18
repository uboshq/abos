<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * ⭐ D5ঙ (24 Dec 2026) — সাবস্ক্রিপশন (নিয়মিত অর্ডার): একই পণ্য প্রতি 7/14/30 দিনে, রাতের কাজ অর্ডার বসায় ([[Subscriptions::runDue()]])।
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('commerce_subscriptions')) {
            Schema::create('commerce_subscriptions', function (Blueprint $table) {
                $table->id();
                $table->foreignId('company_id')->constrained('companies', 'id', 'cmsub_co_fk')->cascadeOnDelete();
                $table->foreignId('storefront_id')->constrained('commerce_storefronts', 'id', 'cmsub_sf_fk')->cascadeOnDelete();
                $table->foreignId('customer_id')->constrained('customers', 'id', 'cmsub_cu_fk')->restrictOnDelete();
                $table->unsignedSmallInteger('every_days');
                $table->date('next_on');
                $table->string('fulfilment', 16);
                $table->string('pay_mode', 8)->default('cod');
                $table->string('ship_name', 120)->nullable();
                $table->string('ship_phone', 20)->nullable();
                $table->string('ship_address', 500)->nullable();
                $table->string('ship_area', 120)->nullable();
                /* ⓘ active, paused, cancelled */
                $table->string('status', 10)->default('active');
                $table->unsignedTinyInteger('fails')->default(0);
                $table->string('last_error', 255)->nullable();
                $table->foreignId('last_order_id')->nullable()->constrained('commerce_orders', 'id', 'cmsub_lo_fk')->nullOnDelete();
                $table->date('last_run_on')->nullable();
                $table->timestamps();

                $table->index(['status', 'next_on'], 'cmsub_due_ix');
                $table->index(['company_id', 'customer_id'], 'cmsub_cust_ix');
            });
        }

        if (! Schema::hasTable('commerce_subscription_lines')) {
            Schema::create('commerce_subscription_lines', function (Blueprint $table) {
                $table->id();
                $table->foreignId('subscription_id')->constrained('commerce_subscriptions', 'id', 'cmsubl_sub_fk')->cascadeOnDelete();
                $table->foreignId('product_id')->constrained('inv_products', 'id', 'cmsubl_pr_fk')->restrictOnDelete();
                $table->decimal('qty', 18, 4);
                $table->timestamps();
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('commerce_subscription_lines');
        Schema::dropIfExists('commerce_subscriptions');
    }
};
