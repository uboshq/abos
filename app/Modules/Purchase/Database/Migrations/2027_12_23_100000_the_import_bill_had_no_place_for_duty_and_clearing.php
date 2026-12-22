<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * ⭐ আমদানির বিলে শুল্ক আর সিএন্ডএফ/খালাস খরচ — ক্রয়ের ফ্যাক্টরি ভাগ (মালিক, ২২ ডিসেম্বর ২০২৬)।
 * ⓘ দুটোই ভাড়ার মতো মালের দামে বসে ([[PurchaseBillService::importCost()]]); পুরনো প্রতিটা বিলে ০ — দাখিলা হুবহু আগের মতো।
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('pur_bills', 'import_duty')) {
            Schema::table('pur_bills', function (Blueprint $table): void {
                $table->decimal('import_duty', 18, 4)->default(0);
            });
        }

        if (! Schema::hasColumn('pur_bills', 'clearing_cost')) {
            Schema::table('pur_bills', function (Blueprint $table): void {
                $table->decimal('clearing_cost', 18, 4)->default(0);
            });
        }
    }

    public function down(): void
    {
        foreach (['clearing_cost', 'import_duty'] as $column) {
            if (Schema::hasColumn('pur_bills', $column)) {
                Schema::table('pur_bills', function (Blueprint $table) use ($column): void {
                    $table->dropColumn($column);
                });
            }
        }
    }
};
