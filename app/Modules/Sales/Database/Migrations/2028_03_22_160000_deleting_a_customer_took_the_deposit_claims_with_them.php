<?php

declare(strict_types=1);

use App\Core\Support\SafeForeignKeys;
use Illuminate\Database\Migrations\Migration;

/** ⛔ জমার দাবি, কমিশনের দাবি আর নিজে-ওঠা বাকি — গ্রাহক বা সরবরাহকারী মুছলেও থাকে: CASCADE → RESTRICT, ডাটাবেস মোছাটাই থামায় ([[SafeForeignKeys::lock()]], ৩০ ডিসেম্বর ২০২৬)। ⓘ কোনো সারি বদলায় না। */
return new class extends Migration
{
    private const LINKS = [
        ['sal_deposit_claims', 'customer_id', 'customers'],
        ['sal_commission_claims', 'customer_id', 'customers'],
        ['sal_auto_dues', 'customer_id', 'customers'],
        ['sal_commission_claims', 'supplier_id', 'suppliers'],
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
