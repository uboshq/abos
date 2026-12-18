<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * ⭐ সার্ভিসের ফাঁক ৭৯ — টেকনিশিয়ানের ভ্যানের মজুদ ([[VanStock]]): ভ্যান = Inventory-র নিজের একটা গুদাম, আর কোন যন্ত্রাংশ কতটা
 *   থাকার কথা (ভরার মাত্রা) — ঘাটতিই আবার ভরার তালিকা।
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('svc_technicians', 'van_warehouse_id')) {
            Schema::table('svc_technicians', function (Blueprint $table) {
                $table->foreignId('van_warehouse_id')->nullable()->after('branch_id')
                    ->constrained('inv_warehouses', 'id', 'svc_technicians_van_fk')->restrictOnDelete();
            });
        }
        if (! Schema::hasTable('svc_van_levels')) {
            Schema::create('svc_van_levels', function (Blueprint $table) {
                $table->id();
                $table->foreignId('company_id')->constrained('companies')->restrictOnDelete();
                $table->foreignId('technician_id')->constrained('svc_technicians')->cascadeOnDelete();
                $table->foreignId('product_id')->constrained('inv_products')->restrictOnDelete();
                $table->decimal('par_qty', 18, 4);
                $table->timestamps();
                $table->unique(['technician_id', 'product_id'], 'svc_van_levels_one');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('svc_van_levels');
        if (Schema::hasColumn('svc_technicians', 'van_warehouse_id')) {
            Schema::table('svc_technicians', function (Blueprint $table) {
                $table->dropForeign('svc_technicians_van_fk');
                $table->dropColumn('van_warehouse_id');
            });
        }
    }
};
