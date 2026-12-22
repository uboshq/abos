<?php

declare(strict_types=1);

namespace App\Modules\Sales\Services;

use App\Core\Contracts\SalesQuotas;
use App\Modules\Sales\Models\SalesTarget;
use Illuminate\Support\Carbon;

/**
 * ⭐ ৪৫ — বিক্রির লক্ষ্য আর অর্জন, CRM-এর পূর্বাভাসের জন্য ([[SalesQuotas]])। ইঞ্জিন একটাই: [[SalesTargetService::achievedByUser()]]।
 */
final class SalesTargetQuotas implements SalesQuotas
{
    public function __construct(private readonly SalesTargetService $targets) {}

    public function month(string $month, ?array $branchIds): ?array
    {
        $first = Carbon::parse(SalesTarget::monthOf($month));
        $ids = $branchIds === null ? null : array_values(array_map('intval', $branchIds));

        $quota = [];
        // ⓘ শাখায় নামে কেবল $ids দিয়ে, দেয়ালে নয়
        SalesTarget::acrossBranches()->forMonth($first)
            ->when($ids !== null, fn ($q) => $q->whereIn('branch_id', $ids))
            ->get(['user_id', 'amount'])
            ->each(function (SalesTarget $t) use (&$quota): void {
                $quota[(int) $t->user_id] = bcadd($quota[(int) $t->user_id] ?? '0', (string) $t->amount, 4);
            });

        $out = [];
        foreach ($this->targets->achievedByUser($first, $first->copy()->endOfMonth(), $ids) as $userId => $done) {
            $out[$userId] = ['quota' => $quota[$userId] ?? null, 'achieved' => (string) $done];
        }
        foreach ($quota as $userId => $amount) {
            $out[$userId] ??= ['quota' => $amount, 'achieved' => '0'];
        }

        return $out;
    }
}
