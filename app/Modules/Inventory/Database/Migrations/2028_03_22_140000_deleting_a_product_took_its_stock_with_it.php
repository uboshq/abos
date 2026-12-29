<?php

declare(strict_types=1);

use App\Core\Support\SafeForeignKeys;
use Illuminate\Database\Migrations\Migration;

/** ⛔ মজুদের চলাচল, দামের স্তর, লট, সিরিয়াল, মান যাচাই আর RMA — পণ্য বা গুদাম মুছলেও থাকে: CASCADE → RESTRICT, ডাটাবেস মোছাটাই থামায় ([[SafeForeignKeys::lock()]], ৩০ ডিসেম্বর ২০২৬)। ⓘ কোনো সারি বদলায় না। */
return new class extends Migration
{
    private const LINKS = [
        ['inv_stock_movements', 'product_id', 'inv_products'],
        ['inv_cost_layers', 'product_id', 'inv_products'],
        ['inv_cost_layer_uses', 'product_id', 'inv_products'],
        ['inv_batches', 'product_id', 'inv_products'],
        ['inv_serial_numbers', 'product_id', 'inv_products'],
        ['inv_quality_inspections', 'product_id', 'inv_products'],
        ['inv_rma_cases', 'product_id', 'inv_products'],
        ['inv_stock_movements', 'warehouse_id', 'inv_warehouses'],
    ];

    public function up(): void
    {
        SafeForeignKeys::lock(self::LINKS);
    }

    public function down(): void
    {
        SafeForeignKeys::unlock(self::LINKS);
    }
};
