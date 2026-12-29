<?php

declare(strict_types=1);

use App\Core\Support\SafeForeignKeys;
use Illuminate\Database\Migrations\Migration;

/** ⛔ ব্যবসায়ী ক্রেতার অর্ডারের অনুমোদন আর তালিকা থেকে দেওয়া উপহার — গ্রাহক বা পণ্যের সারি মুছলেও থাকে: CASCADE → RESTRICT ([[SafeForeignKeys::lock()]], ৩০ ডিসেম্বর ২০২৬)। ⓘ কোনো সারি বদলায় না। */
return new class extends Migration
{
    private const LINKS = [
        ['commerce_trade_requests', 'customer_id', 'customers'],
        ['commerce_registry_gifts', 'product_id', 'inv_products'],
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
