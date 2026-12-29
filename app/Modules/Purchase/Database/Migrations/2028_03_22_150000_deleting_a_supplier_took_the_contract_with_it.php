<?php

declare(strict_types=1);

use App\Core\Support\SafeForeignKeys;
use Illuminate\Database\Migrations\Migration;

/** ⛔ চুক্তি, কোটেশন, রিকুইজিশন আর RFQ-র সারি — সরবরাহকারী বা পণ্য মুছলেও থাকে: CASCADE → RESTRICT, ডাটাবেস মোছাটাই থামায় ([[SafeForeignKeys::lock()]], ৩০ ডিসেম্বর ২০২৬)। ⓘ কোনো সারি বদলায় না। */
return new class extends Migration
{
    private const LINKS = [
        ['pur_contracts', 'supplier_id', 'suppliers'],
        ['pur_quotations', 'supplier_id', 'suppliers'],
        ['pur_contract_lines', 'product_id', 'inv_products'],
        ['pur_quotation_lines', 'product_id', 'inv_products'],
        ['pur_requisition_lines', 'product_id', 'inv_products'],
        ['pur_rfq_lines', 'product_id', 'inv_products'],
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
