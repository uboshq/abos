<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** How many times the gateway was asked again about a payment whose buyer never came back ([[App\Core\Support\PaymentRecheckSteps]]) */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('commerce_payments', function (Blueprint $table): void {
            if (! Schema::hasColumn('commerce_payments', 'rechecks')) {
                $table->unsignedTinyInteger('rechecks')->default(0);
            }
            if (! Schema::hasColumn('commerce_payments', 'rechecked_at')) {
                $table->timestamp('rechecked_at')->nullable();
            }
        });
    }

    public function down(): void
    {
        foreach (['rechecks', 'rechecked_at'] as $column) {
            if (Schema::hasColumn('commerce_payments', $column)) {
                Schema::table('commerce_payments', function (Blueprint $table) use ($column): void {
                    $table->dropColumn($column);
                });
            }
        }
    }
};
