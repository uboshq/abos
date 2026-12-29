<?php

declare(strict_types=1);

use App\Core\Support\SafeForeignKeys;
use Illuminate\Database\Migrations\Migration;

/** ⭐ সার্ভিসের সহকারী, সাবলেট, কোটেশনের সংস্করণ, গুডউইল আর কমিশন নেই এমন কাজে ইঙ্গিত করতে পারে না — ডাটাবেস নিজেই আটকায় ([[SafeForeignKeys]], ২৯ ডিসেম্বর ২০২৬)। */
return new class extends Migration
{
    private const LINKS = [
        ['svc_job_helpers', 'job_card_id', 'svc_job_cards'],
        ['svc_job_helpers', 'technician_id', 'svc_technicians'],
        ['svc_job_sublets', 'job_card_id', 'svc_job_cards'],
        ['svc_quote_versions', 'job_card_id', 'svc_job_cards'],
        ['svc_goodwill_requests', 'job_card_id', 'svc_job_cards'],
        ['svc_commission_payouts', 'technician_id', 'svc_technicians'],
        ['svc_job_cards', 'commission_payout_id', 'svc_commission_payouts'],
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
