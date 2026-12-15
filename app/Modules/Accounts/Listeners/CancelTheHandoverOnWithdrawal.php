<?php

declare(strict_types=1);

namespace App\Modules\Accounts\Listeners;

use App\Core\Events\ApprovalWithdrawn;
use App\Modules\Accounts\Models\TillHandover;
use App\Modules\Accounts\Services\AccountsSignature;
use App\Modules\Accounts\Services\TillHandoverService;

/**
 * ⭐ ড্রয়ার বুঝে নেওয়ার অনুরোধ ফিরিয়ে নিলে হস্তান্তরের কাগজটাও বাতিল — বাক্স আগের জনেরই থাকে।
 * ⛔ আগে কাগজটা "সইয়ের অপেক্ষায়" ঝুলে থাকত, আর একই বাক্সে নতুন হস্তান্তর "আগেরটা খোলা" বলে আটকাত —
 *   কাউন্টার আর কখনো খুলত না (মালিক, ১৫ ডিসেম্বর ২০২৬: "Ekhono counter khulena", MRG TH-0001)।
 */
final class CancelTheHandoverOnWithdrawal
{
    public function handle(ApprovalWithdrawn $event): void
    {
        $payload = $event->payload;

        if (($payload['module'] ?? null) !== AccountsSignature::MODULE || ($payload['action'] ?? null) !== AccountsSignature::TILL_HANDOVER) {
            return;
        }

        $handover = TillHandover::query()->find($payload['approvable_id'] ?? null);

        if ($handover !== null && $handover->isAwaiting()) {
            app(TillHandoverService::class)->cancel($handover);
        }
    }
}
