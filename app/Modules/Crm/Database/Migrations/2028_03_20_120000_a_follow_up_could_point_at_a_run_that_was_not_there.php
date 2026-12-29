<?php

declare(strict_types=1);

use App\Core\Support\SafeForeignKeys;
use Illuminate\Database\Migrations\Migration;

/** ⭐ ফলো-আপের কাজ নেই এমন চালনায় ইঙ্গিত করতে পারে না — ডাটাবেস নিজেই আটকায় ([[SafeForeignKeys]], ২৯ ডিসেম্বর ২০২৬)। */
return new class extends Migration
{
    private const LINKS = [
        ['crm_activities', 'followup_run_id', 'crm_followup_runs'],
    ];

    public function up(): void
    {
        SafeForeignKeys::add(self::LINKS);
    }

    public function down(): void
    {
        SafeForeignKeys::drop(self::LINKS);
    }
};
