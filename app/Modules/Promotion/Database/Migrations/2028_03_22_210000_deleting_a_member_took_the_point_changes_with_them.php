<?php

declare(strict_types=1);

use App\Core\Support\SafeForeignKeys;
use Illuminate\Database\Migrations\Migration;

/** ⛔ হাতে বদলানো পয়েন্ট আর সদস্য-স্তরের অনুমোদন — গ্রাহক বা পণ্যের সারি মুছলেও থাকে: CASCADE → RESTRICT ([[SafeForeignKeys::lock()]], ৩০ ডিসেম্বর ২০২৬)। ⓘ কোনো সারি বদলায় না। */
return new class extends Migration
{
    private const LINKS = [
        ['promotion_point_adjustments', 'customer_id', 'customers'],
        ['promotion_tier_changes', 'customer_id', 'customers'],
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
