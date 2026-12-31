<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** The booking was sent, the courier's answer never came: which courier and which invoice number, until it is settled ([[Shipments]]) */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('commerce_orders', function (Blueprint $table): void {
            if (! Schema::hasColumn('commerce_orders', 'ship_unsure_at')) {
                $table->timestamp('ship_unsure_at')->nullable();
            }
            if (! Schema::hasColumn('commerce_orders', 'ship_unsure_courier_id')) {
                $table->unsignedBigInteger('ship_unsure_courier_id')->nullable();
            }
            if (! Schema::hasColumn('commerce_orders', 'ship_unsure_invoice')) {
                $table->string('ship_unsure_invoice', 80)->nullable();
            }
        });
    }

    public function down(): void
    {
        foreach (['ship_unsure_at', 'ship_unsure_courier_id', 'ship_unsure_invoice'] as $column) {
            if (Schema::hasColumn('commerce_orders', $column)) {
                Schema::table('commerce_orders', function (Blueprint $table) use ($column): void {
                    $table->dropColumn($column);
                });
            }
        }
    }
};
