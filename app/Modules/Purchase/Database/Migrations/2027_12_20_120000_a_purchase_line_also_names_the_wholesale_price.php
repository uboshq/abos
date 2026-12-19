<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
 * ⭐ Wholesale price on a purchase line (owner, 20 Dec 2026): bought goods get their sale price AND their wholesale price on the
 *   same row. Blank = "do not change the product's wholesale price". When the bill posts it lands on inv_products.wholesale_price
 *   ([[\App\Modules\Inventory\Services\SalesPriceSetter::applyWholesale()]]).
 * ⓘ No percent column - like the sale price, markup and margin are worked out from the two prices on the screen.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('pur_bill_lines') && ! Schema::hasColumn('pur_bill_lines', 'wholesale_price')) {
            Schema::table('pur_bill_lines', function (Blueprint $table): void {
                $table->decimal('wholesale_price', 18, 4)->nullable();
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('pur_bill_lines') && Schema::hasColumn('pur_bill_lines', 'wholesale_price')) {
            Schema::table('pur_bill_lines', function (Blueprint $table): void {
                $table->dropColumn('wholesale_price');
            });
        }
    }
};
