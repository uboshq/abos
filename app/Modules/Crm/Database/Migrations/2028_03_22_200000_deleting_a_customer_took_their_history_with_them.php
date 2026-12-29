<?php

declare(strict_types=1);

use App\Core\Support\SafeForeignKeys;
use Illuminate\Database\Migrations\Migration;

/** ⛔ কাকে কোন বার্তা গেছে, স্তর বদলের ইতিহাস আর ফলো-আপের কাজ — গ্রাহক বা পণ্যের সারি মুছলেও থাকে: CASCADE → RESTRICT ([[SafeForeignKeys::lock()]], ৩০ ডিসেম্বর ২০২৬)। ⓘ কোনো সারি বদলায় না। */
return new class extends Migration
{
    private const LINKS = [
        ['crm_campaign_sends', 'customer_id', 'customers'],
        ['crm_customer_standing_moves', 'customer_id', 'customers'],
        ['crm_followup_runs', 'customer_id', 'customers'],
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
